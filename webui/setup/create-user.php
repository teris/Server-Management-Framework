<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
[$script, $username, $role] = array_pad($argv, 3, null);
if ($argc !== 3 || !preg_match('/^[a-zA-Z0-9._-]{1,128}$/D', $username ?? '')
    || !in_array($role, ['admin', 'operator', 'viewer'], true)) {
    fwrite(STDERR, "Usage: php $script USER admin|operator|viewer < password\n");
    exit(1);
}
$password = rtrim(stream_get_contents(STDIN, 4097), "\r\n");
if (strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
    fwrite(STDERR, "Password must contain 12–72 bytes.\n");
    exit(1);
}
$path = getenv('SMF_WEBUI_USERS_FILE') ?: dirname(__DIR__, 2) . '/config/webui-users.json';
$lock = fopen($path . '.lock', 'c');
if ($lock === false || !flock($lock, LOCK_EX)) {
    throw new RuntimeException('Cannot lock the user file.');
}
try {
    $users = is_file($path) ? json_decode(file_get_contents($path), false, flags: JSON_THROW_ON_ERROR) : new stdClass();
    if (!is_object($users)) {
        throw new RuntimeException('User file must contain an object.');
    }
    $users->{$username} = ['role' => $role, 'password_hash' => password_hash($password, PASSWORD_DEFAULT)];
    $temporary = tempnam(dirname($path), '.users-');
    if ($temporary === false) {
        throw new RuntimeException('Cannot create a temporary user file.');
    }
    try {
        $json = json_encode($users, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
        if (!chmod($temporary, 0600) || file_put_contents($temporary, $json) !== strlen($json) || !rename($temporary, $path)) {
            throw new RuntimeException('Cannot save the user file.');
        }
    } finally {
        if (is_file($temporary)) {
            unlink($temporary);
        }
    }
} finally {
    fclose($lock);
}
fwrite(STDOUT, "User saved.\n");
