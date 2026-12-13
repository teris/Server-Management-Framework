<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use PDO;
use PDOStatement;
use InvalidArgumentException;

/** Only SQL engines with an actual PDO implementation are supported. */
class PortablePDO extends PDO {
    public function __construct(string $dsn, ?string $username = null, ?string $password = null, ?array $options = null) {
        $options ??= []; $options[PDO::ATTR_STATEMENT_CLASS] = [PortableStatement::class, []];
        parent::__construct($dsn, $username, $password, $options);
    }
    private function portable(string $sql): string {
        $driver = $this->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'pgsql') {
            $segments = preg_split('/("(?:[^"]|"")*"|\'(?:[^\']|\'\')*\'|`[^`]*`)/', $sql, -1, PREG_SPLIT_DELIM_CAPTURE);
            foreach ($segments as $index => &$segment) if ($index % 2 === 0) $segment = preg_replace('/\bsystem_user\b/i', '"system_user"', $segment);
            unset($segment); $sql = implode('', $segments);
        }
        // Legacy SQL identifiers; values must continue to use bound parameters.
        if ($driver !== 'mysql') $sql = preg_replace('/`([a-zA-Z_][a-zA-Z0-9_]*)`/', '"$1"', $sql);
        $quote = $driver === 'mysql' ? '`groups`' : '"groups"';
        return preg_replace('/\b(FROM|JOIN|INTO|UPDATE|TABLE)\s+groups\b/i', '$1 ' . $quote, $sql);
    }
    public function prepare(string $query, array $options = []): PDOStatement|false { return parent::prepare($this->portable($query), $options); }
    public function exec(string $statement): int|false { return parent::exec($this->portable($statement)); }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false {
        return $fetchMode === null ? parent::query($this->portable($query)) : parent::query($this->portable($query), $fetchMode, ...$fetchModeArgs);
    }
    public function lastInsertId(?string $name = null): string|false {
        if ($name === null && $this->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql') return (string) parent::query('SELECT LASTVAL()')->fetchColumn();
        return parent::lastInsertId($name);
    }
}

