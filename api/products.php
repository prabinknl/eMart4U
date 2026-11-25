<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    if ($method === 'GET') {
        handle_get_products();
    }
    if ($method === 'POST' || $method === 'PATCH') {
        handle_update_product();
    }
    emart_json(['ok' => false, 'error' => 'Method not allowed.'], 405);
} catch (Throwable $e) {
    emart_json(['ok' => false, 'error' => $e->getMessage()], 500);
}

function handle_get_products(): void
{
    $pdo = emart_db();
    $id = trim((string) ($_GET['id'] ?? ''));

    if ($id !== '') {
        $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            emart_json(['ok' => false, 'error' => 'Product not found.'], 404);
        }
        emart_json(['ok' => true, 'product' => emart_product_row_to_api($row)]);
    }

    $q = trim((string) ($_GET['q'] ?? ''));
    if ($q !== '') {
        $like = '%' . $q . '%';
        $stmt = $pdo->prepare(
            'SELECT * FROM products
             WHERE name LIKE ? OR description LIKE ? OR category LIKE ?
             ORDER BY category ASC, name ASC'
        );
        $stmt->execute([$like, $like, $like]);
    } else {
        $stmt = $pdo->query('SELECT * FROM products ORDER BY category ASC, name ASC');
    }

    $products = array_map('emart_product_row_to_api', $stmt->fetchAll());
    emart_json(['ok' => true, 'products' => $products]);
}

function handle_update_product(): void
{
    emart_require_owner();

    $contentType = $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '';
    $isMultipart = stripos($contentType, 'multipart/form-data') !== false;

    if ($isMultipart) {
        $id = trim((string) ($_POST['id'] ?? ''));
        $fields = [
            'name' => array_key_exists('name', $_POST) ? trim((string) $_POST['name']) : null,
            'description' => array_key_exists('description', $_POST) ? trim((string) $_POST['description']) : null,
            'price' => array_key_exists('price', $_POST) ? $_POST['price'] : null,
            'stock' => array_key_exists('stock', $_POST) ? $_POST['stock'] : null,
        ];
    } else {
        $body = emart_read_json_body();
        $id = trim((string) ($body['id'] ?? ''));
        $fields = [
            'name' => array_key_exists('name', $body) ? trim((string) $body['name']) : null,
            'description' => array_key_exists('description', $body) ? trim((string) $body['description']) : null,
            'price' => array_key_exists('price', $body) ? $body['price'] : null,
            'stock' => array_key_exists('stock', $body) ? $body['stock'] : null,
        ];
    }

    if ($id === '') {
        emart_json(['ok' => false, 'error' => 'Product id is required.'], 422);
    }

    $pdo = emart_db();
    $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $existing = $stmt->fetch();
    if (!$existing) {
        emart_json(['ok' => false, 'error' => 'Product not found.'], 404);
    }

    $name = $fields['name'] !== null ? $fields['name'] : $existing['name'];
    $description = $fields['description'] !== null ? $fields['description'] : $existing['description'];
    $price = $fields['price'] !== null ? (int) $fields['price'] : (int) $existing['price'];
    $stock = $fields['stock'] !== null ? (int) $fields['stock'] : (int) $existing['stock'];
    $image = $existing['image'];

    if ($name === '' || mb_strlen($name) > 160) {
        emart_json(['ok' => false, 'error' => 'Name must be 1–160 characters.'], 422);
    }
    if (mb_strlen($description) > 2000) {
        emart_json(['ok' => false, 'error' => 'Description is too long.'], 422);
    }
    if ($price < 0 || $price > 10000000) {
        emart_json(['ok' => false, 'error' => 'Price must be between 0 and 10,000,000 NPR.'], 422);
    }
    if ($stock < 0 || $stock > 1000000) {
        emart_json(['ok' => false, 'error' => 'Stock must be between 0 and 1,000,000.'], 422);
    }

    if ($isMultipart && isset($_FILES['photo']) && is_array($_FILES['photo']) && (int) ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $image = emart_store_validated_photo($_FILES['photo'], $id);
    }

    $update = $pdo->prepare(
        'UPDATE products
         SET name = ?, description = ?, price = ?, stock = ?, image = ?, updated_at = CURRENT_TIMESTAMP
         WHERE id = ?'
    );
    $update->execute([$name, $description, $price, $stock, $image, $id]);

    $fresh = $pdo->prepare('SELECT * FROM products WHERE id = ? LIMIT 1');
    $fresh->execute([$id]);
    $row = $fresh->fetch();

    emart_json([
        'ok' => true,
        'product' => emart_product_row_to_api($row),
    ]);
}

/**
 * Validate and store an uploaded product photo. Returns public relative path.
 */
function emart_store_validated_photo(array $file, string $productId): string
{
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Photo upload failed (code ' . $error . ').');
    }

    $tmp = (string) ($file['tmp_name'] ?? '');
    $size = (int) ($file['size'] ?? 0);
    $maxBytes = 5 * 1024 * 1024;

    if ($tmp === '' || !is_uploaded_file($tmp)) {
        throw new RuntimeException('Invalid upload.');
    }
    if ($size <= 0 || $size > $maxBytes) {
        throw new RuntimeException('Photo must be between 1 byte and 5 MB.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmp) ?: '';
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($allowed[$mime])) {
        throw new RuntimeException('Only JPEG, PNG, or WebP photos are allowed.');
    }

    $info = @getimagesize($tmp);
    if ($info === false || empty($info[0]) || empty($info[1])) {
        throw new RuntimeException('File is not a valid image.');
    }
    if ($info[0] > 6000 || $info[1] > 6000) {
        throw new RuntimeException('Image dimensions are too large.');
    }

    $ext = $allowed[$mime];
    $dir = realpath(__DIR__ . '/..') . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'products';
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('Could not create uploads folder.');
    }

    $safeId = preg_replace('/[^a-zA-Z0-9_-]/', '', $productId) ?: 'product';
    $filename = $safeId . '-' . bin2hex(random_bytes(8)) . '.' . $ext;
    $dest = $dir . DIRECTORY_SEPARATOR . $filename;

    // Re-encode with GD to strip risky payloads
    $image = match ($mime) {
        'image/jpeg' => @imagecreatefromjpeg($tmp),
        'image/png' => @imagecreatefrompng($tmp),
        'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmp) : false,
        default => false,
    };
    if ($image === false) {
        throw new RuntimeException('Could not process the image.');
    }

    $saved = match ($ext) {
        'jpg' => imagejpeg($image, $dest, 88),
        'png' => imagepng($image, $dest, 6),
        'webp' => function_exists('imagewebp') ? imagewebp($image, $dest, 88) : false,
        default => false,
    };
    imagedestroy($image);

    if (!$saved || !is_file($dest)) {
        throw new RuntimeException('Could not save the photo.');
    }

    return 'uploads/products/' . $filename;
}
