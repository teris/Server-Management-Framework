<?php
declare(strict_types=1);

namespace Smf\WebUi\Modules\Playbooks;

use Smf\Sdk\Registry\ProviderRegistry;

/** Declarative playbook templates. Availability is registry-only; no live probes here. */
final class PlaybookCatalog
{
    public const TEMPLATES = [
        'lxc-dns' => [
            'title' => 'pb_template_lxc_dns',
            'help' => 'pb_template_lxc_dns_help',
            'required' => ['proxmox'],
            'needs_dns' => true,
            'needs_node' => true,
            'cert_optional' => true,
            'steps' => [
                ['id' => 'lxc_create', 'label' => 'pb_step_0'],
                ['id' => 'dns_a', 'label' => 'pb_step_1'],
                ['id' => 'cert_inventory', 'label' => 'pb_step_2', 'optional' => true],
            ],
        ],
        'website-dns' => [
            'title' => 'pb_template_website_dns',
            'help' => 'pb_template_website_dns_help',
            'required' => ['ispconfig'],
            'needs_dns' => true,
            'needs_node' => false,
            'cert_optional' => false,
            'steps' => [
                ['id' => 'website_create', 'label' => 'pb_step_website'],
                ['id' => 'dns_a', 'label' => 'pb_step_1'],
            ],
        ],
        'dns-cert' => [
            'title' => 'pb_template_dns_cert',
            'help' => 'pb_template_dns_cert_help',
            'required' => ['letsencrypt'],
            'needs_dns' => true,
            'needs_node' => false,
            'cert_optional' => false,
            'steps' => [
                ['id' => 'dns_a', 'label' => 'pb_step_1'],
                ['id' => 'cert_inventory', 'label' => 'pb_step_2'],
            ],
        ],
        'guest-dns-handoff' => [
            'title' => 'pb_template_guest_dns_handoff',
            'help' => 'pb_template_guest_dns_handoff_help',
            'required' => ['proxmox'],
            'needs_dns' => true,
            'needs_node' => true,
            'needs_guest' => true,
            'cert_optional' => true,
            'steps' => [
                ['id' => 'handoff_verify', 'label' => 'pb_step_handoff_verify'],
                ['id' => 'dns_a', 'label' => 'pb_step_1'],
                ['id' => 'cert_inventory', 'label' => 'pb_step_2', 'optional' => true],
            ],
        ],
        'container-redeploy' => [
            'title' => 'pb_template_container_redeploy',
            'help' => 'pb_template_container_redeploy_help',
            'required' => ['docker'],
            'needs_dns' => false,
            'needs_node' => false,
            'cert_optional' => false,
            'steps' => [
                ['id' => 'container_verify', 'label' => 'pb_step_container_verify'],
                ['id' => 'container_stop', 'label' => 'pb_step_container_stop'],
                ['id' => 'container_start', 'label' => 'pb_step_container_start'],
            ],
        ],
        'le-renew-reload' => [
            'title' => 'pb_template_le_renew_reload',
            'help' => 'pb_template_le_renew_reload_help',
            'required' => ['letsencrypt'],
            'needs_dns' => false,
            'needs_node' => false,
            'cert_optional' => false,
            'steps' => [
                ['id' => 'le_inventory', 'label' => 'pb_step_le_inventory'],
                ['id' => 'le_renew', 'label' => 'pb_step_le_renew'],
                ['id' => 'reload_hint', 'label' => 'pb_step_reload_hint', 'optional' => true, 'optional_key' => 'reload_hint'],
            ],
        ],
    ];

    /** Step-specific impact notices; verify/inventory/hint steps are read-only, stop/start/renew mutate. */
    private const IMPACT = [
        'handoff_verify' => 'pb_handoff_verify_impact',
        'container_verify' => 'pb_container_verify_impact',
        'container_stop' => 'pb_container_stop_impact',
        'container_start' => 'pb_container_start_impact',
        'le_inventory' => 'pb_le_inventory_impact',
        'reload_hint' => 'pb_reload_hint_impact',
    ];

    public static function definition(string $id): ?array
    {
        return self::TEMPLATES[$id] ?? null;
    }

    /** Translation key of the impact notice shown before a step is confirmed. */
    public static function impactKey(array $plan, string $stepId): string
    {
        if ($stepId === 'le_renew') {
            return !empty($plan['dry_run']) ? 'pb_le_renew_dry_impact' : 'pb_le_renew_impact';
        }
        if ($stepId === 'dns_a' && ($plan['dns']['provider'] ?? '') === 'ovh') {
            return 'pb_ovh_impact';
        }
        return self::IMPACT[$stepId] ?? 'pb_step_impact';
    }

    /** @return list<array{id:string,title:string,help:string,available:bool,missing:list<string>,needs_dns:bool,needs_node:bool}> */
    public static function list(ProviderRegistry $registry): array
    {
        $rows = [];
        foreach (self::TEMPLATES as $id => $definition) {
            $missing = [];
            foreach ($definition['required'] as $provider) {
                if ($registry->get($provider) === null) {
                    $missing[] = $provider;
                }
            }
            $dnsReady = !$definition['needs_dns'] || array_filter(
                PlaybookEngine::DNS_PROVIDERS,
                static fn (string $dns): bool => $registry->get($dns) !== null
            ) !== [];
            if ($definition['needs_dns'] && !$dnsReady) {
                $missing[] = 'dns';
            }
            $rows[] = [
                'id' => $id,
                'title' => $definition['title'],
                'help' => $definition['help'],
                'available' => $missing === [],
                'missing' => array_values(array_unique($missing)),
                'needs_dns' => $definition['needs_dns'],
                'needs_node' => $definition['needs_node'],
                'needs_guest' => (bool) ($definition['needs_guest'] ?? false),
            ];
        }
        return $rows;
    }

    /**
     * Effective steps for a concrete plan (optional cert may drop the last step).
     * @return list<array{id:string,label:string}>
     */
    public static function stepsForPlan(array $plan): array
    {
        $definition = self::definition((string) ($plan['template'] ?? 'lxc-dns')) ?? self::TEMPLATES['lxc-dns'];
        $steps = [];
        foreach ($definition['steps'] as $step) {
            if (($step['optional'] ?? false) && empty($plan[$step['optional_key'] ?? 'check_certificate'])) {
                continue;
            }
            $steps[] = ['id' => $step['id'], 'label' => $step['label']];
        }
        return $steps;
    }
}
