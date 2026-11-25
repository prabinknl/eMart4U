<?php
/**
 * One-time setup: create tables, seed catalog, create owner account.
 *
 * CLI:
 *   php api/setup.php
 *   php api/setup.php --email=you@example.com --password=Secret123 --name=Owner
 *
 * Browser (only while no owners exist):
 *   /api/setup.php
 */
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

function emart_schema_mysql(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS owners (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            email VARCHAR(190) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            name VARCHAR(120) NOT NULL DEFAULT \'Owner\',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS products (
            id VARCHAR(32) PRIMARY KEY,
            name VARCHAR(160) NOT NULL,
            price INT UNSIGNED NOT NULL,
            stock INT UNSIGNED NOT NULL DEFAULT 0,
            category VARCHAR(80) NOT NULL,
            image VARCHAR(255) NOT NULL,
            description TEXT NOT NULL,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
}

function emart_schema_sqlite(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS owners (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            email TEXT NOT NULL UNIQUE,
            password_hash TEXT NOT NULL,
            name TEXT NOT NULL DEFAULT \'Owner\',
            created_at TEXT DEFAULT CURRENT_TIMESTAMP
        )'
    );

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS products (
            id TEXT PRIMARY KEY,
            name TEXT NOT NULL,
            price INTEGER NOT NULL,
            stock INTEGER NOT NULL DEFAULT 0,
            category TEXT NOT NULL,
            image TEXT NOT NULL,
            description TEXT NOT NULL,
            updated_at TEXT DEFAULT CURRENT_TIMESTAMP
        )'
    );
}

