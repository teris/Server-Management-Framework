<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;

/** Per-user pinned resources for command palette and dashboard (local state only). */
final class Favorites
{
    private const MAX = 24;

    public static function list(DatabaseManager $database, string $owner): array
    {
        $statement = $database->getConnection()->prepare(
            'SELECT id, provider, label, url, created_at FROM webui_favorites WHERE owner = ? ORDER BY created_at DESC, id DESC LIMIT ?'
        );
        $statement->execute([$owner, self::MAX]);
        $rows = [];
        foreach ($statement->fetchAll() as $row) {
            $rows[] = [
                'id' => $row['id'],
                'provider' => $row['provider'],
                'label' => $row['label'],
                'url' => $row['url'],
                'created_at' => (int) $row['created_at'],
            ];
        }
        return $rows;
    }

    public static function pin(DatabaseManager $database, string $owner, string $provider, string $label, string $url): array
    {
        $provider = self::safeProvider($provider);
        $label = self::safeLabel($label);
        $url = self::safeUrl($url);
        foreach (self::list($database, $owner) as $row) {
            if ($row['url'] === $url) {
                return $row;
            }
        }
        $count = $database->getConnection()->prepare('SELECT COUNT(*) FROM webui_favorites WHERE owner = ?');
        $count->execute([$owner]);
        if ((int) $count->fetchColumn() >= self::MAX) {
            throw new RuntimeException('favorites_limit');
        }
        $id = bin2hex(random_bytes(16));
        $database->getConnection()->prepare(
            'INSERT INTO webui_favorites (id, owner, provider, label, url, created_at) VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([$id, substr($owner, 0, 128), $provider, $label, $url, time()]);
        return ['id' => $id, 'provider' => $provider, 'label' => $label, 'url' => $url, 'created_at' => time()];
    }

    public static function unpin(DatabaseManager $database, string $owner, string $id): void
    {
        if (!is_string($id) || !preg_match('/^[a-f0-9]{32}$/D', $id)) {
            throw new RuntimeException('ui_state_invalid');
        }
        $database->getConnection()->prepare('DELETE FROM webui_favorites WHERE id = ? AND owner = ?')->execute([$id, $owner]);
    }

    public static function navigationItems(DatabaseManager $database, string $owner): array
    {
        $items = [];
        foreach (self::list($database, $owner) as $row) {
            $items[] = [
                'title' => $row['label'],
                'group' => t('favorites'),
                'url' => $row['url'],
                'provider' => $row['provider'],
                'favorite' => true,
                'favorite_id' => $row['id'],
            ];
        }
        return $items;
    }

    private static function safeProvider(string $provider): string
    {
        if (!preg_match('/^[a-z][a-z0-9_]{0,31}$/D', $provider) && $provider !== 'webui') {
            throw new RuntimeException('ui_state_invalid');
        }
        return $provider;
    }

    private static function safeLabel(string $label): string
    {
        $label = trim($label);
        if ($label === '' || strlen($label) > 255 || preg_match('/[\x00-\x1f\x7f]/', $label)) {
            throw new RuntimeException('ui_state_invalid');
        }
        return $label;
    }

    private static function safeUrl(string $url): string
    {
        if ($url === '' || strlen($url) > 512 || !str_starts_with($url, '?') || str_contains($url, "\n")) {
            throw new RuntimeException('ui_state_invalid');
        }
        if (!preg_match('/^\\?[A-Za-z0-9_=&%+.:\\/-]{1,510}$/D', $url)) {
            throw new RuntimeException('ui_state_invalid');
        }
        return $url;
    }
}
