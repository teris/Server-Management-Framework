<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/** i18n runbook snippets + optional Playbooks deep-link (no auto-execute). */
final class RunbookHints
{
    /**
     * @return array{hint_key:string,playbook_template:?string,url:?string}|null
     */
    public static function forIssue(string $issueKey, ?string $providerType = null): ?array
    {
        $key = strtolower(trim($issueKey));
        $map = [
            'overview_environment_offline' => ['hint_key' => 'runbook_env_offline', 'playbook_template' => 'container-redeploy'],
            'overview_node_offline' => ['hint_key' => 'runbook_node_offline', 'playbook_template' => null],
            'overview_incomplete_counts' => ['hint_key' => 'runbook_incomplete_counts', 'playbook_template' => null],
            'overview_auth_failed' => ['hint_key' => 'runbook_auth_failed', 'playbook_template' => null],
            'provider_error' => ['hint_key' => 'runbook_provider_error', 'playbook_template' => null],
            'certificate.expiry' => ['hint_key' => 'runbook_cert_expiry', 'playbook_template' => 'le-renew-reload'],
            'certificate.expiry.critical' => ['hint_key' => 'runbook_cert_expiry', 'playbook_template' => 'le-renew-reload'],
            'provider.health' => ['hint_key' => 'runbook_provider_health', 'playbook_template' => null],
        ];
        if ($providerType === 'letsencrypt' || str_contains($key, 'cert') || str_contains($key, 'ssl')) {
            $hit = $map['certificate.expiry'];
        } elseif (isset($map[$key])) {
            $hit = $map[$key];
        } elseif (str_contains($key, 'unhealthy') || str_contains($key, 'container')) {
            $hit = ['hint_key' => 'runbook_container_unhealthy', 'playbook_template' => 'container-redeploy'];
        } else {
            return null;
        }
        $template = $hit['playbook_template'];
        $url = null;
        if (is_string($template) && $template !== '') {
            $url = View::url('playbooks', ['template' => $template]);
        }
        return [
            'hint_key' => $hit['hint_key'],
            'playbook_template' => $template,
            'url' => $url,
        ];
    }
}
