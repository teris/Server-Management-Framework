<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

final class PortainerUpdates
{
    public function __construct(
        private readonly MonitorState $storage,
        private readonly string $revision,
        private readonly int $userId,
        private readonly Closure $request,
    ) {}

    private static function endpoint(mixed $value): int
    {
        $endpoint = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($endpoint === false) throw new InvalidArgumentException('Ungültige Docker-Umgebung.');
        return $endpoint;
    }

    private static function id(mixed $value): string
    {
        if (!is_string($value) || !preg_match('/^[a-f0-9]{64}$/D', $value)) {
            throw new InvalidArgumentException('Ungültige Container-ID.');
        }
        return $value;
    }

    public function versions(mixed $endpoint): array
    {
        $id = $endpoint === null ? null : self::endpoint($endpoint);
        $status = $release = $docker = $environments = [];
        try {
            $status = ($this->request)('/api/system/status');
        } catch (RuntimeException) {}
        try {
            $release = ($this->request)('/api/system/version');
        } catch (RuntimeException) {}
        if ($id === null) {
            $environments = ($this->request)('/api/endpoints');
            if (!array_is_list($environments)) throw new RuntimeException('Portainer lieferte keine Umgebungsliste.');
        } else {
            try {
                $docker = ($this->request)("/api/endpoints/$id/docker/version");
            } catch (RuntimeException) {}
        }
        $serverVersion = $status['Version'] ?? $release['ServerVersion'] ?? null;
        $result = [
            'portainer' => $serverVersion,
            'latest' => !empty($release['UpdateAvailable']) ? ($release['LatestVersion'] ?? null) : null,
            'updateAvailable' => $release['UpdateAvailable'] ?? null,
            'docker' => $docker['Version'] ?? null,
            'api' => $docker['ApiVersion'] ?? null,
        ];
        if ($id !== null) return $result;

        $rows = [];
        foreach ($environments as $environment) {
            $type = $environment['Type'] ?? null;
            $endpointId = $environment['Id'] ?? null;
            if (!in_array($type, [1, 2, 4], true) || !is_int($endpointId) || $endpointId < 1) continue;
            $agent = $type === 1 ? null : ($environment['Agent']['Version'] ?? null);
            $agent = is_string($agent) && $agent !== '' ? $agent : null;
            $target = $type === 1 ? null : $serverVersion;
            $state = $type === 1 ? 'direct' : self::agentState($agent, $target);
            $snapshots = $environment['Snapshots'] ?? [];
            $snapshot = $snapshots ? end($snapshots) : [];
            $rows[] = [
                'id' => $endpointId,
                'name' => is_string($environment['Name'] ?? null)
                    ? substr($environment['Name'], 0, 120) : 'Umgebung ' . $endpointId,
                'docker' => $snapshot['DockerVersion'] ?? null,
                'agent' => $agent,
                'target' => $target,
                'state' => $state,
            ];
            if (count($rows) >= 100) break;
        }
        return $result + ['environments' => $rows, 'channel' => $release['VersionSupport'] ?? null, 'observed' => time()];
    }

    private static function agentState(mixed $agent, mixed $target): string
    {
        foreach ([$agent, $target] as $version) {
            if (!is_string($version) || !preg_match('/^v?[0-9]+(?:\.[0-9]+){1,2}$/D', $version)) return 'unknown';
        }
        return match (version_compare(ltrim($agent, 'v'), ltrim($target, 'v'))) {
            -1 => 'outdated',
            1 => 'newer',
            default => 'current',
        };
    }

