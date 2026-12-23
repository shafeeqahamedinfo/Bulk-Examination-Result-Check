<?php
/**
 * Database Connection (PDO MySQL)
 */

declare(strict_types=1);

define('DB_HOST', getenv('AU_DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('AU_DB_PORT') ?: '3306');
define('DB_NAME', getenv('AU_DB_NAME') ?: 'au_resulthub_db');
define('DB_USER', getenv('AU_DB_USER') ?: 'root');
define('DB_PASS', getenv('AU_DB_PASS') ?: '');
define('DB_CHARSET', 'utf8mb4');

function getDB(bool $reconnect = false): PDO
{
    static $pdo = null;
    if ($reconnect) {
        $pdo = null;
    }
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_CHARSET
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        try {
            $pdo->exec("SET time_zone = '+05:30'");
        } catch (Throwable $tzErr) {
            // Ignore if shared hosting MySQL restricts session time_zone
        }
    } catch (PDOException $e) {
        error_log('AU ResultHub DB Connection Error: ' . $e->getMessage());
        throw new RuntimeException('Database connection failed. Verify MySQL is running and au_resulthub_db is imported.');
    }

    return $pdo;
}
