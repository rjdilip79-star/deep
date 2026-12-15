<?php
declare(strict_types=1);

/**
 * Nepal Biz Pro API foundation.
 * Same-origin JSON API. HTTPS is mandatory in production.
 * Before commercial launch add login throttling, password reset, MFA, monitoring,
 * database-backed sessions, backups and an independently reviewed deployment.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

function respond(int $status, array $data): never {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function body(): array {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '{}', true);
    if (!is_array($data)) respond(400, ['error' => 'Invalid JSON request.']);
    return $data;
}
function env_config(): array {
    $file = dirname(__DIR__) . '/.env';
    if (!is_file($file)) return [];
    $values = [];
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $values[trim($key)] = trim(trim($value), "\"'");
    }
    return $values;
}
$config = env_config();
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
if (PHP_SAPI !== 'cli' && !$https && ($_SERVER['HTTP_HOST'] ?? '') !== 'localhost') {
    // Do not issue an insecure session cookie on a public HTTP deployment.
    if (($_GET['action'] ?? '') !== 'health') respond(400, ['error' => 'HTTPS is required for authenticated API requests.']);
}
session_name('NBPSESSID');
session_set_cookie_params([
    'lifetime' => 0, 'path' => '/',
    'secure' => $https, 'httponly' => true, 'samesite' => 'Strict'
]);
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

try {
    $pdo = new PDO(
        'mysql:host=' . ($config['DB_HOST'] ?? '127.0.0.1') .
        ';port=' . ($config['DB_PORT'] ?? '3306') .
        ';dbname=' . ($config['DB_NAME'] ?? 'nepal_biz_pro') . ';charset=utf8mb4',
        $config['DB_USER'] ?? '', $config['DB_PASS'] ?? '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
         PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
         PDO::ATTR_EMULATE_PREPARES => false]
    );
    $action = $_GET['action'] ?? 'health';
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($action === 'health' && $method === 'GET') {
        respond(200, ['ok' => true, 'app' => 'Nepal Biz Pro API', 'version' => '0.2-foundation']);
    }

    if ($action === 'login' && $method === 'POST') {
        $input = body();
        $email = filter_var(trim((string)($input['email'] ?? '')), FILTER_VALIDATE_EMAIL);
        $password = (string)($input['password'] ?? '');
        $businessId = filter_var($input['business_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$email || !$businessId || $password === '' || strlen($password) > 4096) {
            respond(422, ['error' => 'Valid email, password and business ID are required.']);
        }
        $stmt = $pdo->prepare('SELECT id,business_id,name,email,password_hash,role,active FROM users WHERE business_id=? AND email=? LIMIT 1');
        $stmt->execute([$businessId, $email]);
        $user = $stmt->fetch();
        if (!$user || !(bool)$user['active'] || !password_verify($password, $user['password_hash'])) {
            respond(401, ['error' => 'Email or password is incorrect.']);
        }
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id' => (int)$user['id'], 'business_id' => (int)$user['business_id'],
            'name' => $user['name'], 'email' => $user['email'], 'role' => $user['role']
        ];
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        respond(200, ['ok' => true, 'user' => $_SESSION['user'], 'csrf_token' => $_SESSION['csrf']]);
    }

    if ($action === 'me' && $method === 'GET') {
        if (empty($_SESSION['user'])) respond(401, ['error' => 'Authentication required.']);
        respond(200, ['user' => $_SESSION['user'], 'csrf_token' => $_SESSION['csrf'] ?? null]);
    }

    if (empty($_SESSION['user'])) respond(401, ['error' => 'Authentication required.']);
    $user = $_SESSION['user'];

    if (in_array($method, ['POST','PUT','PATCH','DELETE'], true)) {
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!is_string($token) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $token)) {
            respond(403, ['error' => 'CSRF validation failed.']);
        }
    }

    if ($action === 'logout' && $method === 'POST') {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], '', $params['secure'], $params['httponly']);
        }
        session_destroy();
        respond(200, ['ok' => true]);
    }

    // Branch stock: every movement is recorded and applied atomically.
    if ($action === 'stock' && $method === 'GET') {
        $branchId = filter_var($_GET['branch_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$branchId) respond(422, ['error' => 'branch_id is required.']);
        $branch = $pdo->prepare('SELECT id FROM branches WHERE id=? AND business_id=? AND active=1');
        $branch->execute([$branchId, $user['business_id']]);
        if (!$branch->fetch()) respond(404, ['error' => 'Branch not found.']);
        $stmt = $pdo->prepare('SELECT p.id AS product_id,p.sku,p.barcode,p.name,p.unit,p.reorder_level,COALESCE(s.qty,0) AS qty,COALESCE(s.qty,0)-p.reorder_level AS above_reorder FROM products p LEFT JOIN branch_stock s ON s.product_id=p.id AND s.branch_id=? WHERE p.business_id=? AND p.active=1 ORDER BY p.name LIMIT 2000');
        $stmt->execute([$branchId, $user['business_id']]);
        respond(200, ['stock' => $stmt->fetchAll()]);
    }

    if ($action === 'stock' && $method === 'POST') {
        if (!in_array($user['role'], ['owner','admin','manager'], true)) respond(403, ['error' => 'You do not have permission to change stock.']);
        $input = body();
        $branchId = filter_var($input['branch_id'] ?? null, FILTER_VALIDATE_INT);
        $productId = filter_var($input['product_id'] ?? null, FILTER_VALIDATE_INT);
        $type = (string)($input['movement_type'] ?? '');
        $qty = filter_var($input['quantity'] ?? null, FILTER_VALIDATE_FLOAT);
        $reference = trim((string)($input['reference'] ?? ''));
        $allowed = ['opening','purchase','return','damage','adjustment'];
        if (!$branchId || !$productId || !in_array($type, $allowed, true) ||
            $qty === false || !is_finite((float)$qty) || abs((float)$qty) < 0.0005 ||
            abs((float)$qty) > 100000000 || strlen($reference) > 100 ||
            ($type !== 'adjustment' && $qty < 0)) {
            respond(422, ['error' => 'Stock movement details are invalid.']);
        }
        $branch = $pdo->prepare('SELECT id FROM branches WHERE id=? AND business_id=? AND active=1');
        $branch->execute([$branchId, $user['business_id']]);
        if (!$branch->fetch()) respond(404, ['error' => 'Branch not found.']);
        $product = $pdo->prepare('SELECT id FROM products WHERE id=? AND business_id=? AND active=1');
        $product->execute([$productId, $user['business_id']]);
        if (!$product->fetch()) respond(404, ['error' => 'Product not found.']);
        $delta = in_array($type, ['damage'], true) ? -(float)$qty : (float)$qty;
        $pdo->beginTransaction();
        try {
            $lock = $pdo->prepare('SELECT qty FROM branch_stock WHERE branch_id=? AND product_id=? FOR UPDATE');
            $lock->execute([$branchId, $productId]);
            $current = $lock->fetch();
            $before = $current ? (float)$current['qty'] : 0.0;
            $after = $before + $delta;
            if ($after < -0.0001) {
                $pdo->rollBack();
                respond(409, ['error' => 'Stock cannot become negative.']);
            }
            $upsert = $pdo->prepare('INSERT INTO branch_stock (branch_id,product_id,qty) VALUES (?,?,?) ON DUPLICATE KEY UPDATE qty=VALUES(qty)');
            $upsert->execute([$branchId,$productId,max(0,$after)]);
            $movement = $pdo->prepare('INSERT INTO stock_movements (branch_id,product_id,movement_type,qty_change,reference,user_id) VALUES (?,?,?,?,?,?)');
            $movement->execute([$branchId,$productId,$type,$delta,$reference !== '' ? $reference : null,$user['id']]);
            $audit = $pdo->prepare('INSERT INTO audit_logs (business_id,user_id,action,entity_type,entity_id,details) VALUES (?,?,?,?,?,?)');
            $audit->execute([$user['business_id'],$user['id'],'stock.' . $type,'product',(string)$productId,json_encode(['branch_id'=>$branchId,'before'=>$before,'change'=>$delta,'after'=>$after,'reference'=>$reference], JSON_UNESCAPED_UNICODE)]);
            $pdo->commit();
            respond(201, ['ok'=>true,'branch_id'=>$branchId,'product_id'=>$productId,'quantity_before'=>$before,'quantity_change'=>$delta,'quantity_after'=>$after]);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    if ($action === 'products' && $method === 'GET') {
        $branchId = filter_var($_GET['branch_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$branchId) respond(422, ['error' => 'branch_id is required.']);
        $branch = $pdo->prepare('SELECT id FROM branches WHERE id=? AND business_id=? AND active=1');
        $branch->execute([$branchId, $user['business_id']]);
        if (!$branch->fetch()) respond(404, ['error' => 'Branch not found.']);
        $stmt = $pdo->prepare('SELECT p.id,p.sku,p.barcode,p.name,p.category,p.unit,p.selling_price,p.cost_price,COALESCE(s.qty,0) AS stock FROM products p LEFT JOIN branch_stock s ON s.product_id=p.id AND s.branch_id=? WHERE p.business_id=? AND p.active=1 ORDER BY p.name LIMIT 1000');
        $stmt->execute([$branchId, $user['business_id']]);
        respond(200, ['products' => $stmt->fetchAll()]);
    }

    if ($action === 'products' && $method === 'POST') {
        if (!in_array($user['role'], ['owner','admin','manager'], true)) respond(403, ['error' => 'You do not have permission to add products.']);
        $input = body();
        $sku = trim((string)($input['sku'] ?? ''));
        $name = trim((string)($input['name'] ?? ''));
        $barcode = trim((string)($input['barcode'] ?? ''));
        $unit = trim((string)($input['unit'] ?? 'pcs'));
        $category = trim((string)($input['category'] ?? ''));
        $price = filter_var($input['selling_price'] ?? null, FILTER_VALIDATE_FLOAT);
        $cost = filter_var($input['cost_price'] ?? 0, FILTER_VALIDATE_FLOAT);
        if ($sku === '' || strlen($sku)>80 || $name === '' || mb_strlen($name)>190 ||
            $unit === '' || strlen($unit)>30 || $price === false || $price < 0 ||
            $cost === false || $cost < 0 || strlen($barcode)>100 || strlen($category)>120) {
            respond(422, ['error' => 'Product fields are invalid.']);
        }
        $stmt = $pdo->prepare('INSERT INTO products (business_id,sku,barcode,name,category,unit,cost_price,selling_price) VALUES (?,?,?,?,?,?,?,?)');
        try {
            $stmt->execute([$user['business_id'],$sku,$barcode !== '' ? $barcode : null,$name,$category !== '' ? $category : null,$unit,$cost,$price]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') respond(409, ['error' => 'SKU or barcode already exists for this business.']);
            throw $e;
        }
        respond(201, ['ok' => true, 'product_id' => (int)$pdo->lastInsertId()]);
    }

    respond(404, ['error' => 'API route not found.']);
} catch (Throwable $e) {
    error_log('Nepal Biz Pro API error: ' . $e->getMessage());
    respond(503, ['error' => 'Service unavailable. Check server configuration.']);
}