function emart_seed_products(PDO $pdo): int
{
    $count = (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
    if ($count > 0) {
        return 0;
    }

    $products = [
        ['hl-001', 'Ceramic Table Lamp', 2499, 12, 'Home & Living', 'images/ceramic-lamp.jpg', 'Warm ambient light with a matte ceramic base.'],
        ['hl-002', 'Linen Throw Blanket', 1899, 20, 'Home & Living', 'images/linen-throw.jpg', 'Soft breathable linen for sofas and beds.'],
        ['hl-003', 'Minimal Wall Clock', 1299, 15, 'Home & Living', 'images/wall-clock.jpg', 'Quiet quartz movement with a clean face.'],
        ['el-001', 'Wireless Earbuds', 3499, 18, 'Electronics', 'images/wireless-earbuds.jpg', 'Compact buds with clear everyday sound.'],
        ['el-002', 'Portable Bluetooth Speaker', 4299, 10, 'Electronics', 'images/bluetooth-speaker.jpg', 'Room-filling audio you can take anywhere.'],
        ['el-003', 'USB-C Charging Hub', 1599, 25, 'Electronics', 'images/charging-hub.jpg', 'Charge multiple devices from one tidy hub.'],
        ['fa-001', 'Leather Crossbody Bag', 3999, 8, 'Fashion Accessories', 'images/crossbody-bag.jpg', 'Everyday leather bag with adjustable strap.'],
        ['fa-002', 'Aviator Sunglasses', 1799, 14, 'Fashion Accessories', 'images/aviator-sunglasses.jpg', 'Lightweight frames with UV-protective lenses.'],
    ];

    $stmt = $pdo->prepare(
        'INSERT INTO products (id, name, price, stock, category, image, description)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );

    foreach ($products as $p) {
        $stmt->execute($p);
    }
    return count($products);
}

function emart_parse_cli_args(array $argv): array
{
    $out = [];
    foreach (array_slice($argv, 1) as $arg) {
        if (str_starts_with($arg, '--') && str_contains($arg, '=')) {
            [$k, $v] = explode('=', substr($arg, 2), 2);
            $out[$k] = $v;
        }
    }
    return $out;
}

try {
    global $CONFIG;
    $pdo = emart_db();
    $driver = $CONFIG['driver'] ?? 'sqlite';

    if ($driver === 'mysql') {
        emart_schema_mysql($pdo);
    } else {
        emart_schema_sqlite($pdo);
    }

    $seeded = emart_seed_products($pdo);
    $ownerCount = (int) $pdo->query('SELECT COUNT(*) FROM owners')->fetchColumn();

    $isCli = PHP_SAPI === 'cli';
    $args = $isCli ? emart_parse_cli_args($argv ?? []) : [
        'email' => trim((string) ($_POST['email'] ?? '')),
        'password' => (string) ($_POST['password'] ?? ''),
        'name' => trim((string) ($_POST['name'] ?? 'Owner')),
    ];

    $createdOwner = null;

    if ($ownerCount === 0) {
        $email = strtolower(trim((string) ($args['email'] ?? 'owner@emart4u.com')));
        $password = (string) ($args['password'] ?? 'ChangeMeNow!23');
        $name = trim((string) ($args['name'] ?? 'Store Owner'));

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Provide a valid owner email.');
        }
        if (strlen($password) < 8) {
            throw new RuntimeException('Password must be at least 8 characters.');
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare(
            'INSERT INTO owners (email, password_hash, name) VALUES (?, ?, ?)'
        );
        $stmt->execute([$email, $hash, $name !== '' ? $name : 'Store Owner']);
        $createdOwner = [
            'email' => $email,
            'password' => $password,
            'name' => $name !== '' ? $name : 'Store Owner',
        ];
        $ownerCount = 1;
    } elseif ($isCli && !empty($args['email']) && !empty($args['password'])) {
        // Optional: reset/create additional owner from CLI when one already exists
        $email = strtolower(trim((string) $args['email']));
        $password = (string) $args['password'];
        $name = trim((string) ($args['name'] ?? 'Store Owner'));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
            throw new RuntimeException('Valid email and 8+ char password required.');
        }
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $exists = $pdo->prepare('SELECT id FROM owners WHERE email = ?');
        $exists->execute([$email]);
        if ($exists->fetch()) {
            $upd = $pdo->prepare('UPDATE owners SET password_hash = ?, name = ? WHERE email = ?');
            $upd->execute([$hash, $name !== '' ? $name : 'Store Owner', $email]);
            $createdOwner = ['email' => $email, 'password' => $password, 'name' => $name, 'updated' => true];
        } else {
            $ins = $pdo->prepare('INSERT INTO owners (email, password_hash, name) VALUES (?, ?, ?)');
            $ins->execute([$email, $hash, $name !== '' ? $name : 'Store Owner']);
            $createdOwner = ['email' => $email, 'password' => $password, 'name' => $name];
        }
    }

    $uploads = __DIR__ . '/../uploads/products';
    if (!is_dir($uploads)) {
        mkdir($uploads, 0755, true);
    }

    $result = [
        'ok' => true,
        'driver' => $driver,
        'seeded_products' => $seeded,
        'owners' => $ownerCount,
        'owner_created' => $createdOwner,
        'login_url' => '/admin/login.html',
        'manage_url' => '/admin/products/',
        'note' => $createdOwner
            ? 'Save these credentials now. Change the password after first login if using defaults.'
            : 'Owner already exists. Use CLI flags to update password: php api/setup.php --email=... --password=...',
    ];

    if ($isCli) {
        echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
        exit(0);
    }

    // Browser: show form if still no owner and GET; otherwise JSON/HTML summary
    if ($ownerCount > 0 && empty($_POST) && !$createdOwner) {
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html><head><meta name="viewport" content="width=device-width,initial-scale=1"><title>Setup complete</title></head><body style="font-family:sans-serif;max-width:32rem;margin:2rem auto;padding:1rem">';
        echo '<h1>Setup already complete</h1>';
        echo '<p>Tables exist and an owner account is present.</p>';
        echo '<p><a href="/admin/login.html">Go to owner login</a></p>';
        echo '</body></html>';
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $ownerCount === 0) {
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html><head><meta name="viewport" content="width=device-width,initial-scale=1"><title>Create owner</title></head><body style="font-family:sans-serif;max-width:24rem;margin:2rem auto;padding:1rem">';
        echo '<h1>Create owner login</h1>';
        echo '<form method="post">';
        echo '<p><label>Name<br><input name="name" value="Store Owner" required style="width:100%;padding:.6rem"></label></p>';
        echo '<p><label>Email<br><input type="email" name="email" value="owner@emart4u.com" required style="width:100%;padding:.6rem"></label></p>';
        echo '<p><label>Password (8+)<br><input type="password" name="password" required minlength="8" style="width:100%;padding:.6rem"></label></p>';
        echo '<button type="submit" style="padding:.7rem 1.2rem">Create owner</button>';
        echo '</form></body></html>';
        exit;
    }

    emart_json($result);
} catch (Throwable $e) {
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, 'Setup failed: ' . $e->getMessage() . PHP_EOL);
        exit(1);
    }
    emart_json(['ok' => false, 'error' => $e->getMessage()], 500);
}
