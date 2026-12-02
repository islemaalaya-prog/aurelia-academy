<?php
/**
 * Connexion à PostgreSQL.
 *
 * Sur Render, il suffit de définir DATABASE_URL (copiée depuis la base Render).
 * En local, on peut utiliser DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASSWORD.
 * Aucun identifiant n'est écrit dans ce fichier.
 */
declare(strict_types=1);

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $url = getenv('DATABASE_URL');
    if ($url) {
        $parts = parse_url($url);
        if ($parts === false || empty($parts['host']) || empty($parts['path'])) {
            throw new RuntimeException('DATABASE_URL mal formée.');
        }
        $host = $parts['host'];
        $port = (string) ($parts['port'] ?? 5432);
        $name = ltrim(urldecode($parts['path']), '/');
        $user = urldecode($parts['user'] ?? '');
        $pass = urldecode($parts['pass'] ?? '');
    } else {
        $host = getenv('DB_HOST') ?: 'localhost';
        $port = getenv('DB_PORT') ?: '5432';
        $name = getenv('DB_NAME') ?: 'aurelia';
        $user = getenv('DB_USER') ?: 'aurelia';
        $pass = getenv('DB_PASSWORD') ?: '';
    }

    $sslmode = getenv('DB_SSLMODE') ?: 'prefer';
    $dsn = sprintf('pgsql:host=%s;port=%s;dbname=%s;sslmode=%s', $host, $port, $name, $sslmode);

    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}
