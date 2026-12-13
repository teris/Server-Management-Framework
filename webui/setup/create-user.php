<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/src/Core/PasswordPolicy.php';
use Smf\WebUi\Core\PasswordPolicy;
umask(0077);
[$script, $username, $role] = array_pad($argv, 3, null);
if ($argc !== 3 || !preg_match('/^[a-zA-Z0-9._-]{1,128}$/D', $username ?? '')
    || !in_array($role, ['admin', 'operator', 'viewer', 'analytics'], true)) {
    fwrite(STDERR, "Usage: php $script USER admin|operator|viewer|analytics < password\n");
    exit(1);
}
$password = rtrim(stream_get_contents(STDIN, 4097), "\r\n");
try {
    $hash = PasswordPolicy::hash($password);
} catch (RuntimeException $error) {
    fwrite(STDERR, $error->getMessage() === 'password_policy_configuration'
        ? "SMF_WEBUI_PASSWORD_MIN_LENGTH must be an integer from 12 to 72 bytes.\n"
        : 'Password must contain ' . PasswordPolicy::minimumLength() . "–72 bytes without null characters.\n");
    exit(1);
}
$path = getenv('SMF_WEBUI_USERS_FILE') ?: dirname(__DIR__, 2) . '/config/webui-users.json';
$preserveOwnership = static function (string $target) use ($path): void {
    if (PHP_OS_FAMILY === 'Windows' || !is_file($path)) return;
    $owner = fileowner($path);
    $group = filegroup($path);
    if ($owner === false || $group === false
        || (fileowner($target) !== $owner && !chown($target, $owner))
        || (filegroup($target) !== $group && !chgrp($target, $group))) {
        throw new RuntimeException('Cannot preserve user file ownership.');
    }
};
$lock = fopen($path . '.lock', 'c');
if ($lock === false || !flock($lock, LOCK_EX)) {
    throw new RuntimeException('Cannot lock the user file.');
}
try {
    $preserveOwnership($path . '.lock');
    if (!chmod($path . '.lock', 0600)) throw new RuntimeException('Cannot secure the user file lock.');
    $users = is_file($path) ? json_decode(file_get_contents($path), false, flags: JSON_THROW_ON_ERROR) : new stdClass();
    if (!is_object($users)) {
        throw new RuntimeException('User file must contain an object.');
    }
    $previous = isset($users->{$username}) ? (array) $users->{$username} : [];
    $users->{$username} = array_replace($previous, ['role' => $role, 'enabled' => true,
        'password_hash' => $hash, 'session_version' => bin2hex(random_bytes(16))]);
    $admins = array_filter((array) $users, static function ($user): bool {
        $record = (array) $user;
        return ($record['role'] ?? '') === 'admin' && ($record['enabled'] ?? true) === true;
    });
    if (!$admins) throw new RuntimeException('At least one enabled administrator is required.');
    $temporary = tempnam(dirname($path), '.users-');
    if ($temporary === false) {
        throw new RuntimeException('Cannot create a temporary user file.');
    }
    try {
        // A root-run recovery must keep an existing service-owned file readable.
        $preserveOwnership($temporary);
        $json = json_encode($users, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
        if (!chmod($temporary, 0600) || file_put_contents($temporary, $json) !== strlen($json) || !rename($temporary, $path)) {
            throw new RuntimeException('Cannot save the user file.');
        }
    } finally {
        if (is_file($temporary)) {
            unlink($temporary);
        }
    }
} catch (RuntimeException $error) {
    $failure = $error;
} finally {
    fclose($lock);
}
if (isset($failure)) {
    fwrite(STDERR, $failure->getMessage() . "\n");
    exit(1);
}
fwrite(STDOUT, "User saved.\n");
