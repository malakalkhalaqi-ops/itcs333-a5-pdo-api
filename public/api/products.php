<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../src/db.php';

function respond(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

function getInput(): array
{
    $data = json_decode(file_get_contents('php://input'), true);
    return is_array($data) ? $data : [];
}

function validateProduct(array $data): array
{
    $errors = [];

    if (!isset($data['name']) || !is_string($data['name'])) {
        $errors['name'] = 'Name is required.';
    } else {
        $name = trim($data['name']);
        if ($name === '' || mb_strlen($name) > 100) {
            $errors['name'] = 'Name must be between 1 and 100 characters.';
        }
    }

    if (!array_key_exists('price', $data) ||
        !is_numeric($data['price']) ||
        !is_finite((float)$data['price']) ||
        (float)$data['price'] < 0) {
        $errors['price'] = 'Price must be a number greater than or equal to 0.';
    }

    if (array_key_exists('stock', $data) &&
        (!is_int($data['stock']) || $data['stock'] < 0)) {
        $errors['stock'] = 'Stock must be a non-negative integer.';
    }

    return $errors;
}

try {
    $pdo = db();
    $method = $_SERVER['REQUEST_METHOD'];
    $id = $_GET['id'] ?? null;

    if ($id !== null &&
        (!is_string($id) || !ctype_digit($id) || (int)$id < 1)) {
        respond(404, ['error' => 'not found']);
    }

    switch ($method) {
        case 'GET':
            if ($id !== null) {
                $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ?');
                $stmt->execute([(int)$id]);
                $product = $stmt->fetch();

                if (!$product) {
                    respond(404, ['error' => 'not found']);
                }

                respond(200, $product);
            }

            $stmt = $pdo->prepare('SELECT * FROM products ORDER BY id');
            $stmt->execute();
            respond(200, $stmt->fetchAll());

        case 'POST':
            $data = getInput();
            $errors = validateProduct($data);

            if ($errors) {
                respond(422, ['error' => 'validation', 'fields' => $errors]);
            }

            $name = trim($data['name']);
            $price = (float)$data['price'];
            $stock = $data['stock'] ?? 0;

            $stmt = $pdo->prepare(
                'INSERT INTO products (name, price, stock) VALUES (?, ?, ?)'
            );
            $stmt->execute([$name, $price, $stock]);

            $newId = (int)$pdo->lastInsertId();

            $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ?');
            $stmt->execute([$newId]);

            respond(201, $stmt->fetch());

        case 'PUT':
            if ($id === null) {
                respond(404, ['error' => 'not found']);
            }

            $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ?');
            $stmt->execute([(int)$id]);

            if (!$stmt->fetch()) {
                respond(404, ['error' => 'not found']);
            }

            $data = getInput();
            $errors = validateProduct($data);

            if ($errors) {
                respond(422, ['error' => 'validation', 'fields' => $errors]);
            }

            $name = trim($data['name']);
            $price = (float)$data['price'];
            $stock = $data['stock'] ?? 0;

            $stmt = $pdo->prepare(
                'UPDATE products SET name = ?, price = ?, stock = ? WHERE id = ?'
            );
            $stmt->execute([$name, $price, $stock, (int)$id]);

            $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ?');
            $stmt->execute([(int)$id]);

            respond(200, $stmt->fetch());

        case 'DELETE':
            if ($id === null) {
                respond(404, ['error' => 'not found']);
            }

            $stmt = $pdo->prepare('DELETE FROM products WHERE id = ?');
            $stmt->execute([(int)$id]);

            if ($stmt->rowCount() === 0) {
                respond(404, ['error' => 'not found']);
            }

            respond(200, ['deleted' => true]);

        default:
            respond(405, ['error' => 'method not allowed']);
    }
} catch (Throwable $e) {
    respond(500, ['error' => 'server error']);
}