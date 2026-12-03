<?php
declare(strict_types=1);
require __DIR__ . '/../lib.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

function response(array $data, int $code = 200): never {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function integer_input(mixed $value, int $min = 0, int $max = 1000000): int {
    $n = filter_var($value, FILTER_VALIDATE_INT);
    if ($n === false || $n < $min || $n > $max) throw new DomainException("Expected an integer between $min and $max.");
    return $n;
}

try {
    $action = $_GET['action'] ?? 'dashboard';
    if ($action === 'health') response(['ok' => true, 'service' => 'inventory-php', 'database' => (int)db()->query('SELECT 1')->fetchColumn() === 1]);

    $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_name('shop_session');
    session_set_cookie_params(['httponly' => true, 'secure' => $secure, 'samesite' => 'Lax', 'path' => '/']);
    session_start();
    if ($action === 'status') response(['authenticated' => !empty($_SESSION['admin']), 'csrf' => !empty($_SESSION['admin']) ? $_SESSION['csrf'] : null]);

    $method = $_SERVER['REQUEST_METHOD'];
    $data = $method === 'POST' ? json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR) : [];
    if ($method === 'POST' && !is_array($data)) throw new DomainException('Expected a JSON object.');

    if ($action === 'login') {
        if ($method !== 'POST') response(['error' => 'POST required'], 405);
        $password = getenv('ADMIN_PASSWORD') ?: '';
        if (strlen($password) < 12) response(['error' => 'Set ADMIN_PASSWORD to at least 12 characters in .env.'], 503);
        $attempts = (int)($_SESSION['failed_attempts'] ?? 0);
        if ($attempts >= 8 && time() - (int)($_SESSION['last_failure'] ?? 0) < 900) response(['error' => 'Too many attempts. Try later.'], 429);
        if (!hash_equals($password, (string)($data['password'] ?? ''))) {
            $_SESSION['failed_attempts'] = $attempts + 1;
            $_SESSION['last_failure'] = time();
            response(['error' => 'Invalid password.'], 401);
        }
        session_regenerate_id(true);
        $_SESSION['failed_attempts'] = 0;
        $_SESSION['admin'] = true;
        $_SESSION['csrf'] = bin2hex(random_bytes(24));
        response(['ok' => true, 'csrf' => $_SESSION['csrf']]);
    }
    if (empty($_SESSION['admin'])) response(['error' => 'Sign in first.'], 401);

    if ($method === 'POST') {
        if (!hash_equals($_SESSION['csrf'], $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) response(['error' => 'Invalid session token.'], 403);
        if ($action === 'logout') {
            $_SESSION = [];
            session_destroy();
            response(['ok' => true]);
        }
        if ($action === 'product') {
            $sku = trim((string)($data['sku'] ?? ''));
            $name = trim((string)($data['name'] ?? ''));
            if (!preg_match('/^[A-Za-z0-9_-]{2,24}$/', $sku) || mb_len($name) < 2 || mb_len($name) > 80) throw new DomainException('Enter a valid SKU (2-24 letters/digits) and name (2-80 characters).');
            $qty = integer_input($data['quantity'] ?? null);
            $min = integer_input($data['minimum'] ?? null);
            $lead = integer_input($data['lead_days'] ?? null, 1, 365);
            $baseline = filter_var($data['baseline'] ?? null, FILTER_VALIDATE_FLOAT);
            if ($baseline === false || $baseline < 0 || $baseline > 100000) throw new DomainException('Daily baseline must be a non-negative number.');
            db()->prepare('INSERT INTO products(sku,name,quantity,minimum,lead_days,baseline) VALUES(?,?,?,?,?,?)')->execute([$sku, $name, $qty, $min, $lead, $baseline]);
            response(['ok' => true]);
        }
        if ($action === 'stock') {
            $id = integer_input($data['product_id'] ?? null, 1);
            $amount = integer_input($data['amount'] ?? null, 1);
            $type = $data['type'] ?? '';
            if ($type === 'sale') change_quantity($id, -$amount, 'Sale', true);
            elseif ($type === 'receive') change_quantity($id, $amount, 'Stock received');
            else throw new DomainException('Choose sale or receive.');
            response(['ok' => true]);
        }
        response(['error' => 'Unknown action.'], 404);
    }
    if ($action !== 'dashboard') response(['error' => 'Unknown action.'], 404);
    response(['products' => recommendations(), 'movements' => recent_movements(), 'updated_at' => gmdate('c')]);
} catch (DomainException | JsonException $e) {
    response(['error' => $e->getMessage()], 400);
} catch (PDOException $e) {
    error_log('Database error: ' . $e->getMessage());
    response(['error' => 'Database request failed.'], 500);
} catch (Throwable $e) {
    error_log('Unexpected error: ' . $e->getMessage());
    response(['error' => 'Server error.'], 500);
}

function mb_len(string $text): int {
    return function_exists('mb_strlen') ? mb_strlen($text) : strlen($text);
}
