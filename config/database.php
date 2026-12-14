<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'kasir_db');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');

/**
 * Mengembalikan instance PDO yang terhubung ke database kasir.
 * Jika database belum ada, otomatis mengimpor schema dari database.sql.
 */
function get_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    } catch (PDOException $e) {
        // Jika database belum dibuat (kode 1049), jalankan database.sql otomatis
        if ((int) ($e->errorInfo[1] ?? 0) === 1049) {
            $rootDsn = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', DB_HOST, DB_PORT);
            $bootstrapPdo = new PDO($rootDsn, DB_USER, DB_PASS, $options);
            $sqlPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database.sql';
            if (is_file($sqlPath)) {
                $sql = file_get_contents($sqlPath);
                if ($sql !== false) {
                    $bootstrapPdo->exec($sql);
                }
            }
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } else {
            throw $e;
        }
    }

    $pdo->exec("SET time_zone = '+07:00'");
    return $pdo;
}
