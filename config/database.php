<?php
/**
 * Database Configuration & PDO Connection
 *
 * Secret Loading Priority (secrets kept outside public source code):
 * 1. Environment variables (DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS)
 * 2. External PHP/INI secrets file located outside the web root:
 *      - <parent-of-project>/complaint_portal.env
 *      - <grandparent-of-project>/complaint_portal.env  (e.g. C:\xampp\complaint_portal.env)
 *      - C:\xampp\config\complaint_portal.env
 * 3. Safe XAMPP local development defaults (only when APP_ENV !== 'production')
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

/**
 * Load key=value pairs from an external .env file outside the web root.
 *
 * @return array<string, string>
 */
function load_external_env(): array
{
    static $loaded = null;
    if ($loaded !== null) {
        return $loaded;
    }

    $loaded = [];
    $candidates = [
        dirname(APP_ROOT) . DIRECTORY_SEPARATOR . 'complaint_portal.env',
        dirname(APP_ROOT, 2) . DIRECTORY_SEPARATOR . 'complaint_portal.env',
        'C:' . DIRECTORY_SEPARATOR . 'xampp' . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'complaint_portal.env',
    ];

    foreach ($candidates as $path) {
        if (is_file($path) && is_readable($path)) {
            $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if (is_array($lines)) {
                foreach ($lines as $rawLine) {
                    $line = trim($rawLine);
                    if ($line === '' || str_starts_with($line, '#') || str_starts_with($line, ';')) {
                        continue;
                    }
                    $eqPos = strpos($line, '=');
                    if ($eqPos === false) {
                        continue;
                    }
                    $key = trim(substr($line, 0, $eqPos));
                    $val = trim(substr($line, $eqPos + 1));
                    if (
                        (str_starts_with($val, '"') && str_ends_with($val, '"'))
                        || (str_starts_with($val, "'") && str_ends_with($val, "'"))
                    ) {
                        $val = substr($val, 1, -1);
                    }
                    if ($key !== '') {
                        $loaded[$key] = $val;
                    }
                }
            }
            break;
        }
    }

    return $loaded;
}

/**
 * Retrieve a configuration secret from env -> external file -> default.
 */
function portal_env(string $key, ?string $default = null): ?string
{
    $val = getenv($key);
    if ($val !== false && $val !== '') {
        return $val;
    }

    $ext = load_external_env();
    if (array_key_exists($key, $ext)) {
        return $ext[$key];
    }

    return $default;
}

/**
 * Get singleton PDO database connection using prepared statements.
 */
function get_db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host    = portal_env('DB_HOST', '127.0.0.1');
    $port    = portal_env('DB_PORT', '3306');
    $dbName  = portal_env('DB_NAME', 'complaint_portal');
    $user    = portal_env('DB_USER', APP_ENV === 'production' ? null : 'root');
    $pass    = portal_env('DB_PASS', APP_ENV === 'production' ? null : '');
    $charset = 'utf8mb4';

    if ($user === null || $pass === null) {
        error_log('Database credentials are missing in production environment.');
        http_response_code(500);
        exit('Database configuration error. Please contact the system administrator.');
    }

    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', $host, $port, $dbName, $charset);

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
    ];

    try {
        $pdo = new PDO($dsn, $user, $pass, $options);
    } catch (PDOException $e) {
        error_log('Database connection failed: ' . $e->getMessage());
        http_response_code(500);
        if (APP_ENV === 'development') {
            exit(
                '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Database Connection Error</title>'
                . '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>'
                . '<body class="bg-light p-5"><div class="container"><div class="alert alert-danger shadow-sm">'
                . '<h4 class="alert-heading">Database Connection Failed</h4>'
                . '<p>Unable to connect to MySQL database <code>' . htmlspecialchars((string)$dbName, ENT_QUOTES, 'UTF-8') . '</code> '
                . 'at <code>' . htmlspecialchars((string)$host . ':' . (string)$port, ENT_QUOTES, 'UTF-8') . '</code>.</p>'
                . '<hr><p class="mb-0 small">Ensure MySQL is running, import <code>database/schema.sql</code> and '
                . '<code>database/sample_data.sql</code>, and verify credentials in <code>complaint_portal.env</code> '
                . 'outside the web root (see <code>README.md</code>).</p>'
                . '</div></div></body></html>'
            );
        }
        exit('Service temporarily unavailable. Please try again later.');
    }

    return $pdo;
}
