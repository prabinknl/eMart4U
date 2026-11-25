<?php
declare(strict_types=1);

header('X-Content-Type-Options: nosniff');

$configPath = __DIR__ . '/config.php';
if (!is_file($configPath)) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok' => false,
        'error' => 'Missing api/config.php. Copy api/config.sample.php and configure it.',
    ]);
    exit;
}

/** @var array $CONFIG */
$CONFIG = require $configPath;

function emart_json(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function emart_read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function emart_start_session(): void
{
    global $CONFIG;
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_name($CONFIG['session_name'] ?? 'emart4u_owner');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function emart_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    global $CONFIG;
    $driver = $CONFIG['driver'] ?? 'sqlite';

    if ($driver === 'mysql') {
        $m = $CONFIG['mysql'];
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $m['host'],
            (int) $m['port'],
            $m['database'],
            $m['charset'] ?? 'utf8mb4'
        );
        $pdo = new PDO($dsn, $m['username'], $m['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        return $pdo;
    }

    $path = $CONFIG['sqlite_path'];
    $dir = dirname($path);
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $pdo = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    return $pdo;
}

function emart_require_owner(): array
{
    emart_start_session();
    if (empty($_SESSION['owner_id'])) {
        emart_json(['ok' => false, 'error' => 'Authentication required.'], 401);
    }

    $stmt = emart_db()->prepare('SELECT id, email, name FROM owners WHERE id = ? LIMIT 1');
    $stmt->execute([(int) $_SESSION['owner_id']]);
    $owner = $stmt->fetch();
    if (!$owner) {
        unset($_SESSION['owner_id']);
        emart_json(['ok' => false, 'error' => 'Authentication required.'], 401);
    }
    return $owner;
}

function emart_product_row_to_api(array $row): array
{
    return [
        'id' => $row['id'],
        'name' => $row['name'],
        'price' => (int) $row['price'],
        'stock' => (int) $row['stock'],
        'category' => $row['category'],
        'image' => $row['image'],
        'description' => $row['description'] ?? '',
    ];
}
