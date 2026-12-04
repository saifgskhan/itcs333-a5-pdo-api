<?php
declare(strict_types=1);

header('Content-Type: application/json');

require_once __DIR__ . '/../../src/db.php';

$pdo = db();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$method = $_SERVER['REQUEST_METHOD'];

function send(int $code, array $data): void
{
    http_response_code($code);
    echo json_encode($data);
    exit;
}

function cleanRow(array $row): array
{
    $row['id'] = (int) $row['id'];
    $row['price'] = (float) $row['price'];
    $row['stock'] = (int) $row['stock'];
    return $row;
}

function findProduct(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM products WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ? cleanRow($row) : null;
}

function validate(array $data): array
{
    $errors = [];
    if (!isset($data['name']) || !is_string($data['name'])
        || mb_strlen($data['name']) < 1 || mb_strlen($data['name']) > 100) {
        $errors['name'] = 'required, 1-100 characters';
    }
    if (!isset($data['price']) || !(is_int($data['price']) || is_float($data['price']))
        || $data['price'] < 0) {
        $errors['price'] = 'required, number >= 0';
    }
    if (isset($data['stock']) && (!is_int($data['stock']) || $data['stock'] < 0)) {
        $errors['stock'] = 'must be an integer >= 0';
    }
    return $errors;
}

function readBody(): array
{
    $body = json_decode((string) file_get_contents('php://input'), true);
    return is_array($body) ? $body : [];
}

function readId(): ?int
{
    if (!isset($_GET['id'])) {
        return null;
    }
    // Anything that is not plain digits cannot exist, so treat it as not found.
    return ctype_digit((string) $_GET['id']) ? (int) $_GET['id'] : 0;
}

try {
    $id = readId();

    if ($method === 'GET') {
        if ($id === null) {
            $rows = $pdo->query('SELECT * FROM products ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
            send(200, array_map('cleanRow', $rows));
        }
        $product = findProduct($pdo, $id);
        if ($product === null) {
            send(404, ['error' => 'not found']);
        }
        send(200, $product);
    }

    if ($method === 'POST') {
        $data = readBody();
        $errors = validate($data);
        if ($errors) {
            send(422, ['error' => 'validation', 'fields' => $errors]);
        }
        $stmt = $pdo->prepare('INSERT INTO products (name, price, stock) VALUES (:name, :price, :stock)');
        $stmt->execute([
            ':name' => $data['name'],
            ':price' => $data['price'],
            ':stock' => $data['stock'] ?? 0,
        ]);
        send(201, findProduct($pdo, (int) $pdo->lastInsertId()));
    }

    if ($method === 'PUT') {
        if ($id === null || findProduct($pdo, $id) === null) {
            send(404, ['error' => 'not found']);
        }
        $existing = findProduct($pdo, $id);
        $data = array_merge($existing, readBody());
        $errors = validate($data);
        if ($errors) {
            send(422, ['error' => 'validation', 'fields' => $errors]);
        }
        $stmt = $pdo->prepare('UPDATE products SET name = :name, price = :price, stock = :stock WHERE id = :id');
        $stmt->execute([
            ':name' => $data['name'],
            ':price' => $data['price'],
            ':stock' => $data['stock'] ?? 0,
            ':id' => $id,
        ]);
        send(200, findProduct($pdo, $id));
    }

    if ($method === 'DELETE') {
        if ($id === null || findProduct($pdo, $id) === null) {
            send(404, ['error' => 'not found']);
        }
        $stmt = $pdo->prepare('DELETE FROM products WHERE id = :id');
        $stmt->execute([':id' => $id]);
        send(200, ['deleted' => true]);
    }

    send(405, ['error' => 'method not allowed']);
} catch (Throwable $e) {
    send(500, ['error' => 'server error']);
}