<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use PDO;
use PDOStatement;
use InvalidArgumentException;

/** Bind integer/boolean values consistently, including native PostgreSQL/MySQL statements. */
class PortableStatement extends PDOStatement {
    protected function __construct() {}
    public function execute(?array $params = null): bool {
        if ($params !== null) foreach ($params as $key => $value) {
            if (is_bool($value)) $value = (int) $value;
            if (is_array($value)) $value = json_encode($value, JSON_THROW_ON_ERROR);
            if (is_object($value)) throw new InvalidArgumentException('Unsupported SQL parameter value');
            $this->bindValue(is_int($key) ? $key + 1 : $key, $value, is_int($value) ? PDO::PARAM_INT : ($value === null ? PDO::PARAM_NULL : PDO::PARAM_STR));
        }
        return parent::execute();
    }
}

