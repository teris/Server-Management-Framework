<?php
declare(strict_types=1);
namespace Smf\WebUi\Core;

use Smf\Sdk\Registry\ProviderRegistry;

/** Local presentation state only. Follow-up links never execute provider actions. */
final class WizardExperience
{
    public static function complete(string $provider, string $kind, array $context, Auth $auth, Inventory $inventory): void
    {
        $safe = [];
        foreach (['target','userid','node','environment','id'] as $key) {
            if (is_string($context[$key] ?? null) && strlen($context[$key]) <= 255 && !preg_match('/[\x00-\x1f\x7f]/', $context[$key])) $safe[$key] = $context[$key];
        }
        $_SESSION['wizard_success'] = ['provider'=>$provider, 'kind'=>$kind, 'context'=>$safe,
            'actor'=>$auth->username(), 'scope'=>hash('sha256',$_SESSION['credential']??''),
            'revision'=>$inventory->configurationRevision(), 'created'=>time()];
    }

    public static function draftReady(?array $draft, mixed $saved, Auth $auth): bool
    {
        return $draft && is_array($saved) && ($draft['actor']??'')===$auth->username()
            && time()-($draft['created']??0)<=600 && ($saved['provider']??null)===($draft['provider']??null)
            && ($saved['kind']??null)===($draft['kind']??null)
            && is_string($draft['token']??null) && is_string($saved['token']??null) && hash_equals($saved['token'],$draft['token']);
    }

    public static function consume(string $route, Auth $auth, ProviderRegistry $registry, Inventory $inventory): ?array
    {
        $receipt = $_SESSION['wizard_success'] ?? null;
        if (!is_array($receipt) || ($receipt['provider'] ?? '') !== $route) {
            return null;
        }
        if (!$auth->allows('view') || ($receipt['actor'] ?? '') !== $auth->username()
            || ($receipt['scope'] ?? '') !== hash('sha256', $_SESSION['credential'] ?? '')
            || time() - ($receipt['created'] ?? 0) > 600
            || ($receipt['revision'] ?? '') !== $inventory->configurationRevision()
            || !$registry->get($route)) {
            return null;
        }
        // Consume only after the receipt is valid so a failed check cannot drop a good draft.
        unset($_SESSION['wizard_success']);
        // The accepted SDK mutation proves the source connection for this receipt.
        // An explicitly failed cached read suppresses follow-ups without probing.
        $snapshot = ReadCache::peek('snapshot:' . $route);
        $links = $snapshot !== null && ($snapshot['ok'] ?? false) !== true
            ? []
            : self::links($route, $receipt['kind'], $receipt['context'], $auth);
        return ['links' => $links];
    }

    private static function links(string $provider, string $kind, array $context, Auth $auth): array
    {
        $args = $provider === 'portainer' && ctype_digit($context['target']??$context['environment']??'') ? ['environment'=>$context['target']??$context['environment']] : [];
        $links = [['label'=>'wizard_next_inventory','url'=>View::url($provider,$args)]];
        if ($provider === 'proxmox' && preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,127}$/D',$context['target']??$context['node']??'')) {
            $links[]=['label'=>'wizard_next_node','url'=>View::url($provider,['view'=>'node','node'=>$context['target']??$context['node']])];
        } elseif ($provider === 'ispconfig') {
            $links[0]['url']=View::url($provider,['view'=>'resources','entity'=>$kind==='dns_zone'?'zones':'websites']);
            $links[]=['label'=>'wizard_next_dns','url'=>View::url($provider,['view'=>'resources','entity'=>'zones'])];
        } elseif ($provider === 'nextcloud') {
            $links[0]['url']=View::url($provider,['view'=>$kind==='group'?'groups':'users']);
            if(in_array($kind,['user','membership'],true)&&($context['userid']??'')!=='')$links[]=['label'=>'wizard_next_user','url'=>View::url($provider,['view'=>'user','id'=>$context['userid']])];
        }
        if ($auth->allows('operate') && $kind!=='action') {
            $args=in_array($provider,['proxmox','portainer'],true)?['view'=>'create','kind'=>$kind]+(isset($context['target'])?['target'=>$context['target']]:[]):['view'=>'wizard','kind'=>$kind];
            $links[]=['label'=>'wizard_next_another','url'=>View::url($provider,$args)];
        }
        $unique=[];foreach($links as $link)$unique[$link['url']]=$link;
        return array_values(array_slice($unique,0,3));
    }
}
