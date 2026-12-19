<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/** Anonymous HTML status page + embed (no session chrome, no secrets). */
final class StatusPublicController
{
    public static function render(string $routeId, DatabaseManager $database): never
    {
        $settings = StatusMonitor::settings($database);
        try {
            StatusMonitor::rateLimit(
                $database,
                StatusMonitor::RATE_PREFIX,
                (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'),
                StatusMonitor::PUBLIC_RATE_PER_MINUTE
            );
        } catch (\RuntimeException) {
            http_response_code(429);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'rate_limited';
            exit;
        }

        $snapshot = StatusMonitor::publicSnapshot($database);
        StatusMonitor::assertPublicSafe($snapshot);

        LanguageManager::getInstance();
        $lang = LanguageManager::getInstance()->getCurrentLanguage();
        $escape = View::escape(...);
        $t = View::t(...);

        if ($routeId === 'status-embed') {
            self::renderEmbed($snapshot, $settings, $escape, $t, $lang);
        }
        self::renderPage($snapshot, $settings, $escape, $t, $lang);
    }

    /** @param array<string,mixed> $snapshot */
    private static function renderPage(array $snapshot, array $settings, callable $escape, callable $t, string $lang): never
    {
        $overall = (string) ($snapshot['overall'] ?? 'unknown');
        $disabled = !empty($snapshot['disabled']);
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: public, max-age=' . max(5, (int) $settings['cache_ttl']));
        header('X-Robots-Tag: noindex');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src 'none'; frame-ancestors *");
        ?>
<!doctype html>
<html lang="<?= $escape($lang) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $escape($t('status_public_title')) ?></title>
<style>
:root { color-scheme: light dark; --bg:#0f1419; --fg:#e8eef5; --muted:#9aa7b5; --ok:#3dd68c; --warn:#f5a524; --crit:#f31260; --maint:#7aa2ff; --card:#1a222c; --border:#2a3542; }
@media (prefers-color-scheme: light) { :root { --bg:#f4f7fb; --fg:#15202b; --muted:#5b6b7c; --card:#fff; --border:#d7e0ea; } }
body { margin:0; font:15px/1.45 system-ui,sans-serif; background:var(--bg); color:var(--fg); }
main { max-width:720px; margin:0 auto; padding:32px 16px 48px; }
h1 { font-size:1.6rem; margin:0 0 8px; }
.muted { color:var(--muted); }
.overall { display:inline-flex; align-items:center; gap:8px; padding:8px 14px; border-radius:999px; border:1px solid var(--border); background:var(--card); font-weight:600; text-transform:uppercase; letter-spacing:.04em; font-size:12px; }
.overall.ok { color:var(--ok); } .overall.warn { color:var(--warn); } .overall.crit { color:var(--crit); } .overall.maintenance { color:var(--maint); } .overall.unknown { color:var(--muted); }
.banner { margin:16px 0; padding:12px 14px; border-radius:8px; border:1px solid var(--maint); background:color-mix(in srgb, var(--maint) 12%, var(--card)); }
.note { margin:16px 0; padding:12px 14px; border-radius:8px; border:1px solid var(--border); background:var(--card); white-space:pre-wrap; }
.list { list-style:none; margin:24px 0 0; padding:0; display:grid; gap:10px; }
.list li { display:flex; justify-content:space-between; gap:12px; padding:12px 14px; border:1px solid var(--border); border-radius:8px; background:var(--card); }
.badge { font-size:11px; font-weight:650; text-transform:uppercase; }
.badge.ok { color:var(--ok); } .badge.warn { color:var(--warn); } .badge.crit { color:var(--crit); } .badge.maintenance { color:var(--maint); } .badge.unknown { color:var(--muted); }
.incidents { margin-top:28px; }
.incidents article { padding:12px 0; border-bottom:1px solid var(--border); }
footer { margin-top:28px; font-size:12px; color:var(--muted); }
</style>
</head>
<body>
<main>
<h1><?= $escape($t('status_public_title')) ?></h1>
<p class="muted"><?= $escape($t('status_public_help')) ?></p>
<?php if ($disabled): ?>
<p class="muted"><?= $escape($t('status_public_disabled')) ?></p>
<?php else: ?>
<p><span class="overall <?= $escape($overall) ?>"><?= $escape($t('status_level_' . $overall)) ?></span></p>
<?php if (!empty($snapshot['banner'])): ?>
<p class="banner" role="status"><?= $escape((string) $snapshot['banner']) ?></p>
<?php endif ?>
<?php if (!empty($snapshot['operator_note'])): ?>
<p class="note" role="note"><?= $escape((string) $snapshot['operator_note']) ?></p>
<?php endif ?>
<ul class="list">
<?php foreach (($snapshot['components'] ?? []) as $component): ?>
<li><span><?= $escape((string) $component['label']) ?></span><span class="badge <?= $escape((string) $component['status']) ?>"><?= $escape($t('status_level_' . $component['status'])) ?></span></li>
<?php endforeach ?>
</ul>
<?php if (($snapshot['incidents'] ?? []) !== []): ?>
<section class="incidents">
<h2><?= $escape($t('status_incidents_title')) ?></h2>
<?php foreach ($snapshot['incidents'] as $incident): ?>
<article>
<strong><?= $escape((string) $incident['title']) ?></strong>
<span class="badge <?= $escape((string) $incident['severity']) ?>"><?= $escape($t('status_level_' . $incident['severity'])) ?></span>
· <span class="muted"><?= $escape($t('status_incident_' . $incident['state'])) ?></span>
<?php if (!empty($incident['message'])): ?><p class="muted"><?= $escape((string) $incident['message']) ?></p><?php endif ?>
</article>
<?php endforeach ?>
</section>
<?php endif ?>
<footer><?= $escape($t('status_updated_at')) ?>: <?= $escape(gmdate('Y-m-d H:i:s', (int) ($snapshot['updated_at'] ?? time()))) ?> UTC
· <?= $escape($t('status_poll_hint', ['seconds' => (string) ($snapshot['poll_interval_hint'] ?? 60)])) ?></footer>
<?php endif ?>
</main>
</body>
</html>
<?php
        exit;
    }

    /** @param array<string,mixed> $snapshot */
    private static function renderEmbed(array $snapshot, array $settings, callable $escape, callable $t, string $lang): never
    {
        $overall = (string) ($snapshot['overall'] ?? 'unknown');
        $map = ['ok' => 'ok', 'warn' => 'warn', 'crit' => 'down', 'maintenance' => 'warn', 'unknown' => 'down'];
        $badge = $map[$overall] ?? 'down';
        $statusUrl = '/?route=status';
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: public, max-age=' . max(5, (int) $settings['cache_ttl']));
        header('Access-Control-Allow-Origin: *');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; script-src 'none'; frame-ancestors *");
        header('X-Frame-Options: ALLOWALL'); // overridden by CSP frame-ancestors
        ?>
<!doctype html>
<html lang="<?= $escape($lang) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $escape($t('status_embed_title')) ?></title>
<style>
html,body{margin:0;background:transparent;font:13px/1.3 system-ui,sans-serif}
a{display:inline-flex;align-items:center;gap:8px;padding:8px 12px;border-radius:999px;text-decoration:none;border:1px solid #2a3542;background:#1a222c;color:#e8eef5}
.dot{width:8px;height:8px;border-radius:50%}
.ok .dot{background:#3dd68c}.warn .dot{background:#f5a524}.down .dot{background:#f31260}
</style>
</head>
<body>
<a class="<?= $escape($badge) ?>" href="<?= $escape($statusUrl) ?>" target="_blank" rel="noopener noreferrer">
<span class="dot" aria-hidden="true"></span>
<span><?= $escape($t('status_embed_label_' . $badge)) ?></span>
</a>
</body>
</html>
<?php
        exit;
    }
}