    private function agentVersionCheck(int $endpoint, string $prefix, string $reference): array
    {
        try {
            $environment = ($this->request)("/api/endpoints/$endpoint");
            $server = ($this->request)('/api/system/status');
        } catch (RuntimeException) {
            return ['state' => 'unknown', 'message' => 'Portainer-Agent-Version konnte nicht geprüft werden.'];
        }
        $installed = $environment['Agent']['Version'] ?? null;
        $target = $server['Version'] ?? null;
        $state = self::agentState($installed, $target);
        $result = ['scope' => 'portainer-agent', 'installedVersion' => $installed, 'targetVersion' => $target];
        if ($state === 'unknown') return $result + ['state' => 'unknown', 'message' => 'Agent- oder Serverversion ist nicht ermittelbar.'];
        if ($state === 'newer') return $result + ['state' => 'newer', 'message' => 'Der Agent ist neuer als der Portainer-Server.'];
        if ($state === 'current') return $result + ['state' => 'current', 'message' => 'Die Agent-Version entspricht dem Portainer-Server.'];

        $targetImage = 'docker.io/portainer/agent:' . ltrim($target, 'v');
        $result += ['state' => 'available', 'targetImage' => $targetImage, 'image' => $reference];
        try {
            $remote = ($this->request)("$prefix/distribution/" . rawurlencode($targetImage) . '/json');
            if ($digest = self::digest($remote['Descriptor']['digest'] ?? null)) {
                return $result + ['latest' => $digest, 'message' => 'Der Agent benötigt das angegebene Ziel-Image. Der Wechsel muss auf dem Docker-Host oder im verwaltenden Stack erfolgen.'];
            }
        } catch (RuntimeException) {}
        return $result + ['message' => 'Agent-Update erkannt. Das Ziel-Image konnte über die Docker-Umgebung nicht bestätigt werden.'];
    }

    public function check(mixed $endpoint, mixed $container): array
    {
        $id = self::endpoint($endpoint);
        $containerId = self::id($container);
        $plan = $this->inspect($id, $containerId);
        $visible = array_intersect_key($plan, array_flip(['state', 'message', 'target', 'kind', 'image', 'current', 'latest', 'startsContainer', 'downloaded', 'currentVersion', 'scope', 'installedVersion', 'targetVersion', 'targetImage']));
        if ($plan['state'] !== 'available' || !isset($plan['path'])) return $visible;

        $confirmation = bin2hex(random_bytes(24));
        $this->storage->change('update-plans', function (array &$pending) use ($confirmation, $id, $containerId, $plan): void {
            $pending = array_filter($pending, static fn(array $item): bool => $item['expires'] >= time());
            if (count($pending) >= 100) throw new RuntimeException('Zu viele ausstehende Bestätigungen.');
            $pending[hash('sha256', $confirmation)] = [
                'user' => $this->userId, 'revision' => $this->revision, 'expires' => time() + 300,
                'endpoint' => $id, 'container' => $containerId, 'fingerprint' => self::fingerprint($plan),
            ];
        });
        return $visible + ['confirmation' => $confirmation, 'endpoint' => $id];
    }

