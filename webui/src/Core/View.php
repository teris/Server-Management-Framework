<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use Smf\Sdk\Contracts\ResponseInterface;

final class View
{
    public static function escape(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function result(?ResponseInterface $response): void
    {
        if ($response === null) {
            return;
        }
        $result = $response->jsonSerialize();
        $encode = static fn ($value) => json_encode($value,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        ?>
        <section class="panel result">
            <h2>Antwort</h2>
            <p class="<?= $result['success'] ? 'success' : 'error' ?>">
                <?= $result['success'] ? 'Erfolgreich' : 'Fehlgeschlagen' ?>
                <?= $result['status_code'] ? ' · ' . self::escape($result['status_code']) : '' ?>
                <?= $result['error'] ? ' · ' . self::escape($result['error']) : '' ?>
            </p>
            <pre><?= self::escape($encode($result['data'])) ?></pre>
            <details><summary>Rohdaten</summary><pre><?= self::escape($result['raw']) ?></pre></details>
        </section>
        <?php
    }

    public static function object(string $field): array
    {
        $text = $_POST[$field] ?? '';
        if (!is_string($text)) {
            throw new \InvalidArgumentException("Ungültiges Feld $field");
        }
        if (trim($text) === '') {
            return [];
        }
        $value = json_decode($text, false, flags: JSON_THROW_ON_ERROR);
        if (!is_object($value)) {
            throw new \InvalidArgumentException("$field erwartet ein JSON-Objekt.");
        }
        return (array) $value;
    }

    public static function text(string $field): string
    {
        $value = $_POST[$field] ?? '';
        if (!is_string($value)) {
            throw new \InvalidArgumentException("Ungültiges Feld $field");
        }
        return $value;
    }
}
