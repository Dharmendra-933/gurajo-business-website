<?php
declare(strict_types=1);

if (!defined('APP')) { http_response_code(403); exit; }

/** Shared PDO connection. All queries go through prepared statements. */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $c = config('db');
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    if ($c['driver'] === 'mysql') {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['host'], $c['port'], $c['name']);
        $pdo = new PDO($dsn, $c['user'], $c['pass'], $options);
        $pdo->exec("SET sql_mode = 'STRICT_ALL_TABLES'");
        // Empty database: create the base tables + catalogue BEFORE running upgrades on top.
        $hasTables = $pdo->query("SHOW TABLES LIKE 'products'")->fetchColumn();
        if (!$hasTables) {
            require_once APP_ROOT . '/includes/install.php';
            db_install($pdo);
        }
        require_once APP_ROOT . '/includes/migrations.php';
        db_migrate($pdo);
        return $pdo;
    }

    $path = $c['sqlite_path'];
    $dir = dirname($path);
    if (!is_dir($dir)) {
        mkdir($dir, 0750, true);
    }
    $fresh = !is_file($path) || filesize($path) === 0;
    $pdo = new PDO('sqlite:' . $path, null, null, $options);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA busy_timeout = 5000');

    if ($fresh) {
        require_once APP_ROOT . '/includes/install.php';
        db_install($pdo);
        @chmod($path, 0640);
    }
    require_once APP_ROOT . '/includes/migrations.php';
    db_migrate($pdo);
    return $pdo;
}

function db_query(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    $i = 1;
    foreach ($params as $key => $value) {
        $type = is_int($value) ? PDO::PARAM_INT : (is_null($value) ? PDO::PARAM_NULL : PDO::PARAM_STR);
        if (is_int($key)) {
            $stmt->bindValue($i++, $value, $type);
        } else {
            $stmt->bindValue(':' . ltrim($key, ':'), $value, $type);
        }
    }
    $stmt->execute();
    return $stmt;
}

function db_all(string $sql, array $params = []): array
{
    return db_query($sql, $params)->fetchAll();
}

function db_one(string $sql, array $params = []): ?array
{
    $row = db_query($sql, $params)->fetch();
    return $row === false ? null : $row;
}

function db_value(string $sql, array $params = [])
{
    $v = db_query($sql, $params)->fetchColumn();
    return $v === false ? null : $v;
}

function db_exec(string $sql, array $params = []): int
{
    return db_query($sql, $params)->rowCount();
}

function db_insert_id(): int
{
    return (int)db()->lastInsertId();
}
