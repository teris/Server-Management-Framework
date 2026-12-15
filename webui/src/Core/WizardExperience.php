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
        foreach (['target','userid','node','environment','id','kind'] as $key) {
            if (is_string($context[$key] ?? null) && strlen($context[$key]) <= 255 && !preg_match('/[\x00-\x1f\x7f]/', $context[$key])) {
                $safe[$key] = $context[$key];
            }
        }
        $_SESSION['wizard_success'] = [
            'provider' => $provider,
            'kind' => $kind,
            'context' => $safe,
            'actor' => $auth->username(),
            'scope' => hash('sha256', $_SESSION['credential'] ?? ''),
            'revision' => $inventory->configurationRevision(),
            'created' => time(),
        ];
    }

    public static function draftReady(?array $draft, mixed $saved, Auth $auth): bool
    {
        return $draft && is_array($saved) && ($draft['actor'] ?? '') === $auth->username()
            && time() - ($draft['created'] ?? 0) <= WizardDraftStore::TTL && ($saved['provider'] ?? null) === ($draft['provider'] ?? null)
            && ($saved['kind'] ?? null) === ($draft['kind'] ?? null)
            && is_string($draft['token'] ?? null) && is_string($saved['token'] ?? null) && hash_equals($saved['token'], $draft['token']);
    }

    public static function consume(string $route, Auth $auth, ProviderRegistry $registry, Inventory $inventory): ?array
    {
        $receipt = $_SESSION['wizard_success'] ?? null;
        if (!is_array($receipt) || ($receipt['provider'] ?? '') !== $route) {
            return null;
        }
        if (!$auth->allows('view') || ($receipt['actor'] ?? '') !== $auth->username()
            || ($receipt['scope'] ?? '') !== hash('sha256', $_SESSION['credential'] ?? '')
            || time() - ($receipt['created'] ?? 0) > WizardDraftStore::TTL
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
            : self::links($route, $receipt['kind'], $receipt['context'], $auth, $registry);
        return ['links' => $links];
    }

    /** @return list<array{label:string,url:string}> */
    private static function links(string $provider, string $kind, array $context, Auth $auth, ProviderRegistry $registry): array
    {
        if (!$registry->get($provider)) {
            return [];
        }
        $args = $provider === 'portainer' && ctype_digit($context['target'] ?? $context['environment'] ?? '')
            ? ['environment' => $context['target'] ?? $context['environment']]
            : [];
        $links = [['label' => 'wizard_next_inventory', 'url' => View::url($provider, $args)]];

        if ($provider === 'proxmox') {
            $node = $context['target'] ?? $context['node'] ?? '';
            $id = $context['id'] ?? '';
            $guestKind = $context['kind'] ?? '';
            if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,127}$/D', $node)) {
                if (ctype_digit($id) && in_array($guestKind, ['qemu', 'lxc'], true)) {
                    $links[] = ['label' => 'wizard_next_detail', 'url' => View::url($provider, ['view' => 'detail', 'kind' => $guestKind, 'node' => $node, 'id' => $id])];
                } else {
                    $links[] = ['label' => 'wizard_next_node', 'url' => View::url($provider, ['view' => 'node', 'node' => $node])];
                }
            }
        } elseif ($provider === 'portainer') {
            $environment = $context['target'] ?? $context['environment'] ?? '';
            $id = $context['id'] ?? '';
            if (ctype_digit($environment) && preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,127}$/D', $id)) {
                $links[] = ['label' => 'wizard_next_detail', 'url' => View::url($provider, ['view' => 'detail', 'environment' => $environment, 'id' => $id])];
            }
        } elseif ($provider === 'docker') {
            $id = $context['id'] ?? '';
            if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,127}$/D', $id)) {
                $links[] = ['label' => 'wizard_next_detail', 'url' => View::url($provider, ['view' => 'detail', 'id' => $id])];
            }
        } elseif ($provider === 'ispconfig') {
            $links[0]['url'] = View::url($provider, ['view' => 'resources', 'entity' => $kind === 'dns_zone' ? 'zones' : 'websites']);
            if ($registry->get('ispconfig')) {
                $links[] = ['label' => 'wizard_next_dns', 'url' => View::url($provider, ['view' => 'resources', 'entity' => 'zones'])];
            }
        } elseif ($provider === 'nextcloud') {
            $links[0]['url'] = View::url($provider, ['view' => $kind === 'group' ? 'groups' : 'users']);
            if (in_array($kind, ['user', 'membership'], true) && ($context['userid'] ?? '') !== '') {
                $links[] = ['label' => 'wizard_next_user', 'url' => View::url($provider, ['view' => 'user', 'id' => $context['userid']])];
            }
        } elseif ($provider === 'ovh') {
            $links[0]['url'] = View::url($provider, ['view' => 'overview']);
        }

        if ($auth->allows('operate') && $kind !== 'action') {
            $createArgs = in_array($provider, ['proxmox', 'portainer'], true)
                ? ['view' => 'create', 'kind' => $kind] + (isset($context['target']) ? ['target' => $context['target']] : [])
                : (in_array($provider, ['ispconfig', 'nextcloud'], true)
                    ? ['view' => 'wizard', 'kind' => $kind]
                    : null);
            if ($createArgs !== null) {
                $links[] = ['label' => 'wizard_next_another', 'url' => View::url($provider, $createArgs)];
            }
        }

        $unique = [];
        foreach ($links as $link) {
            $unique[$link['url']] = $link;
        }
        return array_values(array_slice($unique, 0, 3));
    }
}
