<?php
declare(strict_types=1);
namespace Smf\WebUi\Core;

/** Read-only projection of Proxmox snapshot/backup lists: age, storage, size and staleness hints. */
final class ProxmoxProtection
{
    public const SNAPSHOT_STALE_DAYS = 30;
    public const BACKUP_STALE_DAYS = 7;

    /** @return array{unit:string,count:int} unit is minutes|hours|days; translation key pve_age_<unit>. */
    public static function age(int $seconds): array
    {
        $seconds = max(0, $seconds);
        if ($seconds < 3600) {
            return ['unit' => 'minutes', 'count' => intdiv($seconds, 60)];
        }
        if ($seconds < 86400) {
            return ['unit' => 'hours', 'count' => intdiv($seconds, 3600)];
        }
        return ['unit' => 'days', 'count' => intdiv($seconds, 86400)];
    }

    /**
     * @param array<int,mixed> $raw rows of GET .../snapshot (including the virtual "current" entry)
     * @return list<array{name:string,description:string,time:?int,age:?array,stale:bool,parent:string,vmstate:bool,latest:bool}>
     */
    public static function snapshots(array $raw, int $now): array
    {
        $rows = [];
        foreach ($raw as $item) {
            if (!is_array($item) || !is_string($item['name'] ?? null) || $item['name'] === 'current') {
                continue;
            }
            $time = isset($item['snaptime']) && is_numeric($item['snaptime']) && (int) $item['snaptime'] > 0 ? (int) $item['snaptime'] : null;
            $rows[] = [
                'name' => $item['name'],
                'description' => is_string($item['description'] ?? null) ? $item['description'] : '',
                'time' => $time,
                'age' => $time === null ? null : self::age($now - $time),
                'stale' => $time !== null && $now - $time >= self::SNAPSHOT_STALE_DAYS * 86400,
                'parent' => is_string($item['parent'] ?? null) ? $item['parent'] : '',
                'vmstate' => !empty($item['vmstate']),
                'latest' => false,
            ];
        }
        usort($rows, static fn (array $a, array $b): int => ($b['time'] ?? 0) <=> ($a['time'] ?? 0));
        if ($rows !== [] && $rows[0]['time'] !== null) {
            $rows[0]['latest'] = true;
        }
        return $rows;
    }

    /**
     * @param array<int,mixed> $raw rows enriched with 'storage' (listBackups per backup-capable storage)
     * @return list<array{volid:string,storage:string,time:?int,age:?array,stale:bool,size:?int,format:string,protected:bool,notes:string,latest:bool}>
     */
    public static function backups(array $raw, int $now): array
    {
        $rows = [];
        foreach ($raw as $item) {
            if (!is_array($item) || !is_string($item['volid'] ?? null)) {
                continue;
            }
            $time = isset($item['ctime']) && is_numeric($item['ctime']) && (int) $item['ctime'] > 0 ? (int) $item['ctime'] : null;
            $rows[] = [
                'volid' => $item['volid'],
                'storage' => is_string($item['storage'] ?? null) ? $item['storage'] : (string) strstr($item['volid'], ':', true),
                'time' => $time,
                'age' => $time === null ? null : self::age($now - $time),
                'stale' => false,
                'size' => isset($item['size']) && is_numeric($item['size']) ? (int) $item['size'] : null,
                'format' => is_string($item['format'] ?? null) ? $item['format'] : '',
                'protected' => !empty($item['protected']),
                'notes' => is_string($item['notes'] ?? null) ? mb_substr($item['notes'], 0, 200) : '',
                'latest' => false,
            ];
        }
        usort($rows, static fn (array $a, array $b): int => ($b['time'] ?? 0) <=> ($a['time'] ?? 0));
        if ($rows !== [] && $rows[0]['time'] !== null) {
            $rows[0]['latest'] = true;
            $rows[0]['stale'] = $now - $rows[0]['time'] >= self::BACKUP_STALE_DAYS * 86400;
        }
        return $rows;
    }

    /**
     * Summary: counts, newest entry, storages and a hint key (ok|none|stale).
     * @param list<array> $rows output of snapshots() or backups()
     * @return array{count:int,newest:?array,oldest:?array,storages:list<string>,total_size:?int,hint:string}
     */
    public static function summary(array $rows, string $kind): array
    {
        $dated = array_values(array_filter($rows, static fn (array $row): bool => $row['time'] !== null));
        $sizes = array_filter(array_column($rows, 'size'), static fn ($size): bool => $size !== null);
        $storages = array_values(array_unique(array_filter(array_column($rows, 'storage'), static fn ($s): bool => is_string($s) && $s !== '')));
        sort($storages);
        $newest = $dated[0] ?? null;
        $oldest = $dated ? $dated[count($dated) - 1] : null;
        $hint = $rows === [] ? 'none' : ($newest !== null && $newest['stale'] ? 'stale' : 'ok');
        if ($kind === 'snapshots' && $rows !== []) {
            $hint = array_filter($rows, static fn (array $row): bool => $row['stale']) ? 'stale' : 'ok';
        }
        return [
            'count' => count($rows),
            'newest' => $newest ? ['age' => $newest['age'], 'time' => $newest['time']] : null,
            'oldest' => $oldest ? ['age' => $oldest['age'], 'time' => $oldest['time']] : null,
            'storages' => $storages,
            'total_size' => $sizes ? array_sum($sizes) : null,
            'hint' => $hint,
        ];
    }

    /** Localized age text, e.g. "3 days". */
    public static function ageText(?array $age): string
    {
        if ($age === null) {
            return '—';
        }
        return View::t('pve_age_' . $age['unit'], ['count' => (string) $age['count']], 'proxmox');
    }
}
