<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    emart_json(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

emart_start_session();
if (empty($_SESSION['owner_id'])) {
    emart_json(['ok' => true, 'authenticated' => false, 'owner' => null]);
}

try {
    $stmt = emart_db()->prepare('SELECT id, email, name FROM owners WHERE id = ? LIMIT 1');
    $stmt->execute([(int) $_SESSION['owner_id']]);
    $owner = $stmt->fetch();
} catch (Throwable $e) {
    emart_json(['ok' => true, 'authenticated' => false, 'owner' => null]);
}

if (!$owner) {
    unset($_SESSION['owner_id']);
    emart_json(['ok' => true, 'authenticated' => false, 'owner' => null]);
}

emart_json([
    'ok' => true,
    'authenticated' => true,
    'owner' => [
        'id' => (int) $owner['id'],
        'email' => $owner['email'],
        'name' => $owner['name'],
    ],
]);
