<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;

final class RawCollections
{
    public const LIMIT = 50;

    public static function rows(DatabaseManager $database, string $owner): array
    {
        $statement = $database->getConnection()->prepare(
            'SELECT id, name, provider, method, path, created_at FROM webui_raw_collections WHERE owner = ? ORDER BY created_at DESC, id DESC LIMIT 50'
        );
        $statement->execute([$owner]);
        return $statement->fetchAll();
    }

    public static function save(DatabaseManager $database, string $owner, string $name, string $provider, string $method, string $path): string
    {
        $name = trim($name);
        if ($name === '' || strlen($name) > 160) {
            throw new RuntimeException('raw_collection_invalid');
        }
        if (!preg_match('/^[a-z][a-z0-9_]{0,31}$/D', $provider)) {
            throw new RuntimeException('raw_collection_invalid');
        }
        if (!in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'RPC'], true)) {
            throw new RuntimeException('raw_collection_invalid');
        }
        $path = explode('?', trim($path), 2)[0];
        if ($path === '' || strlen($path) > 255) {
            throw new RuntimeException('raw_collection_invalid');
        }
        $count = $database->getConnection()->prepare('SELECT COUNT(*) FROM webui_raw_collections WHERE owner = ?');
        $count->execute([$owner]);
        if ((int) $count->fetchColumn() >= self::LIMIT) {
            throw new RuntimeException('raw_collection_limit');
        }
        $id = bin2hex(random_bytes(16));
        $database->getConnection()->prepare(
            'INSERT INTO webui_raw_collections (id, owner, name, provider, method, path, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([$id, $owner, $name, $provider, $method, $path, time()]);
        return $id;
    }

    public static function delete(DatabaseManager $database, string $owner, string $id): void
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $id)) {
            throw new RuntimeException('raw_collection_invalid');
        }
        $database->getConnection()->prepare('DELETE FROM webui_raw_collections WHERE id = ? AND owner = ?')->execute([$id, $owner]);
    }
}
