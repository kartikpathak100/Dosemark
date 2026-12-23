<?php
declare(strict_types=1);

function db(): PDO
{
    static $db;
    if (!$db) {
        $host = getenv('DB_HOST') ?: '127.0.0.1';
        $port = (int)(getenv('DB_PORT') ?: 3306);
        $name = getenv('DB_NAME') ?: 'dosemark';
        $db = new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4",
            getenv('DB_USER') ?: 'dosemark', (string)getenv('DB_PASSWORD'), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
                PDO::ATTR_TIMEOUT => 5,
            ]);
        $db->exec("SET time_zone = '+00:00'");
    }
    return $db;
}

function run(string $sql, array $args = []): PDOStatement
{
    $statement = db()->prepare($sql);
    $statement->execute($args);
    return $statement;
}

function one(string $sql, array $args = []): ?array
{
    return run($sql, $args)->fetch() ?: null;
}

function rows(string $sql, array $args = []): array
{
    return run($sql, $args)->fetchAll();
}

function atomic(callable $work): mixed
{
    if (db()->inTransaction()) {
        return $work();
    }
    db()->beginTransaction();
    try {
        $result = $work();
        db()->commit();
        return $result;
    } catch (Throwable $error) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        throw $error;
    }
}
