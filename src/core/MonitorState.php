<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

final class MonitorState
{
    private readonly string $path;

    public function __construct(string $area = 'monitor')
    {
        $this->path = HttpSecurity::privateDirectory($area);
    }

    private function file(string $name): string
    {
        if (!preg_match('/^[a-z0-9][a-z0-9_-]{0,80}$/D', $name)) {
            throw new InvalidArgumentException('Ungültiger Speichername.');
        }
        return $this->path . '/' . $name . '.json';
    }

    public function get(string $name, int $limit = 524288): array
    {
        $file = $this->file($name);
        if (is_link($file)) {
            throw new RuntimeException('Ungültiger Speicherpfad.');
        }
        if (!is_file($file)) {
            return [];
        }
        $contents = file_get_contents($file, false, null, 0, $limit + 1);
        if ($contents === false || strlen($contents) > $limit) {
            throw new RuntimeException('Die gespeicherten Daten sind nicht lesbar.');
        }
        $value = json_decode($contents, true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($value)) {
            throw new RuntimeException('Die gespeicherten Daten sind ungültig.');
        }
        return $value;
    }

    public function put(string $name, array $value): void
    {
        $target = $this->file($name);
        $temporary = tempnam($this->path, '.state-');
        if ($temporary === false) {
            throw new RuntimeException('Die Änderung konnte nicht gespeichert werden.');
        }
        try {
            $data = json_encode($value, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
            if (file_put_contents($temporary, $data) !== strlen($data) || !chmod($temporary, 0600) ||
                !rename($temporary, $target)) {
                throw new RuntimeException('Die Änderung konnte nicht gespeichert werden.');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }

    public function change(string $name, callable $operation): mixed
    {
        $lockPath = $this->file($name) . '.lock';
        if (is_link($lockPath)) {
            throw new RuntimeException('Ungültiger Sperrpfad.');
        }
        $lock = fopen($lockPath, 'c');
        if ($lock === false) {
            throw new RuntimeException('Die Datei kann nicht gesperrt werden.');
        }
        try {
            if (!flock($lock, LOCK_EX)) {
                throw new RuntimeException('Die Datei kann nicht gesperrt werden.');
            }
            $data = $this->get($name);
            $result = $operation($data);
            $this->put($name, $data);
            return $result;
        } finally {
            fclose($lock);
        }
    }

    public function forget(string $name): void
    {
        $file = $this->file($name);
        if (is_file($file) && !is_link($file)) {
            unlink($file);
        }
    }
}
