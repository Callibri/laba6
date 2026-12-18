<?php
declare(strict_types=1);

/**
 * Підключення до БД (з практикуму №4) + лічильник SQL-запитів (практикум №7, крок 3).
 * Налаштування беруться зі змінних оточення, за замовчуванням — типовий XAMPP.
 */

class CountingStatement extends PDOStatement
{
    protected function __construct() {}

    public function execute(?array $params = null): bool
    {
        CountingPDO::$queries++;
        return parent::execute($params);
    }
}

class CountingPDO extends PDO
{
    public static int $queries = 0;

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        self::$queries++;
        return $fetchMode === null
            ? parent::query($query)
            : parent::query($query, $fetchMode, ...$fetchModeArgs);
    }

    public function exec(string $statement): int|false
    {
        self::$queries++;
        return parent::exec($statement);
    }
}

function db(): CountingPDO
{
    static $pdo = null;
    if ($pdo === null) {
        $host = getenv('DB_HOST') ?: '127.0.0.1';
        $name = getenv('DB_NAME') ?: 'kinoteka';
        $user = getenv('DB_USER') ?: 'root';
        $pass = getenv('DB_PASS') ?: '';
        $pdo = new CountingPDO("mysql:host=$host;dbname=$name;charset=utf8mb4", $user, $pass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_STATEMENT_CLASS    => [CountingStatement::class],
        ]);
    }
    return $pdo;
}
