<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Contracts\ResponseInterface;
use Smf\Sdk\Providers\Provider;
use Smf\Sdk\Registry\ProviderRegistry;

/** ISPConfig read models. All calls use the configured public PHP SDK. */
final class IspconfigWorkspace
{
    private static string $activeInstance = 'default';

    public const ENTITIES = [
        'websites' => ['method'=>'sites_web_domain_get', 'id'=>'domain_id'],
        'clients' => ['method'=>'client_get_all', 'id'=>'client_id'],
        'domains' => ['method'=>'domains_domain_get', 'id'=>'domain_id'],
        'ftp' => ['method'=>'sites_ftp_user_get', 'id'=>'ftp_user_id'],
        'ssh' => ['method'=>'sites_shell_user_get', 'id'=>'shell_user_id'],
        'databases' => ['method'=>'sites_database_get', 'id'=>'database_id'],
        'database_users' => ['method'=>'sites_database_user_get', 'id'=>'database_user_id'],
        'mail_domains' => ['method'=>'mail_domain_get', 'id'=>'domain_id'],
        'mailboxes' => ['method'=>'mail_user_get', 'id'=>'mailuser_id'],
        'forwards' => ['method'=>'mail_forward_get', 'id'=>'forwarding_id'],
        'zones' => ['method'=>'dns_zone_get', 'id'=>'id'],
        'cron' => ['method'=>'sites_cron_get', 'id'=>'id'],
        'servers' => ['method'=>'server_get_all', 'id'=>'server_id'],
    ];
    private const PAGE_SIZE = 25;
    private const RECORD_TYPES = ['a','aaaa','caa','cname','mx','ns','ptr','srv','txt','ds','sshfp','tlsa','naptr','dname'];

    private static function data(ResponseInterface $response): mixed
    {
        $wire = $response->jsonSerialize();
        if (!$wire['success']) throw new RuntimeException('ic_read_failed');
        return $wire['data'];
    }

    public static function validId(mixed $id): string
    {
        if ((!is_string($id) && !is_int($id)) || !preg_match('/^[1-9][0-9]{0,9}$/D', (string) $id)) {
            throw new RuntimeException('ic_invalid_target');
        }
        return (string) $id;
    }

