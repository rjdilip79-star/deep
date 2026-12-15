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

    // Checkout endpoint: idempotent sale creation, stock deduction and audit in one transaction.
    if ($action === 'sales' && $method === 'POST') {
        if (!in_array($user['role'], ['owner','admin','manager','cashier'], true)) respond(403,['error'=>'You do not have permission to create sales.']);
        $input=body();
        $uuid=strtolower(trim((string)($input['client_uuid'] ?? '')));
        $branchId=filter_var($input['branch_id'] ?? null,FILTER_VALIDATE_INT);
        $invoice=trim((string)($input['invoice_no'] ?? ''));
        $payment=(string)($input['payment_method'] ?? 'cash');
        $discount=filter_var($input['discount'] ?? 0,FILTER_VALIDATE_FLOAT);
        $items=$input['items'] ?? null;
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',$uuid) ||
            !$branchId || $invoice==='' || strlen($invoice)>48 ||
            !in_array($payment,['cash','card','qr','credit'],true) ||
            $discount===false || $discount<0 || !is_array($items) || count($items)<1 || count($items)>200) {
            respond(422,['error'=>'Sale details are invalid.']);
        }
        $branch=$pdo->prepare('SELECT id FROM branches WHERE id=? AND business_id=? AND active=1');
        $branch->execute([$branchId,$user['business_id']]);
        if (!$branch->fetch()) respond(404,['error'=>'Branch not found.']);
        $pdo->beginTransaction();
        try {
            $receipt=$pdo->prepare('SELECT result_json FROM sync_receipts WHERE business_id=? AND client_uuid=? FOR UPDATE');
            $receipt->execute([$user['business_id'],$uuid]);
            $existing=$receipt->fetch();
            if ($existing) {
                $pdo->commit();
                $result=json_decode($existing['result_json'],true);
                respond(200,['ok'=>true,'duplicate'=>true,'sale'=>$result]);
            }
            $normalized=[]; $subtotal=0.0;
            $productLock=$pdo->prepare('SELECT p.id,p.name,p.selling_price,p.cost_price,COALESCE(bs.qty,0) AS qty FROM products p LEFT JOIN branch_stock bs ON bs.product_id=p.id AND bs.branch_id=? WHERE p.id=? AND p.business_id=? AND p.active=1 FOR UPDATE');
            foreach ($items as $item) {
                if (!is_array($item)) respond(422,['error'=>'Sale item is invalid.']);
                $pid=filter_var($item['product_id'] ?? null,FILTER_VALIDATE_INT);
                $qty=filter_var($item['quantity'] ?? null,FILTER_VALIDATE_FLOAT);
                if (!$pid || $qty===false || !is_finite((float)$qty) || $qty<=0 || $qty>100000000) respond(422,['error'=>'Sale item quantity is invalid.']);
                $productLock->execute([$branchId,$pid,$user['business_id']]);
                $product=$productLock->fetch();
                if (!$product) respond(404,['error'=>'A sale product was not found.']);
                if ((float)$product['qty']+0.000001 < (float)$qty) respond(409,['error'=>'Insufficient stock for '.$product['name'].'.']);
                $price=round((float)$product['selling_price'],2);
                $line=round($price*(float)$qty,2);
                $subtotal=round($subtotal+$line,2);
                $normalized[]=['id'=>(int)$product['id'],'name'=>$product['name'],'qty'=>(float)$qty,'price'=>$price,'cost'=>(float)$product['cost_price'],'line'=>$line];
            }
            $total=round($subtotal-(float)$discount,2);
            if ($total<0) respond(422,['error'=>'Discount cannot exceed subtotal.']);
            $createdAt=(string)($input['created_at'] ?? date('Y-m-d H:i:s'));
            $timestamp=strtotime($createdAt);
            if ($timestamp===false || $timestamp>time()+300 || $timestamp<time()-60*60*24*90) $createdAt=date('Y-m-d H:i:s'); else $createdAt=date('Y-m-d H:i:s',$timestamp);
            $insert=$pdo->prepare("INSERT INTO sales (business_id,branch_id,client_uuid,invoice_no,subtotal,discount,vat_percent,vat_amount,total,payment_method,sync_status,cashier_id,created_at) VALUES (?,?,?,?,?,?,0,0,?,?, 'synced',?,?)");
            $insert->execute([$user['business_id'],$branchId,$uuid,$invoice,$subtotal,$discount,$total,$payment,$user['id'],$createdAt]);
            $saleId=(int)$pdo->lastInsertId();
            $itemInsert=$pdo->prepare('INSERT INTO sale_items (sale_id,product_id,product_name,qty,unit_price,unit_cost,line_total) VALUES (?,?,?,?,?,?,?)');
            $stockUpdate=$pdo->prepare('UPDATE branch_stock SET qty=qty-? WHERE branch_id=? AND product_id=? AND qty>=?');
            $movement=$pdo->prepare("INSERT INTO stock_movements (branch_id,product_id,movement_type,qty_change,reference,user_id) VALUES (?,?, 'sale',?,?,?)");
            foreach ($normalized as $it) {
                $itemInsert->execute([$saleId,$it['id'],$it['name'],$it['qty'],$it['price'],$it['cost'],$it['line']]);
                $stockUpdate->execute([$it['qty'],$branchId,$it['id'],$it['qty']]);
                if ($stockUpdate->rowCount()!==1) throw new RuntimeException('Stock changed during checkout; retry the sale.');
                $movement->execute([$branchId,$it['id'],-$it['qty'],'SALE-'.$invoice,$user['id']]);
            }
            $result=['sale_id'=>$saleId,'client_uuid'=>$uuid,'invoice_no'=>$invoice,'subtotal'=>$subtotal,'discount'=>(float)$discount,'total'=>$total,'payment_method'=>$payment,'created_at'=>$createdAt];
            $receiptInsert=$pdo->prepare('INSERT INTO sync_receipts (business_id,client_uuid,result_json) VALUES (?,?,?)');
            $receiptInsert->execute([$user['business_id'],$uuid,json_encode($result,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
            $audit=$pdo->prepare('INSERT INTO audit_logs (business_id,user_id,action,entity_type,entity_id,details) VALUES (?,?,?,?,?,?)');
            $audit->execute([$user['business_id'],$user['id'],'sale.created','sale',(string)$saleId,json_encode(['invoice_no'=>$invoice,'total'=>$total,'payment_method'=>$payment],JSON_UNESCAPED_UNICODE)]);
            $pdo->commit();
            respond(201,['ok'=>true,'sale'=>$result]);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($e instanceof PDOException && $e->getCode()==='23000') respond(409,['error'=>'Duplicate sale invoice or synchronization ID.']);
            throw $e;
        }
    }

    if ($action === 'suppliers' && $method === 'GET') {
        $stmt = $pdo->prepare('SELECT s.id,s.name,s.phone,s.email,s.tax_number,s.address,COALESCE(p.total_purchased,0) AS total_purchased,COALESCE(pay.total_paid,0) AS total_paid,COALESCE(p.total_purchased,0)-COALESCE(pay.total_paid,0) AS balance_due FROM suppliers s LEFT JOIN (SELECT supplier_id,SUM(total) total_purchased FROM purchases WHERE business_id=? GROUP BY supplier_id) p ON p.supplier_id=s.id LEFT JOIN (SELECT supplier_id,SUM(amount) total_paid FROM supplier_payments WHERE business_id=? GROUP BY supplier_id) pay ON pay.supplier_id=s.id WHERE s.business_id=? AND s.active=1 ORDER BY s.name LIMIT 1000');
        $stmt->execute([$user['business_id'],$user['business_id'],$user['business_id']]);
        respond(200, ['suppliers'=>$stmt->fetchAll()]);
    }

    if ($action === 'suppliers' && $method === 'POST') {
        if (!in_array($user['role'], ['owner','admin','manager'], true)) respond(403, ['error'=>'You do not have permission to add suppliers.']);
        $input=body();
        $name=trim((string)($input['name'] ?? ''));
        $phone=trim((string)($input['phone'] ?? ''));
        $email=trim((string)($input['email'] ?? ''));
        $taxNo=trim((string)($input['tax_number'] ?? ''));
        $address=trim((string)($input['address'] ?? ''));
        if ($name==='' || mb_strlen($name)>180 || strlen($phone)>40 || strlen($taxNo)>100 || strlen($address)>255 ||
            ($email!=='' && !filter_var($email,FILTER_VALIDATE_EMAIL))) respond(422,['error'=>'Supplier details are invalid.']);
        $stmt=$pdo->prepare('INSERT INTO suppliers (business_id,name,phone,email,tax_number,address) VALUES (?,?,?,?,?,?)');
        $stmt->execute([$user['business_id'],$name,$phone ?: null,$email ?: null,$taxNo ?: null,$address ?: null]);
        respond(201,['ok'=>true,'supplier_id'=>(int)$pdo->lastInsertId()]);
    }

    if ($action === 'purchases' && $method === 'GET') {
        $stmt=$pdo->prepare('SELECT p.id,p.invoice_no,p.purchase_date,p.subtotal,p.tax_amount,p.discount,p.total,s.name AS supplier_name,b.name AS branch_name FROM purchases p JOIN suppliers s ON s.id=p.supplier_id JOIN branches b ON b.id=p.branch_id WHERE p.business_id=? ORDER BY p.purchase_date DESC,p.id DESC LIMIT 500');
        $stmt->execute([$user['business_id']]);
        respond(200,['purchases'=>$stmt->fetchAll()]);
    }

    if ($action === 'purchases' && $method === 'POST') {
        if (!in_array($user['role'], ['owner','admin','manager','accountant'], true)) respond(403,['error'=>'You do not have permission to record purchases.']);
        $input=body();
        $branchId=filter_var($input['branch_id'] ?? null,FILTER_VALIDATE_INT);
        $supplierId=filter_var($input['supplier_id'] ?? null,FILTER_VALIDATE_INT);
        $invoice=trim((string)($input['invoice_no'] ?? ''));
        $date=(string)($input['purchase_date'] ?? date('Y-m-d'));
        $tax=filter_var($input['tax_amount'] ?? 0,FILTER_VALIDATE_FLOAT);
        $discount=filter_var($input['discount'] ?? 0,FILTER_VALIDATE_FLOAT);
        $paid=filter_var($input['paid_amount'] ?? 0,FILTER_VALIDATE_FLOAT);
        $paymentMethod=(string)($input['payment_method'] ?? 'cash');
        $reference=trim((string)($input['payment_reference'] ?? ''));
        $notes=trim((string)($input['notes'] ?? ''));
        $items=$input['items'] ?? null;
        $validDate=DateTimeImmutable::createFromFormat('!Y-m-d',$date);
        if (!$branchId || !$supplierId || $invoice==='' || strlen($invoice)>80 ||
            !$validDate || $validDate->format('Y-m-d')!==$date ||
            $tax===false || $tax<0 || $discount===false || $discount<0 ||
            $paid===false || $paid<0 || !in_array($paymentMethod,['cash','card','bank','qr','other'],true) ||
            strlen($reference)>100 || strlen($notes)>500 || !is_array($items) || count($items)<1 || count($items)>200) {
            respond(422,['error'=>'Purchase details are invalid.']);
        }
        $b=$pdo->prepare('SELECT id FROM branches WHERE id=? AND business_id=? AND active=1');
        $b->execute([$branchId,$user['business_id']]);
        if (!$b->fetch()) respond(404,['error'=>'Branch not found.']);
        $s=$pdo->prepare('SELECT id FROM suppliers WHERE id=? AND business_id=? AND active=1');
        $s->execute([$supplierId,$user['business_id']]);
        if (!$s->fetch()) respond(404,['error'=>'Supplier not found.']);
        $normalized=[]; $subtotal=0.0;
        foreach ($items as $item) {
            if (!is_array($item)) respond(422,['error'=>'Purchase item is invalid.']);
            $pid=filter_var($item['product_id'] ?? null,FILTER_VALIDATE_INT);
            $qty=filter_var($item['quantity'] ?? null,FILTER_VALIDATE_FLOAT);
            $cost=filter_var($item['unit_cost'] ?? null,FILTER_VALIDATE_FLOAT);
            if (!$pid || $qty===false || $cost===false || !is_finite((float)$qty) ||
                $qty<=0 || $qty>100000000 || $cost<0 || $cost>100000000) respond(422,['error'=>'Purchase item quantity or cost is invalid.']);
            $ps=$pdo->prepare('SELECT id,name FROM products WHERE id=? AND business_id=? AND active=1');
            $ps->execute([$pid,$user['business_id']]);
            $product=$ps->fetch();
            if (!$product) respond(404,['error'=>'A purchase product was not found.']);
            $line=round((float)$qty*(float)$cost,2);
            $subtotal=round($subtotal+$line,2);
            $normalized[]=['id'=>$pid,'name'=>$product['name'],'qty'=>(float)$qty,'cost'=>(float)$cost,'line'=>$line];
        }
        $total=round($subtotal+(float)$tax-(float)$discount,2);
        if ($total<0 || (float)$paid>$total) respond(422,['error'=>'Purchase total or paid amount is invalid.']);
        $pdo->beginTransaction();
        try {
            $ins=$pdo->prepare('INSERT INTO purchases (business_id,branch_id,supplier_id,invoice_no,purchase_date,subtotal,tax_amount,discount,total,notes,created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
            $ins->execute([$user['business_id'],$branchId,$supplierId,$invoice,$date,$subtotal,$tax,$discount,$total,$notes ?: null,$user['id']]);
            $purchaseId=(int)$pdo->lastInsertId();
            $itemIns=$pdo->prepare('INSERT INTO purchase_items (purchase_id,product_id,product_name,qty,unit_cost,line_total) VALUES (?,?,?,?,?,?)');
            $stockLock=$pdo->prepare('SELECT qty FROM branch_stock WHERE branch_id=? AND product_id=? FOR UPDATE');
            $stockUpsert=$pdo->prepare('INSERT INTO branch_stock (branch_id,product_id,qty) VALUES (?,?,?) ON DUPLICATE KEY UPDATE qty=VALUES(qty)');
            $movement=$pdo->prepare("INSERT INTO stock_movements (branch_id,product_id,movement_type,qty_change,reference,user_id) VALUES (?,?, 'purchase',?,?,?)");
            foreach ($normalized as $it) {
                $itemIns->execute([$purchaseId,$it['id'],$it['name'],$it['qty'],$it['cost'],$it['line']]);
                $stockLock->execute([$branchId,$it['id']]);
                $current=$stockLock->fetch();
                $newQty=(float)($current['qty'] ?? 0)+$it['qty'];
                $stockUpsert->execute([$branchId,$it['id'],$newQty]);
                $movement->execute([$branchId,$it['id'],$it['qty'],'PUR-'.$invoice,$user['id']]);
            }
            if ((float)$paid>0) {
                $pay=$pdo->prepare('INSERT INTO supplier_payments (business_id,supplier_id,purchase_id,amount,payment_method,reference,paid_at,created_by) VALUES (?,?,?,?,?,?,NOW(),?)');
                $pay->execute([$user['business_id'],$supplierId,$purchaseId,$paid,$paymentMethod,$reference ?: null,$user['id']]);
            }
            $audit=$pdo->prepare('INSERT INTO audit_logs (business_id,user_id,action,entity_type,entity_id,details) VALUES (?,?,?,?,?,?)');
            $audit->execute([$user['business_id'],$user['id'],'purchase.created','purchase',(string)$purchaseId,json_encode(['invoice_no'=>$invoice,'total'=>$total,'paid'=>$paid],JSON_UNESCAPED_UNICODE)]);
            $pdo->commit();
            respond(201,['ok'=>true,'purchase_id'=>$purchaseId,'subtotal'=>$subtotal,'tax_amount'=>(float)$tax,'discount'=>(float)$discount,'total'=>$total,'paid'=>(float)$paid,'balance_due'=>round($total-(float)$paid,2)]);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($e instanceof PDOException && $e->getCode()==='23000') respond(409,['error'=>'This supplier invoice number already exists for this business.']);
            throw $e;
        }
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
