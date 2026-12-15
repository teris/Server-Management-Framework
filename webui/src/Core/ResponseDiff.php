<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/** Line-oriented diff of already-redacted truncated response snapshots. */
final class ResponseDiff
{
    /**
     * @return list<array{type:string,text:string}>
     */
    public static function compare(string $before, string $after): array
    {
        return ConfigManager::redactedDiff($before, $after);
    }

    /** Build a redacted truncated snapshot string suitable for persistence. */
    public static function snapshotFromResult(array $result): string
    {
        $redacted = RequestHistory::redact($result);
        $prepared = ResponsePreview::prepare(is_array($redacted) ? $redacted : ['value' => $redacted]);
        return $prepared['preview'];
    }
}
