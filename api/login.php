<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    emart_json(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

$body = emart_read_json_body();
$email = strtolower(trim((string) ($body['email'] ?? $_POST['email'] ?? '')));
$password = (string) ($body['password'] ?? $_POST['password'] ?? '');

if ($email === '' || $password === '') {
    emart_json(['ok' => false, 'error' => 'Email and password are required.'], 422);
}

try {
    $stmt = emart_db()->prepare('SELECT id, email, name, password_hash FROM owners WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $owner = $stmt->fetch();
} catch (Throwable $e) {
    emart_json([
        'ok' => false,
        'error' => 'Database not ready. Run php api/setup.php first.',
    ], 503);
}

if (!$owner || !password_verify($password, $owner['password_hash'])) {
    emart_json(['ok' => false, 'error' => 'Invalid email or password.'], 401);
}

emart_start_session();
session_regenerate_id(true);
$_SESSION['owner_id'] = (int) $owner['id'];

emart_json([
    'ok' => true,
    'owner' => [
        'id' => (int) $owner['id'],
        'email' => $owner['email'],
        'name' => $owner['name'],
    ],
]);