    /** Project before caching: never persist passwords, keys, finance or opaque config blobs. */
    public static function sanitize(array $row): array
    {
        $safe = [];
        foreach ($row as $key => $value) {
            if (!is_string($key) || !preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,80}$/D', $key)
                || preg_match('/pass|secret|token|private|credential|auth|otp|recovery|activation_code|tmp_data|rsa|(^|_)key($|_)|bank_|paypal|(^|_)config$|session|ssl_request/i', $key)) continue;
            if (is_array($value)) $safe[$key] = self::sanitize($value);
            elseif (is_scalar($value) || $value === null) {
                if (is_string($value)) {
                    if (preg_match('/-----BEGIN[^\r\n]*PRIVATE KEY-----/i', $value)) $value = '[redacted]';
                    else $value = preg_replace('/^.*(?:password\s*[=:]|passwd\s*[=:]|secret\s*[=:]|token\s*[=:]|authorization\s*:).*$/mi', '[redacted]', $value);
                    $value = mb_substr($value, 0, 30000);
                }
                $safe[$key] = $value;
            }
        }
        return $safe;
    }

    public static function collection(Provider $provider, string $entity, array $filter = []): array
    {
        if (!isset(self::ENTITIES[$entity])) throw new RuntimeException('ic_invalid_target');
        $key = 'ispconfig:details-' . ($entity==='clients'?'v2':'v1') . ':' . $entity . ':' . hash('sha256', json_encode($filter, JSON_THROW_ON_ERROR));
        return ReadCache::remember($key, static function () use ($provider, $entity, $filter): array {
            try {
                $spec = self::ENTITIES[$entity];
                $payload = in_array($entity, ['clients','servers'], true) ? [] : ['primary_id'=>$filter];
                // client_get_all only returns IDs. One supported bulk read avoids
                // per-row client_get requests and makes search independent of page.
                $raw = self::data($entity === 'clients'
                    ? $provider->getClient(['client_id'=>-1])
                    : $provider->rpc($spec['method'], $payload));
                if (!is_array($raw)) throw new RuntimeException('ic_response_invalid');
                if ($raw && !array_is_list($raw)) {
                    if (isset($raw[$spec['id']])) $raw = [$raw];
                    elseif (($entity === 'clients' && count(array_filter($raw,'is_scalar')) === count($raw)) || count(array_filter($raw, 'is_array')) === count($raw)) $raw = array_values($raw);
                    else throw new RuntimeException('ic_response_invalid');
                }
                $rows = [];
                foreach (array_slice($raw, 0, 5000) as $row) {
                    if (!is_array($row) || !isset($row[$spec['id']])) throw new RuntimeException('ic_response_invalid');
                    self::validId($row[$spec['id']]);
                    $rows[] = self::sanitize($row);
                }
                return ['ok'=>true, 'rows'=>$rows, 'limited'=>count($raw)>5000];
            } catch (\Throwable) {
                return ['ok'=>false, 'rows'=>[], 'error'=>'ic_read_failed', 'limited'=>false];
            }
        });
    }

    public static function detail(Provider $provider, string $entity, string $id): array
    {
        self::validId($id);
        if (!isset(self::ENTITIES[$entity])) throw new RuntimeException('ic_invalid_target');
        return ReadCache::remember('ispconfig:record-v1:' . $entity . ':' . $id, static function () use ($provider, $entity, $id): array {
            if ($entity === 'clients') $raw = self::data($provider->getClient(['client_id'=>(int)$id]));
            elseif ($entity === 'servers') {
                $all = self::collection($provider, 'servers');
                if (!$all['ok']) throw new RuntimeException('ic_read_failed');
                $raw = null;
                foreach ($all['rows'] as $row) if ((string)$row['server_id'] === $id) $raw = $row;
            } else $raw = self::data($provider->rpc(self::ENTITIES[$entity]['method'], ['primary_id'=>(int)$id]));
            if (is_array($raw) && array_is_list($raw)) $raw = $raw[0] ?? null;
            if (!is_array($raw) || (string)($raw[self::ENTITIES[$entity]['id']] ?? '') !== $id) throw new RuntimeException('ic_not_found');
            return self::sanitize($raw);
        });
    }

    public static function title(string $entity, array $row): string
    {
        $fields = match ($entity) {
            'clients' => ['company_name','username','contact_name'],
            'databases' => ['database_name'], 'database_users' => ['database_user'],
            'mailboxes' => ['email','login'], 'forwards' => ['source'],
            'servers' => ['server_name'], 'zones' => ['origin'],
            'cron' => ['command','name'],
            default => ['domain','username','name'],
        };
        foreach ($fields as $field) if (isset($row[$field]) && is_scalar($row[$field]) && (string)$row[$field] !== '') return (string)$row[$field];
        return '#' . ($row[self::ENTITIES[$entity]['id']] ?? '');
    }

    /**
     * Resolve FK ids to human labels for lists/details.
     * Owners are looked up by sys_groupid via client_get_by_groupid (cached).
     *
     * @param list<array<string,mixed>> $rows
     * @return array{servers:array<string,string>,websites:array<string,string>,clients:array<string,string>,databaseUsers:array<string,string>,owners:array<string,?array{label:string,id:string}>}
     */
    public static function labels(Provider $provider, array $rows = []): array
    {
        $map = static function (string $entity, string $idField) use ($provider): array {
            $out = [];
            $data = self::collection($provider, $entity);
            if ($data['ok']) {
                foreach ($data['rows'] as $row) {
                    $out[(string)$row[$idField]] = self::title($entity, $row);
                }
            }
            return $out;
        };
        $servers = $map('servers', 'server_id');
        $websites = $map('websites', 'domain_id');
        $clients = $map('clients', 'client_id');
        $databaseUsers = $map('database_users', 'database_user_id');
        $owners = [];
        $groups = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $gid = (string)($row['sys_groupid'] ?? '');
            if ($gid !== '' && preg_match('/^[1-9][0-9]{0,9}$/D', $gid) && (int)$gid > 1) {
                $groups[$gid] = true;
            }
        }
        foreach (array_keys($groups) as $gid) {
            try {
                $client = ReadCache::remember('ispconfig:group-client:' . $gid, static function () use ($provider, $gid): array {
                    $row = self::data($provider->rpc('client_get_by_groupid', ['group_id' => (int)$gid]));
                    if (!is_array($row) || !isset($row['client_id'])) {
                        throw new RuntimeException('ic_owner_unavailable');
                    }
                    return self::sanitize($row);
                });
                $cid = (string)$client['client_id'];
                $owners[$gid] = ['label' => $clients[$cid] ?? self::title('clients', $client), 'id' => $cid];
            } catch (\Throwable) {
                $owners[$gid] = null;
            }
        }
        return ['servers' => $servers, 'websites' => $websites, 'clients' => $clients, 'databaseUsers' => $databaseUsers, 'owners' => $owners];
    }

    /** Prefer website domain, otherwise owning customer name; never invent values. */
    public static function assignment(array $labels, string $entity, array $row): ?array
    {
        $parent = (string)($row['parent_domain_id'] ?? '');
        if ($parent !== '' && $parent !== '0' && preg_match('/^[1-9][0-9]{0,9}$/D', $parent)) {
            return [
                'entity' => 'websites',
                'id' => $parent,
                'label' => $labels['websites'][$parent] ?? ('#' . $parent),
            ];
        }
        if ($entity === 'clients') {
            return null;
        }
        $gid = (string)($row['sys_groupid'] ?? '');
        if ($gid !== '' && preg_match('/^[1-9][0-9]{0,9}$/D', $gid) && (int)$gid > 1) {
            $owner = $labels['owners'][$gid] ?? null;
            if (is_array($owner)) {
                return ['entity' => 'clients', 'id' => $owner['id'], 'label' => $owner['label']];
            }
            return ['entity' => 'clients', 'group' => $gid, 'label' => '#' . $gid];
        }
        return null;
    }

    /** Search the complete bounded read model before slicing; deterministic pages. */
    public static function paginate(string $entity,array $rows,string $search,int $page,int $size=25): array
    {
        $size=in_array($size,[25,50,100],true)?$size:self::PAGE_SIZE;
        $search=trim(mb_substr($search,0,128));
        if($search!=='')$rows=array_values(array_filter($rows,static fn(array $row):bool=>mb_stripos(implode(' ',array_filter($row,'is_scalar')),$search)!==false));
        $id=self::ENTITIES[$entity]['id']??'id';
        usort($rows,static fn(array $a,array $b):int=>strnatcasecmp(self::title($entity,$a),self::title($entity,$b))?:((int)($a[$id]??0)<=>(int)($b[$id]??0)));
        $total=count($rows);$page=max(0,min($page,max(0,(int)ceil($total/$size)-1)));
        return ['rows'=>array_slice($rows,$page*$size,$size),'total'=>$total,'page'=>$page,'size'=>$size,'pages'=>max(1,(int)ceil($total/$size)),'search'=>$search];
    }

    public static function url(string $entity, array $row): string
    {
        return View::url('ispconfig', ['view'=>'detail','entity'=>$entity,'id'=>(string)$row[self::ENTITIES[$entity]['id']]]);
    }

    public static function related(Provider $provider, string $entity, array $row,?string $only=null): array
    {
        $result = [];
        if ($entity === 'websites') {
            $id = (int)$row['domain_id'];
            foreach (['websites','ftp','ssh','databases'] as $kind) if($only===null||$only===$kind)$result[$kind] = self::collection($provider, $kind, ['parent_domain_id'=>$id]);
            foreach (['mail_domains'=>['domain'=>$row['domain']], 'zones'=>['origin'=>rtrim($row['domain'],'.').'.']] as $kind=>$filter) if($only===null||$only===$kind)$result[$kind] = self::collection($provider, $kind, $filter);
        } elseif ($entity === 'clients') {
            try {
                // client.sys_groupid is not the customer's ownership group.
                $group = ReadCache::remember('ispconfig:client-group:' . $row['client_id'], static function () use ($provider, $row): array {
                    return ['id'=>self::validId(self::data($provider->rpc('client_get_groupid', ['client_id'=>(int)$row['client_id']])) )];
                });
                foreach (['websites','ftp','ssh','databases','database_users','mail_domains','mailboxes','forwards','zones','domains'] as $kind) {
                    if($only!==null&&$only!==$kind)continue;
                    $result[$kind] = self::collection($provider, $kind, ['sys_groupid'=>(int)$group['id']]);
                }
            } catch (\Throwable) { $result['ownership'] = ['ok'=>false,'rows'=>[],'error'=>'ic_owner_unavailable']; }
        } elseif ($entity === 'mail_domains') {
            foreach (['mailboxes','forwards'] as $kind) {
                if($only!==null&&$only!==$kind)continue;
                $all = self::collection($provider, $kind);
                $all['rows'] = array_values(array_filter($all['rows'], static function ($item) use ($kind, $row): bool {
                    $address = (string)($item[$kind === 'mailboxes' ? 'email' : 'source'] ?? '');
                    return strcasecmp(substr(strrchr($address,'@') ?: '',1), (string)$row['domain']) === 0;
                }));
                $result[$kind] = $all;
            }
        } elseif ($entity === 'database_users'&&($only===null||$only==='databases')) {
            $all = self::collection($provider, 'databases');
            $all['rows'] = array_values(array_filter($all['rows'], static fn ($database) => (string)($database['database_user_id'] ?? '') === (string)$row['database_user_id'] || (string)($database['database_ro_user_id'] ?? '') === (string)$row['database_user_id']));
            $result['databases'] = $all;
        }
        return $result;
    }

    public static function records(Provider $provider, string $zone): array
    {
        self::validId($zone);
        return ReadCache::remember('ispconfig:dns-records-v1:' . $zone, static function () use ($provider, $zone): array {
            $rows = []; $failed = [];
            foreach (self::RECORD_TYPES as $type) {
                try {
                    $records = self::data($provider->rpc('dns_'.$type.'_get', ['primary_id'=>['zone'=>(int)$zone]]));
                    if (!is_array($records) || ($records && !array_is_list($records))) throw new RuntimeException('ic_response_invalid');
                    foreach ($records as $row) if (is_array($row) && (string)($row['zone'] ?? '') === $zone) $rows[] = self::sanitize($row);
                } catch (\Throwable) { $failed[] = strtoupper($type); }
            }
            return ['rows'=>$rows, 'failed_types'=>$failed, 'ok'=>!$failed];
        });
    }

    public static function phpVersions(Provider $provider, string $server): array
    {
        self::validId($server);
        return ReadCache::remember('ispconfig:php-versions:' . $server, static function () use ($provider, $server): array {
            try {
                $rows = self::data($provider->rpc('server_get_php_versions', ['server_id'=>(int)$server,'php'=>'php-fpm','get_full_data'=>true]));
                if (!is_array($rows)) throw new RuntimeException('ic_response_invalid');
                return ['ok'=>true,'rows'=>array_values(array_map(self::sanitize(...), array_filter($rows, 'is_array')))];
            } catch (\Throwable) { return ['ok'=>false,'rows'=>[]]; }
        });
    }

    public static function groups(array $row): array
    {
        $groups = [];
        foreach ($row as $key=>$value) {
            $group = match (true) {
                (bool)preg_match('/^ssl|https|letsencrypt/', $key) => 'tls',
                (bool)preg_match('/php|ssi|cgi|perl|ruby|python|suexec/', $key) => 'runtime',
                (bool)preg_match('/limit_|quota|traffic|backup/', $key) => 'limits',
                (bool)preg_match('/^sys_|server|parent_|_id$/', $key) => 'assignment',
                (bool)preg_match('/contact|street|^zip$|^city$|country|telephone|mobile|^email$/', $key) => 'contact',
                default => 'general',
            };
            $groups[$group][$key] = $value;
        }
        return $groups;
    }

    public static function show(array $route, Auth $auth, array $catalog, bool $submitted, array $providers, ProviderRegistry $registry, Inventory $inventory, DatabaseManager $database): void
    {
        if ($submitted) { http_response_code(405); throw new RuntimeException('method_unavailable'); }
        $instanceContext = $route['instance_context'] ?? InstanceContext::resolve('ispconfig', $registry);
        self::$activeInstance = (string) ($instanceContext['instance'] ?? 'default');
        $provider = $registry->get('ispconfig', self::$activeInstance) ?? throw new RuntimeException('provider_not_found');
        $view = $_GET['view'] ?? '';
        $entity = $_GET['entity'] ?? 'websites';
        if (!is_string($view) || !in_array($view, ['', 'resources','detail','configuration','logs'], true) || !is_string($entity) || !isset(self::ENTITIES[$entity])) throw new RuntimeException('ic_invalid_target');
        if ($view === 'configuration') $entity = 'servers';
        $error = null; $record = null; $related = []; $records = null; $versions = null; $result = ['ok'=>false,'rows'=>[]];
        $search = is_string($_GET['search'] ?? '') ? mb_substr($_GET['search'] ?? '',0,128) : '';
        $page = filter_var($_GET['page'] ?? 0, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0,'max_range'=>200]]) ?: 0;
        $size=filter_var($_GET['size']??25,FILTER_VALIDATE_INT);$size=in_array($size,[25,50,100],true)?$size:25;
        $source=null;$sourceRecord=null;
        $total = 0;
        $overview = null;
        $labels = ['servers'=>[],'websites'=>[],'clients'=>[],'databaseUsers'=>[],'owners'=>[]];
        $pagination = ['rows'=>[],'total'=>0,'page'=>0,'size'=>$size,'pages'=>1,'search'=>$search];
        try {
            if ($view === '') {
                $counts = [];
                foreach (['websites', 'clients', 'mailboxes', 'databases', 'mail_domains', 'zones', 'cron'] as $kind) {
                    $cached = self::collection($provider, $kind);
                    $counts[$kind] = ($cached['ok'] ?? false) ? count($cached['rows'] ?? []) : null;
                }
                $overview = ['ok' => true, 'counts' => $counts];
            } elseif ($view === 'detail') {
                if (isset($_GET['group'])) {
                    if ($entity !== 'clients') throw new RuntimeException('ic_invalid_target');
                    $group = self::validId($_GET['group']);
                    $record = ReadCache::remember('ispconfig:group-client:' . $group, static function () use ($provider, $group): array {
                        $row = self::data($provider->rpc('client_get_by_groupid', ['group_id'=>(int)$group]));
                        if (!is_array($row) || !isset($row['client_id'])) throw new RuntimeException('ic_owner_unavailable');
                        return self::sanitize($row);
                    });
                } else $record = self::detail($provider, $entity, self::validId($_GET['id'] ?? ''));
                $related = self::related($provider, $entity, $record);
                if ($entity === 'zones') $records = self::records($provider, (string)$record['id']);
                if (in_array($entity, ['websites','servers'], true) && !empty($record['server_id'])) $versions = self::phpVersions($provider, (string)$record['server_id']);
                $labelRows = [$record];
                foreach ($related as $resource) {
                    if (($resource['ok'] ?? false) && is_array($resource['rows'] ?? null)) {
                        foreach (array_slice($resource['rows'], 0, 100) as $row) {
                            $labelRows[] = $row;
                        }
                    }
                }
                $labels = self::labels($provider, $labelRows);
            } elseif ($view !== 'logs') {
                if(isset($_GET['related_from'])||isset($_GET['related_id'])){
                    $source=$_GET['related_from']??'';
                    if(!is_string($source)||!in_array($source,['clients','websites','mail_domains','database_users'],true))throw new RuntimeException('ic_invalid_target');
                    $sourceRecord=self::detail($provider,$source,self::validId($_GET['related_id']??''));
                    $result=self::related($provider,$source,$sourceRecord,$entity)[$entity]??throw new RuntimeException('ic_invalid_target');
                }else $result = self::collection($provider, $entity);
                $pagination=self::paginate($entity,$result['rows'],$search,$page,$size);
                $result['rows']=$pagination['rows'];$total=$pagination['total'];$page=$pagination['page'];
                $labels = self::labels($provider, $pagination['rows']);
            }
        } catch (\Throwable $exception) {
            $error = in_array($exception->getMessage(), ['ic_invalid_target','ic_not_found','ic_owner_unavailable'], true) ? $exception->getMessage() : 'ic_read_failed';
            if ($error === 'ic_not_found') http_response_code(404);
            elseif ($error === 'ic_invalid_target') http_response_code(400);
        }
        $activity = array_values(array_filter($auth->allows('configure') ? $database->activity(100) : $database->ownActivity($auth->username(),100), static fn ($row) => $row['provider']==='ispconfig'));
        require $route['directory'] . '/management.php';
    }
}
