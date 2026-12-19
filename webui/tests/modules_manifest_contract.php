<?php
declare(strict_types=1);

$modules = dirname(__DIR__) . '/src/Modules';
$checked = 0;
foreach (glob($modules . '/*/module.json') ?: [] as $file) {
    $directory = dirname($file);
    $name = basename($directory);
    if (str_starts_with($name, '_')) {
        continue;
    }
    $manifest = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    if (!is_array($manifest) || !is_string($manifest['id'] ?? null) || !is_string($manifest['permission'] ?? null)) {
        fwrite(STDERR, "Invalid module.json: {$name}\n");
        exit(1);
    }
    foreach (['routes.php', 'lang/de.xml', 'lang/en.xml'] as $relative) {
        if (!is_file($directory . '/' . $relative)) {
            fwrite(STDERR, "Module {$name} missing {$relative}\n");
            exit(1);
        }
    }
    $de = simplexml_load_file($directory . '/lang/de.xml');
    $en = simplexml_load_file($directory . '/lang/en.xml');
    if ($de === false || $en === false || !isset($de->module_title, $en->module_title)) {
        fwrite(STDERR, "Module {$name} lang files need module_title\n");
        exit(1);
    }
    $checked++;
}
if ($checked < 1) {
    fwrite(STDERR, "No modules checked\n");
    exit(1);
}
$template = $modules . '/_template';
foreach (['module.json', 'routes.php', 'controller.php', 'view.php', 'lang/de.xml', 'lang/en.xml', 'README.md'] as $relative) {
    if (!is_file($template . '/' . $relative)) {
        fwrite(STDERR, "Scaffold template missing {$relative}\n");
        exit(1);
    }
}
$probeRoot = sys_get_temp_dir() . '/smf-module-scaffold-' . bin2hex(random_bytes(4));
$probeModules = $probeRoot . '/Modules';
if (!mkdir($probeModules, 0755, true) && !is_dir($probeModules)) {
    fwrite(STDERR, "Cannot create probe modules dir\n");
    exit(1);
}
$delete = static function (string $path) use (&$delete): void {
    if (is_dir($path)) {
        foreach (scandir($path) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $delete($path . '/' . $name);
        }
        rmdir($path);
        return;
    }
    unlink($path);
};
register_shutdown_function(static function () use ($probeRoot, $delete): void {
    if (is_dir($probeRoot)) {
        $delete($probeRoot);
    }
});
$probeId = 'zprobe' . substr(bin2hex(random_bytes(2)), 0, 4);
$cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/bin/create-module.php')
    . ' ' . escapeshellarg($probeId) . ' proxmox ' . escapeshellarg('Probe');
$previousEnv = getenv('SMF_MODULES_DIR');
putenv('SMF_MODULES_DIR=' . $probeModules);
passthru($cmd, $status);
if ($previousEnv === false) {
    putenv('SMF_MODULES_DIR');
} else {
    putenv('SMF_MODULES_DIR=' . $previousEnv);
}
if ($status !== 0 || !is_file($probeModules . '/' . $probeId . '/module.json')) {
    fwrite(STDERR, "create-module scaffold failed\n");
    exit(1);
}
$manifest = json_decode((string) file_get_contents($probeModules . '/' . $probeId . '/module.json'), true, flags: JSON_THROW_ON_ERROR);
if (($manifest['provider'] ?? '') !== 'proxmox' || ($manifest['id'] ?? '') !== $probeId) {
    fwrite(STDERR, "create-module manifest incorrect\n");
    exit(1);
}
$delete($probeRoot);
$helpCmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/bin/create-module.php') . ' --help';
ob_start();
passthru($helpCmd, $helpStatus);
$helpOut = (string) ob_get_clean();
if ($helpStatus !== 0 || !str_contains($helpOut, '--check-parity')) {
    fwrite(STDERR, "create-module --help missing --check-parity\n");
    exit(1);
}
echo "Module manifest contracts passed: {$checked} modules + _template scaffold.\n";
