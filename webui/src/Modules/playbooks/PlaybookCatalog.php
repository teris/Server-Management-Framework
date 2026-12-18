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
    ];

    public static function definition(string $id): ?array
    {
        return self::TEMPLATES[$id] ?? null;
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
            if (($step['optional'] ?? false) && empty($plan['check_certificate'])) {
                continue;
            }
            $steps[] = ['id' => $step['id'], 'label' => $step['label']];
        }
        return $steps;
    }
}
