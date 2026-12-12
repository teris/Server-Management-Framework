<?php
declare(strict_types=1);

use Smf\WebUi\Core\{Auth, ConfigManager, Csrf, ModuleLoader, Session, View};

$project = dirname(__DIR__, 2);
require $project . '/sdk/php/autoload.php';
spl_autoload_register(static function (string $class): void {
    $prefix = 'Smf\\WebUi\\Core\\';
    if (str_starts_with($class, $prefix)) {
        $file = dirname(__DIR__) . '/src/Core/' . substr($class, strlen($prefix)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

ini_set('display_errors', '0');
header('Content-Type: text/html; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
header('Cache-Control: no-store');

Session::start();
$auth = Auth::fromFile(
    getenv('SMF_WEBUI_USERS_FILE') ?: $project . '/config/webui-users.json',
    getenv('SMF_WEBUI_STATE_DIR') ?: $project . '/var/webui',
);
$config = new ConfigManager(
    getenv('SMF_PROVIDERS_CONFIG') ?: $project . '/config/providers.json',
    $project . '/config/providers.example.json',
);
$routeId = $_GET['route'] ?? '';
$submitted = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$problem = $notice = null;
if (isset($_SESSION['notice'])) {
    $notice = $_SESSION['notice'];
    unset($_SESSION['notice']);
}
if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, POST');
    $problem = 'Diese Methode ist nicht verfügbar.';
} elseif ($submitted && !Csrf::valid($_POST['csrf'] ?? null)) {
    http_response_code(403);
    $problem = 'Die Sitzung ist abgelaufen. Lade die Seite neu.';
}
if ($problem === null && $submitted && $routeId === 'login' && $auth->role() === null) {
    if ($auth->login($_POST['username'] ?? null, $_POST['password'] ?? null, $_SERVER['REMOTE_ADDR'] ?? '')) {
        header('Location: /', true, 303);
        exit;
    }
    http_response_code(401);
    $problem = 'Anmeldung fehlgeschlagen.';
}
if ($problem === null && $submitted && $routeId === 'logout' && $auth->role() !== null) {
    $auth->logout();
    header('Location: /', true, 303);
    exit;
}
$modules = $providers = $configErrors = [];
if ($auth->role() !== null) {
    [$registry, $configErrors] = $config->registry();
    $modules = (new ModuleLoader(dirname(__DIR__) . '/src/Modules'))->routes($registry, $auth);
    $providers = array_filter($modules, static fn (array $module): bool => isset($module['provider']));
    $catalog = json_decode(file_get_contents($project . '/sdk/spec/operations.json'), true, flags: JSON_THROW_ON_ERROR);
}
$escape = View::escape(...);

ob_start();
try {
    if ($auth->role() === null) {
        ?>
        <h1>Anmelden</h1>
        <section class="panel">
            <form method="post" action="?route=login">
                <?= Csrf::field() ?>
                <label>Benutzername<input name="username" autocomplete="username" required autofocus></label>
                <label>Passwort<input type="password" name="password" autocomplete="current-password" required></label>
                <button>Anmelden</button>
            </form>
        </section>
        <?php
    } elseif ($problem !== null) {
        echo '<h1>Anfrage fehlgeschlagen</h1>';
    } elseif (is_string($routeId) && isset($modules[$routeId])) {
        $module = $modules[$routeId];
        $module['controller']($module, $auth, $catalog, $submitted, $providers);
    } elseif ($routeId === 'setup' && $auth->allows('configure')) {
        $setup = require dirname(__DIR__) . '/setup/controller.php';
        $example = json_decode(file_get_contents($project . '/config/providers.example.json'), true, flags: JSON_THROW_ON_ERROR);
        $setup($config, $catalog, $example['providers'], $submitted);
    } elseif ($routeId === 'config' && $auth->allows('configure')) {
        $source = $config->contents();
        $revision = hash('sha256', $source);
        if ($submitted) {
            $source = View::text('configuration');
            try {
                $config->save($source, View::text('revision'));
                $_SESSION['notice'] = 'Konfiguration gespeichert.';
                header('Location: ?route=config', true, 303);
                ob_end_clean();
                exit;
            } catch (RuntimeException | InvalidArgumentException | JsonException $exception) {
                $problem = $exception->getMessage();
            }
        }
        ?>
        <h1>Provider-Konfiguration</h1>
        <section class="panel">
            <form method="post">
                <?= Csrf::field() ?>
                <input type="hidden" name="revision" value="<?= $escape($revision) ?>">
                <label>providers.json<textarea name="configuration" rows="22" spellcheck="false" required><?= $escape($source) ?></textarea></label>
                <button>Konfiguration speichern</button>
            </form>
        </section>
        <?php
    } elseif ($routeId === '' && !$submitted) {
        ?>
        <h1>Provider</h1>
        <?php if ($providers): ?>
            <div class="provider-grid">
                <?php foreach ($providers as $id => $module): ?>
                    <a class="provider-card" href="?route=<?= $escape($id) ?>"><?= $escape($module['label']) ?><span aria-hidden="true">→</span></a>
                <?php endforeach ?>
            </div>
        <?php else: ?>
            <p>Es sind keine Provider verfügbar.</p>
            <?php if ($auth->allows('configure')): ?><a class="button" href="?route=setup">Provider einrichten</a><?php endif ?>
        <?php endif ?>
        <?php
    } else {
        http_response_code(404);
        echo '<h1>Seite nicht gefunden</h1>';
    }
} catch (Throwable) {
    ob_clean();
    http_response_code(500);
    $problem = 'Die Anfrage konnte nicht verarbeitet werden.';
}
$content = ob_get_clean();
?>
<!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Server Management Framework</title>
    <link rel="stylesheet" href="/app.css">
    <script defer src="/app.js"></script>
</head>
<body>
<header class="top">
    <a class="brand" href="?">Server Management Framework</a>
    <?php if ($auth->role() !== null): ?>
        <form method="post" action="?route=logout" class="logout"><?= Csrf::field() ?><button>Abmelden</button></form>
    <?php endif ?>
</header>
<div class="layout <?= $auth->role() === null ? 'anonymous' : '' ?>">
    <?php if ($auth->role() !== null): ?>
        <nav aria-label="Hauptnavigation">
            <a href="?" <?= $routeId === '' ? 'aria-current="page"' : '' ?>>Übersicht</a>
            <?php foreach ($modules as $id => $module): ?>
                <a href="?route=<?= $escape($id) ?>" <?= $routeId === $id ? 'aria-current="page"' : '' ?>><?= $escape($module['label']) ?></a>
            <?php endforeach ?>
            <?php if ($auth->allows('configure')): ?>
                <a href="?route=setup" <?= $routeId === 'setup' ? 'aria-current="page"' : '' ?>>Einrichtung</a>
                <a href="?route=config" <?= $routeId === 'config' ? 'aria-current="page"' : '' ?>>Konfiguration</a>
            <?php endif ?>
        </nav>
    <?php endif ?>
    <main>
        <?php if ($problem !== null): ?><p role="alert" class="error"><?= $escape($problem) ?></p><?php endif ?>
        <?php if ($notice !== null): ?><p role="status" class="success"><?= $escape($notice) ?></p><?php endif ?>
        <?php if ($auth->allows('configure')): ?>
            <?php foreach ($configErrors as $message): ?><p role="alert" class="error"><?= $escape($message) ?></p><?php endforeach ?>
        <?php endif ?>
        <?= $content ?>
    </main>
</div>
</body>
</html>
