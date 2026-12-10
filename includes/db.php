<?php
function db_dsn(bool $withDb = true): string
{
    $base = DB_SOCKET !== ''
        ? 'mysql:unix_socket=' . DB_SOCKET
        : 'mysql:host=' . DB_HOST . ';port=' . DB_PORT;
    return $base . ($withDb ? ';dbname=' . DB_NAME : '') . ';charset=utf8mb4';
}

function db_options(): array
{
    return [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = new PDO(db_dsn(), DB_USER, DB_PASS, db_options());
        } catch (PDOException $e) {
            http_response_code(500);
            echo '<!doctype html><meta charset="utf-8"><title>Database belum siap</title>'
                . '<body style="font-family:sans-serif;max-width:560px;margin:80px auto;line-height:1.6">'
                . '<h2>Database belum siap</h2>'
                . '<p>Aplikasi tidak dapat terhubung ke database <b>' . htmlspecialchars(DB_NAME) . '</b>.</p>'
                . '<p>Pastikan MySQL di Laragon sudah berjalan, lalu buka <a href="install.php">install.php</a> untuk membuat tabel dan data awal.</p>'
                . '<p style="color:#64748b;font-size:14px">Detail: ' . htmlspecialchars($e->getMessage()) . '</p></body>';
            exit;
        }
    }
    return $pdo;
}
