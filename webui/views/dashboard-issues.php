<?php
declare(strict_types=1);
use Smf\WebUi\Core\{RunbookHints, View};
use Smf\Sdk\Config\ConfigLoader;
?>
<?php foreach ($snapshot['issues'] ?? [] as $issue):
    $ticketSubject = rawurlencode(mb_substr((string) ($issue['key'] ?? 'issue'), 0, 180));
    $ticketBody = rawurlencode(mb_substr((string) ($issue['key'] ?? ''), 0, 500));
    $runtime = rawurlencode((string) ($module['runtime_key'] ?? $id));
    $hint = RunbookHints::forIssue((string) ($issue['key'] ?? ''), ConfigLoader::providerType((string) ($module['runtime_key'] ?? $id)));
?><div class="overview-issue <?= $issue['severity'] === 'danger' ? 'critical' : '' ?>"><span class="status-dot"></span><div><strong><?= View::t('module_title', module: $module['language_module']) ?></strong><p><?= $t($issue['key']) ?></p>
<?php if ($hint !== null): ?><p class="muted runbook-hint"><?= $t($hint['hint_key']) ?></p><?php if ($hint['url']): ?><a class="text-link" href="<?= $escape($hint['url']) ?>"><?= $t('runbook_open_playbook') ?> →</a><?php endif ?><?php endif ?>
<a class="text-link" href="<?= $escape(\Smf\WebUi\Core\DashboardOverview::workspaceUrl($id)) ?>"><?= $t('open') ?> →</a>
<a class="text-link" href="?route=tickets&amp;subject=<?= $ticketSubject ?>&amp;body=<?= $ticketBody ?>&amp;provider_runtime_key=<?= $runtime ?>#ticket-create"><?= View::t('ticket_from_problem', module: 'tickets') ?></a>
</div></div><?php endforeach ?>