    public function apply(mixed $confirmation): array
    {
        if (!is_string($confirmation) || !preg_match('/^[a-f0-9]{48}$/D', $confirmation)) {
            throw new InvalidArgumentException('Ungültige Update-Bestätigung.');
        }
        $pending = $this->storage->change('update-plans', function (array &$plans) use ($confirmation): array {
            $key = hash('sha256', $confirmation);
            $plan = $plans[$key] ?? null;
            if (!$plan || $plan['user'] !== $this->userId || $plan['revision'] !== $this->revision || $plan['expires'] < time()) {
                throw new RuntimeException('Die Bestätigung ist ungültig oder abgelaufen. Prüfe das Update erneut.');
            }
            unset($plans[$key]);
            return $plan;
        });
        $endpoint = $pending['endpoint'];
        $lockPath = HttpSecurity::privateDirectory('portainer') . '/update-' . $endpoint . '.lock';
        if (is_link($lockPath) || !($lock = fopen($lockPath, 'c'))) throw new RuntimeException('Update-Sperre nicht verfügbar.');
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('In dieser Docker-Umgebung läuft bereits ein Update.');
            if (($this->storage->get('connection')['revision'] ?? null) !== $this->revision) {
                throw new RuntimeException('Die Portainer-Verbindung wurde geändert.');
            }
            $plan = $this->inspect($endpoint, $pending['container']);
            if ($plan['state'] !== 'available' || !isset($plan['path']) ||
                !hash_equals($pending['fingerprint'], self::fingerprint($plan))) {
                throw new RuntimeException('Ziel, Konfiguration oder Image haben sich geändert. Prüfe das Update erneut.');
            }
            if (($this->storage->get('connection')['revision'] ?? null) !== $this->revision) {
                throw new RuntimeException('Die Portainer-Verbindung wurde geändert.');
            }
            $result = ($this->request)($plan['path'], $plan['method'], $plan['payload'], 20000);
            if ($plan['kind'] !== 'container') {
                return ['message' => 'Portainer hat die Bereitstellung angenommen. Prüfe den Laufzustand im Inventar.'];
            }
            try {
                $id = self::id($result['Id'] ?? $result['ID'] ?? null);
                $check = ($this->request)("/api/endpoints/$endpoint/docker/containers/$id/json");
                $running = $check['State']['Running'] ?? false;
                $health = $check['State']['Health']['Status'] ?? null;
                return ['message' => $running
                    ? 'Container neu erstellt und läuft.' . ($health ? ' Healthcheck: ' . $health . '.' : '')
                    : 'Container neu erstellt. Der Laufzustand ist noch nicht bestätigt.'];
            } catch (RuntimeException | InvalidArgumentException) {
                return ['message' => 'Portainer hat das Update angenommen. Der Laufzustand ist noch nicht bestätigt.'];
            }
        } finally {
            fclose($lock);
        }
    }

    private static function fingerprint(array $plan): string
    {
        unset($plan['downloaded'], $plan['currentVersion']);
        return hash('sha256', json_encode($plan, JSON_THROW_ON_ERROR));
    }

    private static function digest(mixed $input): ?string
    {
        return is_string($input) && preg_match('/^sha256:[a-f0-9]{64}$/D', $input) ? $input : null;
    }

    private static function reference(string $value): ?array
    {
        if (str_starts_with($value, 'sha256:') || !preg_match(
            '~^([a-z0-9._/-]+(?::[0-9]+/[a-z0-9._/-]+)?)(?::([a-zA-Z0-9_][a-zA-Z0-9_.-]{0,127}))?$~D',
            $value, $parts)) return null;
        $name = $parts[1];
        $segments = explode('/', $name);
        if (in_array('', $segments, true) || array_intersect($segments, ['.', '..'])) return null;
        if (count($segments) === 1 || !strpbrk($segments[0], '.:')) {
            if (($segments[0] ?? '') !== 'localhost' || count($segments) === 1) $name = 'docker.io/' . $name;
        }
        $name = preg_replace('~^(?:index|registry-1)\.docker\.io/~', 'docker.io/', $name);
        if (str_starts_with($name, 'docker.io/') && substr_count($name, '/') === 1) {
            $name = 'docker.io/library/' . substr($name, strlen('docker.io/'));
        }
        return [$name, $parts[2] ?? 'latest'];
    }

    private function hasRepoDigest(array $digests, string $repository, string $expected): bool
    {
        foreach ($digests as $digest) {
            if (!is_string($digest)) continue;
            [$name, $value] = array_pad(explode('@', $digest, 2), 2, null);
            if ($value === $expected && (self::reference($name)[0] ?? null) === $repository) return true;
        }
        return false;
    }

    private function inspect(int $endpoint, string $id): array
    {
        $prefix = "/api/endpoints/$endpoint/docker";
        $container = ($this->request)("$prefix/containers/$id/json");
        $labels = $container['Config']['Labels'] ?? [];
        $image = $container['Config']['Image'] ?? '';
        $target = ltrim((string) ($container['Name'] ?? ''), '/');
        $kind = 'container';
        $stackName = $labels['com.docker.stack.namespace'] ?? $labels['com.docker.compose.project'] ?? null;
        $service = [];
        $pinned = null;
        if (isset($labels['com.docker.swarm.service.id'])) {
            $serviceId = $labels['com.docker.swarm.service.id'];
            if (!is_string($serviceId) || !preg_match('/^[a-z0-9]{25}$/D', $serviceId)) {
                return ['state' => 'unknown', 'message' => 'Swarm-Dienst konnte nicht eindeutig zugeordnet werden.'];
            }
            $service = ($this->request)("$prefix/services/$serviceId");
            $field = $service['Spec']['TaskTemplate']['ContainerSpec']['Image'] ?? '';
            [$image, $pin] = array_pad(explode('@', $field, 2), 2, null);
            $pinned = self::digest($pin);
            $kind = 'service';
            $target = $service['Spec']['Name'] ?? $target;
        }

        $ref = is_string($image) ? self::reference($image) : null;
        $imageId = self::digest($container['Image'] ?? null);
        if (!$ref || (!$imageId && !$pinned)) {
            return ['state' => 'unknown', 'message' => 'Das Image ist fest gepinnt oder hat keinen prüfbaren Registry-Tag.'];
        }
        [$repo, $tag] = $ref;
        $reference = "$repo:$tag";
        $result = ['target' => $target, 'kind' => $kind, 'image' => $reference];
        if ($repo === 'docker.io/portainer/agent') {
            return array_replace($result, $this->agentVersionCheck($endpoint, $prefix, $reference));
        }

        try {
            $remote = ($this->request)("$prefix/distribution/" . rawurlencode($reference) . '/json');
            $local = $imageId ? ($this->request)("$prefix/images/" . rawurlencode($imageId) . '/json') : [];
        } catch (RuntimeException) {
            return $result + ['state' => 'unknown', 'message' => 'Registry oder lokales Image konnte nicht gelesen werden.'];
        }
        $version = $local['Config']['Labels']['org.opencontainers.image.version'] ?? null;
        if (is_string($version) && $version !== '') $result['currentVersion'] = substr($version, 0, 100);
        $latest = self::digest($remote['Descriptor']['digest'] ?? null);
        $current = $pinned ? [$pinned] : [];
        if (!$pinned) {
            $digests = $local['RepoDigests'] ?? [];
            if (!$digests && $imageId) {
                try {
                    foreach (($this->request)("$prefix/images/json") as $entry) {
                        if (($entry['Id'] ?? null) === $imageId) $digests = $entry['RepoDigests'] ?? [];
                    }
                } catch (RuntimeException) {}
            }
            foreach ($digests as $digest) {
                if (!is_string($digest)) continue;
                [$digestRepo, $hash] = array_pad(explode('@', $digest, 2), 2, null);
                if ((self::reference($digestRepo)[0] ?? null) === $repo && self::digest($hash)) $current[] = $hash;
            }
        }
        if (!$latest || !$current) return $result + ['state' => 'unknown', 'message' => 'Registry-Digest oder lokaler Repo-Digest fehlt.'];

        $result += ['current' => implode(', ', $current), 'latest' => $latest];
        if (in_array($latest, $current, true)) return $result + ['state' => 'current', 'message' => 'Das installierte Image entspricht dem Registry-Stand dieses Tags.'];
        $media = $remote['Descriptor']['mediaType'] ?? '';
        $index = in_array($media, ['application/vnd.oci.image.index.v1+json',
            'application/vnd.docker.distribution.manifest.list.v2+json'], true);
        $localMedia = in_array($local['Descriptor']['digest'] ?? null, $current, true)
            ? ($local['Descriptor']['mediaType'] ?? null) : null;
        if ($index && !$pinned && !$localMedia && count($current) === 1) {
            // An older engine may only store the digest; ask the registry what that digest describes.
            try {
                $previous = ($this->request)("$prefix/distribution/" . rawurlencode("$repo@$current[0]") . '/json');
                if (($previous['Descriptor']['digest'] ?? null) === $current[0]) {
                    $localMedia = $previous['Descriptor']['mediaType'] ?? null;
                }
            } catch (RuntimeException) {}
        }
        $platforms = $remote['Platforms'] ?? [];
        $matchingPlatform = array_filter($platforms, static fn(array $platform): bool =>
            ($platform['os'] ?? null) === ($local['Os'] ?? null) &&
            ($platform['architecture'] ?? null) === ($local['Architecture'] ?? null) &&
            (empty($local['Variant']) || ($platform['variant'] ?? null) === $local['Variant']));
        $manifestTypes = ['application/vnd.oci.image.manifest.v1+json',
            'application/vnd.docker.distribution.manifest.v2+json'];
        if ((!$pinned && !$matchingPlatform) ||
            (!$pinned && $index && !in_array($localMedia, ['application/vnd.oci.image.index.v1+json',
                'application/vnd.docker.distribution.manifest.list.v2+json'], true)) ||
            (!$pinned && !$index && !in_array($media, $manifestTypes, true))) {
            return $result + ['state' => 'unknown', 'message' => 'Die Registry-Digests sind für dieses Image nicht eindeutig vergleichbar.'];
        }

        $result['state'] = 'available';
        try {
            $tagged = ($this->request)("$prefix/images/" . rawurlencode($reference) . '/json');
            $result['downloaded'] = self::digest($tagged['Id'] ?? null) !== null && $tagged['Id'] !== $imageId
                && $this->hasRepoDigest($tagged['RepoDigests'] ?? [], $repo, $latest);
        } catch (RuntimeException) {}

        if ($stackName) {
            return array_replace($result, $this->stack($endpoint, $stackName));
        }
        if ($kind === 'service') {
            $version = $service['Version']['Index'] ?? null;
            if (!is_int($version)) return $result + ['message' => 'Die Swarm-Dienstversion fehlt.'];
            $spec = $service['Spec'];
            $spec['TaskTemplate']['ContainerSpec']['Image'] = "$reference@$latest";
            return $result + ['message' => 'Swarm-Dienst wird mit dem neuen Image aktualisiert.',
                'path' => "$prefix/services/$serviceId/update?version=$version&registryAuthFrom=spec",
                'method' => 'POST', 'payload' => $spec];
        }
        $result['startsContainer'] = empty($container['State']['Running']);
        $result['container_config'] = hash('sha256', json_encode([$container['Config'], $container['HostConfig'] ?? [],
            $container['Mounts'] ?? [], $container['NetworkSettings']['Networks'] ?? []], JSON_THROW_ON_ERROR));
        $message = $result['startsContainer']
            ? 'Portainer ersetzt den gestoppten Container und startet ihn anschließend.'
            : 'Portainer zieht das Image erneut und ersetzt den laufenden Einzelcontainer.';
        return $result + ['message' => $message, 'path' => "/api/docker/$endpoint/containers/$id/recreate", 'method' => 'POST', 'payload' => ['PullImage' => true]];
    }

    private function stack(int $endpoint, mixed $name): array
    {
        $target = ['kind' => 'stack', 'target' => is_string($name) ? $name : '–'];
        $message = 'Der Stack ist dieser Portainer-Umgebung nicht eindeutig zugeordnet.';
        $matches = array_values(array_filter(($this->request)('/api/stacks'), static fn(array $stack): bool =>
            ($stack['EndpointId'] ?? null) === $endpoint && ($stack['Name'] ?? null) === $name));
        $id = $matches[0]['Id'] ?? null;
        if (count($matches) !== 1 || !is_int($id) || $id < 1) return $target + ['message' => $message];
        $stack = ($this->request)("/api/stacks/$id");
        if (($stack['EndpointId'] ?? null) !== $endpoint || ($stack['Name'] ?? null) !== $name ||
            !in_array($stack['Type'] ?? null, [1, 2], true) || ($stack['Status'] ?? null) !== 1) {
            return $target + ['message' => 'Aktualisierbar sind aktive Docker-Stacks dieser Umgebung.'];
        }
        $prune = (bool) ($stack['Option']['Prune'] ?? false);
        $payload = ['PullImage' => true, 'RepullImageAndRedeploy' => true, 'Prune' => $prune,
            'Env' => $stack['Env'] ?? []];
        $path = "/api/stacks/$id";
        $git = $stack['GitConfig'] ?? null;
        if ($git) {
            $path .= '/git/redeploy';
            $auth = $git['Authentication'] ?? null;
            if (!empty($auth['GitCredentialID'])) {
                return $target + ['message' => 'Dieser Stack verwendet einen zentral hinterlegten Git-Zugang. '
                    . 'Bitte löse seine Neubereitstellung direkt in Portainer aus.'];
            }
            $payload['RepositoryReferenceName'] = $git['ReferenceName'] ?? '';
            $payload['RepositoryAuthentication'] = !empty($auth);
            if ($auth) {
                $payload['RepositoryUsername'] = $auth['Username'] ?? '';
                $payload['RepositoryAuthorizationType'] = $auth['AuthorizationType'] ?? 0;
            }
        } else {
            $file = ($this->request)("/api/stacks/$id/file");
            $payload['StackFileContent'] = $file['StackFileContent'] ?? '';
            if (!is_string($payload['StackFileContent']) || $payload['StackFileContent'] === '') {
                return $target + ['message' => 'Die Stack-Definition konnte nicht geladen werden.'];
            }
        }
        $target['stack_revision'] = hash('sha256', json_encode([$stack['UpdateDate'] ?? null,
            $stack['GitConfig'] ?? null, $stack['Env'] ?? null], JSON_THROW_ON_ERROR));
        $message = 'Der gesamte Stack wird anhand seiner bestehenden Definition neu bereitgestellt.';
        if ($prune) $message .= ' Die gespeicherte Bereinigung nicht mehr enthaltener Dienste ist aktiv.';
        return $target + ['message' => $message, 'path' => "$path?endpointId=$endpoint", 'method' => 'PUT', 'payload' => $payload];
    }
}
