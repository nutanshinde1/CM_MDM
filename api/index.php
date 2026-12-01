
<?php
declare(strict_types=1);

session_start();
require __DIR__ . '/config.php';

header('Access-Control-Allow-Origin: ' . (getenv('CORS_ORIGIN') ?: 'http://127.0.0.1:5500'));
header('Access-Control-Allow-Credentials: true');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Methods: GET, POST, PATCH, DELETE, OPTIONS');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$pdo = null;

try {
    $pdo = db();
    $method = $_SERVER['REQUEST_METHOD'];
    $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

    $route = preg_replace('#^/api/?#', '', $path);
    $route = preg_replace('#^/cafeteria-management/api/?#', '', $route);
    $segments = array_values(array_filter(explode('/', $route), 'strlen'));

    $body = json_body();
    $rawBody = get_raw_body();

    // --------------------------------------------------
    // CUSTOMER REGISTRATION
    // --------------------------------------------------

    if ($method === 'POST' && $route === 'auth/register') {

        $name = need('name');
        $email = strtolower(need('email'));
        $phone = need('phone');
        $password = need('password');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
            respond(['message' => 'Enter a valid email and password of at least 8 characters'], 400);
        }

        try {
            $stmt = $pdo->prepare(
                "INSERT INTO users(name,email,phone,password_hash,role,status)
                 VALUES(?,?,?,?,'CUSTOMER','ACTIVE')"
            );

            $stmt->execute([
                $name,
                $email,
                $phone,
                password_hash($password, PASSWORD_DEFAULT)
            ]);

        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                respond(['message' => 'Email already registered'], 409);
            }
            throw $e;
        }

        respond([
            'message' => 'Registration successful',
            'email' => $email
        ], 201);
    }

    // --------------------------------------------------
    // CUSTOMER LOGIN
    // --------------------------------------------------

    if ($method === 'POST' && $route === 'auth/login') {

        $stmt = $pdo->prepare(
            "SELECT id,name,email,phone,password_hash,role,status
             FROM users WHERE email=?"
        );

        $stmt->execute([strtolower(need('email'))]);
        $account = $stmt->fetch();

        if (!$account || !password_verify(need('password'), $account['password_hash'])) {
            respond(['message' => 'Invalid email or password'], 401);
        }

        if ($account['status'] !== 'ACTIVE') {
            respond(['message' => 'Account is blocked'], 403);
        }

        session_regenerate_id(true);
        unset($account['password_hash']);

        $_SESSION['user'] = $account;

        respond(['user' => $account]);
    }

    // --------------------------------------------------
    // LOGOUT AND SESSION
    // --------------------------------------------------

    if ($method === 'POST' && $route === 'auth/logout') {
        $_SESSION = [];
        session_destroy();
        respond(['message' => 'Logged out']);
    }

    if ($method === 'GET' && $route === 'auth/me') {
        respond(user());
    }

    // --------------------------------------------------
    // CATEGORIES
    // --------------------------------------------------

    if ($method === 'GET' && $route === 'categories') {

        $stmt = $pdo->query(
            "SELECT id,name,icon,description,status
             FROM categories
             WHERE status='ACTIVE'
             ORDER BY name"
        );

        respond($stmt->fetchAll());
    }

    // --------------------------------------------------
    // FOOD ITEMS
    // --------------------------------------------------

    if ($method === 'GET' && $route === 'food-items') {

        $stmt = $pdo->query(
            "SELECT id,name,category_id AS categoryId,
             price,description,image,popular,status
             FROM food_items
             WHERE status='AVAILABLE'
             ORDER BY id"
        );

        respond($stmt->fetchAll());
    }

    if ($method === 'GET' && preg_match('#^food-items/(\d+)$#', $route, $matches)) {

        $stmt = $pdo->prepare(
            "SELECT id,name,category_id AS categoryId,
             price,description,image,popular,status
             FROM food_items
             WHERE id=? AND status='AVAILABLE'"
        );

        $stmt->execute([(int)$matches[1]]);
        $item = $stmt->fetch();

        if (!$item) {
            respond(['message' => 'Food item not found'], 404);
        }

        respond($item);
    }

    // --------------------------------------------------
    // RAZORPAY CREATE ORDER
    // --------------------------------------------------

    if ($method === 'POST' && $route === 'payments/create-order') {

        $currentUser = user();

        if (!razorpay_configured()) {
            respond([
                'message' => 'Razorpay not configured. Set RAZORPAY_KEY_ID and RAZORPAY_KEY_SECRET.'
            ], 500);
        }

        $items = $body['items'] ?? [];

        if (!is_array($items) || !count($items)) {
            respond(['message' => 'Cart is empty'], 400);
        }

        $pdo->beginTransaction();

        $total = 0.0;
        $orderItems = [];

        foreach ($items as $item) {

            $itemId = (int)($item['id'] ?? 0);
            $qty = (int)($item['qty'] ?? 0);

            if ($itemId < 1 || $qty < 1 || $qty > 20) {
                respond(['message' => 'Invalid item or quantity'], 400);
            }

            $stmt = $pdo->prepare(
                "SELECT id,name,price
                 FROM food_items
                 WHERE id=? AND status='AVAILABLE'
                 FOR UPDATE"
            );

            $stmt->execute([$itemId]);
            $food = $stmt->fetch();

            if (!$food) {
                respond(['message' => 'An item is unavailable'], 409);
            }

            $price = (float)$food['price'];
            $lineTotal = $price * $qty;
            $total += $lineTotal;

            $orderItems[] = [
                'id' => $food['id'],
                'name' => $food['name'],
                'price' => $price,
                'qty' => $qty,
                'line_total' => round($lineTotal, 2)
            ];
        }

        $total = round($total, 2);
        $orderRef = 'CAF-' . strtoupper(bin2hex(random_bytes(4)));

        $stmt = $pdo->prepare(
            "INSERT INTO orders
            (order_ref,user_id,customer_name,phone,email,total,currency,
            payment_method,payment_status,status,pickup,notes)
            VALUES(?,?,?,?,?,?,'INR',?,'INITIATED','AWAITING_PAYMENT',?,?)"
        );

        $stmt->execute([
            $orderRef,
            (int)$currentUser['id'],
            trim((string)($body['customerName'] ?? $currentUser['name'])),
            trim((string)($body['phone'] ?? $currentUser['phone'])),
            $currentUser['email'],
            $total,
            trim((string)($body['paymentMethod'] ?? 'RAZORPAY')),
            trim((string)($body['pickup'] ?? 'As soon as possible')),
            trim((string)($body['notes'] ?? ''))
        ]);

        $orderId = (int)$pdo->lastInsertId();

        $stmt = $pdo->prepare(
            'INSERT INTO order_items
            (order_id,food_item_id,item_name,unit_price,quantity,line_total)
            VALUES(?,?,?,?,?,?)'
        );

        foreach ($orderItems as $item) {
            $stmt->execute([
                $orderId,
                $item['id'],
                $item['name'],
                $item['price'],
                $item['qty'],
                $item['line_total']
            ]);
        }

        $stmt = $pdo->prepare(
            "INSERT INTO payments(order_id,amount,currency,method,status)
             VALUES(?,?,'INR','RAZORPAY','INITIATED')"
        );

        $stmt->execute([$orderId, $total]);

        $amountPaise = (int)round($total * 100);

        $stmt = $pdo->prepare(
            "SELECT razorpay_order_id FROM payments WHERE order_id=?"
        );

        $stmt->execute([$orderId]);
        $payment = $stmt->fetch();

        if ($payment && !empty($payment['razorpay_order_id'])) {

            $razorpayOrderId = $payment['razorpay_order_id'];

        } else {

            $razorpayResponse = razorpay_api_call('POST', 'orders', [
                'amount' => $amountPaise,
                'currency' => 'INR',
                'receipt' => $orderRef,
                'notes' => [
                    'order_ref' => $orderRef,
                    'user_id' => (string)$currentUser['id']
                ]
            ]);

            $razorpayOrderId = $razorpayResponse['id'] ?? '';

            if ($razorpayOrderId === '') {
                throw new RuntimeException('Unable to create Razorpay order');
            }

            $pdo->prepare(
                "UPDATE payments SET razorpay_order_id=? WHERE order_id=?"
            )->execute([$razorpayOrderId, $orderId]);

            $pdo->prepare(
                "UPDATE orders SET razorpay_order_id=? WHERE id=?"
            )->execute([$razorpayOrderId, $orderId]);
        }

        $pdo->commit();

        respond([
            'orderRef' => $orderRef,
            'orderId' => $orderId,
            'razorpayOrderId' => $razorpayOrderId,
            'amount' => $total,
            'amountPaise' => $amountPaise,
            'currency' => 'INR',
            'keyId' => get_razorpay_key_id(),
            'items' => $orderItems
        ], 201);
    }

    // --------------------------------------------------
    // RAZORPAY PAYMENT VERIFICATION
    // --------------------------------------------------

    if ($method === 'POST' && $route === 'payments/verify') {

        $currentUser = user();

        $orderRef = trim((string)($body['orderRef'] ?? $body['order_ref'] ?? ''));
        $razorpayOrderId = trim((string)($body['razorpay_order_id'] ?? $body['razorpayOrderId'] ?? ''));
        $paymentId = trim((string)($body['razorpay_payment_id'] ?? $body['razorpayPaymentId'] ?? ''));
        $signature = trim((string)($body['razorpay_signature'] ?? $body['razorpaySignature'] ?? ''));

        if ($orderRef === '' || $razorpayOrderId === '' || $paymentId === '' || $signature === '') {
            respond(['message' => 'Missing payment verification details'], 400);
        }

        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            "SELECT o.id,o.user_id,o.order_ref,o.total,o.currency,
             o.payment_status,o.status,o.razorpay_order_id,
             p.id AS payment_id,p.status AS pstatus,
             p.razorpay_order_id AS p_rzp
             FROM orders o
             JOIN payments p ON p.order_id=o.id
             WHERE o.order_ref=?
             FOR UPDATE"
        );

        $stmt->execute([$orderRef]);
        $order = $stmt->fetch();

        if (!$order || (int)$order['user_id'] !== (int)$currentUser['id']) {
            $pdo->rollBack();
            respond(['message' => 'Order not found'], 404);
        }

        if ($order['razorpay_order_id'] && $order['razorpay_order_id'] !== $razorpayOrderId) {
            $pdo->rollBack();
            respond(['message' => 'Razorpay order mismatch'], 400);
        }

        if ($order['p_rzp'] && $order['p_rzp'] !== $razorpayOrderId) {
            $pdo->rollBack();
            respond(['message' => 'Razorpay order mismatch'], 400);
        }

        if ($order['payment_status'] === 'PAID' &&
            $order['status'] !== 'AWAITING_PAYMENT' &&
            $order['status'] !== 'CANCELLED') {

            $pdo->commit();

            $stmt = $pdo->prepare(
                "SELECT order_ref AS id,total,payment_method AS paymentMethod,
                 payment_status AS paymentStatus,status,created_at AS date
                 FROM orders WHERE order_ref=?"
            );

            $stmt->execute([$orderRef]);
            $result = $stmt->fetch();

            $stmt = $pdo->prepare(
                "SELECT item_name AS name,unit_price AS price,
                 quantity AS qty,line_total AS lineTotal
                 FROM order_items WHERE order_id=?"
            );

            $stmt->execute([(int)$order['id']]);
            $result['items'] = $stmt->fetchAll();

            respond(['success' => true, 'order' => $result]);
        }

        if (!verify_razorpay_signature($razorpayOrderId, $paymentId, $signature)) {
            $pdo->rollBack();
            respond(['message' => 'Invalid payment signature'], 400);
        }

        try {

            $paymentDetails = razorpay_api_call('GET', 'payments/' . $paymentId);

            if (($paymentDetails['status'] ?? '') !== 'captured' &&
                ($paymentDetails['status'] ?? '') !== 'authorized') {

                $pdo->rollBack();
                respond(['message' => 'Payment not successful'], 400);
            }

            $actualAmount = (int)($paymentDetails['amount'] ?? 0);
            $expectedAmount = (int)round(((float)$order['total']) * 100);

            if ($actualAmount !== $expectedAmount) {
                $pdo->rollBack();
                respond(['message' => 'Payment amount mismatch'], 400);
            }

            if (($paymentDetails['currency'] ?? 'INR') !== 'INR') {
                $pdo->rollBack();
                respond(['message' => 'Invalid currency'], 400);
            }

        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        $pdo->prepare(
            "UPDATE payments
             SET razorpay_order_id=?,razorpay_payment_id=?,
             status='PAID',verified_at=NOW()
             WHERE order_id=?"
        )->execute([$razorpayOrderId, $paymentId, (int)$order['id']]);

        $pdo->prepare(
            "UPDATE orders
             SET razorpay_order_id=?,razorpay_payment_id=?,
             payment_status='PAID',status='CONFIRMED',
             payment_verified_at=NOW()
             WHERE id=?"
        )->execute([$razorpayOrderId, $paymentId, (int)$order['id']]);

        $pdo->commit();

        $stmt = $pdo->prepare(
            "SELECT order_ref AS id,total,payment_method AS paymentMethod,
             payment_status AS paymentStatus,status,created_at AS date
             FROM orders WHERE order_ref=?"
        );

        $stmt->execute([$orderRef]);
        $result = $stmt->fetch();

        $stmt = $pdo->prepare(
            "SELECT item_name AS name,unit_price AS price,
             quantity AS qty,line_total AS lineTotal
             FROM order_items WHERE order_id=?"
        );

        $stmt->execute([(int)$order['id']]);
        $result['items'] = $stmt->fetchAll();

        respond(['success' => true, 'order' => $result]);
    }

    // --------------------------------------------------
    // RAZORPAY WEBHOOK
    // --------------------------------------------------

    if ($method === 'POST' && $route === 'payments/webhook') {

        $webhookSignature = $_SERVER['HTTP_X_RAZORPAY_SIGNATURE']
            ?? ($_SERVER['HTTP_X_RAZORPAY_SIGNATURE '] ?? '');

        if ($webhookSignature === '') {
            foreach (getallheaders() as $headerName => $headerValue) {
                if (strtolower($headerName) === 'x-razorpay-signature') {
                    $webhookSignature = $headerValue;
                    break;
                }
            }
        }

        if ($webhookSignature === '' ||
            !verify_razorpay_webhook_signature($rawBody, $webhookSignature)) {

            http_response_code(400);
            echo json_encode(['message' => 'Invalid webhook signature']);
            exit;
        }

        $payload = json_decode($rawBody, true);

        if (!is_array($payload)) {
            http_response_code(400);
            echo json_encode(['message' => 'Invalid payload']);
            exit;
        }

        $pdo->beginTransaction();

        try {

            $eventPayload = $payload['payload'] ?? [];
            $paymentEntity = $eventPayload['payment']['entity'] ?? [];

            if (isset($paymentEntity['id'])) {

                $paymentId = $paymentEntity['id'];
                $razorpayOrderId = $paymentEntity['order_id'] ?? '';

                $stmt = $pdo->prepare(
                    "SELECT o.id,o.order_ref,o.user_id,o.payment_status
                     FROM orders o
                     JOIN payments p ON p.order_id=o.id
                     WHERE p.razorpay_order_id=? OR o.razorpay_order_id=?
                     FOR UPDATE"
                );

                $stmt->execute([$razorpayOrderId, $razorpayOrderId]);
                $order = $stmt->fetch();

                if ($order && $order['payment_status'] !== 'PAID') {

                    $paymentStatus = $paymentEntity['status'] ?? '';

                    if ($paymentStatus === 'captured') {

                        $pdo->prepare(
                            "UPDATE payments
                             SET razorpay_payment_id=COALESCE(razorpay_payment_id,?),
                             status='PAID',verified_at=COALESCE(verified_at,NOW())
                             WHERE order_id=?"
                        )->execute([$paymentId, (int)$order['id']]);

                        $pdo->prepare(
                            "UPDATE orders
                             SET razorpay_payment_id=COALESCE(razorpay_payment_id,?),
                             payment_status='PAID',
                             status=CASE WHEN status='AWAITING_PAYMENT'
                             THEN 'CONFIRMED' ELSE status END,
                             payment_verified_at=COALESCE(payment_verified_at,NOW())
                             WHERE id=?"
                        )->execute([$paymentId, (int)$order['id']]);

                    } elseif ($paymentStatus === 'failed') {

                        $pdo->prepare(
                            "UPDATE payments
                             SET razorpay_payment_id=COALESCE(razorpay_payment_id,?),
                             status='FAILED'
                             WHERE order_id=?"
                        )->execute([$paymentId, (int)$order['id']]);

                        $pdo->prepare(
                            "UPDATE orders SET payment_status='FAILED'
                             WHERE id=? AND payment_status NOT IN ('PAID')"
                        )->execute([(int)$order['id']]);
                    }
                }
            }

            $pdo->commit();

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        http_response_code(200);
        echo json_encode(['status' => 'ok']);
        exit;
    }

    // --------------------------------------------------
    // REGULAR ORDERS (UPI / MANUAL PAYMENT)
    // --------------------------------------------------

    if ($method === 'POST' && $route === 'orders') {

        $currentUser = user();
        $items = $body['items'] ?? [];

        if (!is_array($items) || !count($items)) {
            respond(['message' => 'Cart is empty'], 400);
        }

        $pdo->beginTransaction();

        $total = 0;
        $orderItems = [];

        foreach ($items as $item) {

            $itemId = (int)($item['id'] ?? 0);
            $qty = (int)($item['qty'] ?? 0);

            if ($itemId < 1 || $qty < 1 || $qty > 20) {
                respond(['message' => 'Invalid item or quantity'], 400);
            }

            $stmt = $pdo->prepare(
                "SELECT id,name,price FROM food_items
                 WHERE id=? AND status='AVAILABLE'
                 FOR UPDATE"
            );

            $stmt->execute([$itemId]);
            $food = $stmt->fetch();

            if (!$food) {
                respond(['message' => 'An item is unavailable'], 409);
            }

            $price = (float)$food['price'];
            $total += round($price * $qty, 2);

            $orderItems[] = [
                'id' => $food['id'],
                'name' => $food['name'],
                'price' => $price,
                'qty' => $qty
            ];
        }

        $orderRef = 'CAF-' . strtoupper(bin2hex(random_bytes(4)));

        $stmt = $pdo->prepare(
            "INSERT INTO orders
            (order_ref,user_id,customer_name,phone,email,total,
            payment_method,payment_status,status,pickup,notes)
            VALUES(?,?,?,?,?,?,?,'INITIATED','AWAITING_PAYMENT',?,?)"
        );

        $stmt->execute([
            $orderRef,
            $currentUser['id'],
            trim((string)($body['customerName'] ?? $currentUser['name'])),
            trim((string)($body['phone'] ?? $currentUser['phone'])),
            $currentUser['email'],
            $total,
            trim((string)($body['paymentMethod'] ?? 'UPI')),
            trim((string)($body['pickup'] ?? 'As soon as possible')),
            trim((string)($body['notes'] ?? ''))
        ]);

        $orderId = (int)$pdo->lastInsertId();

        $stmt = $pdo->prepare(
            "INSERT INTO order_items
            (order_id,food_item_id,item_name,unit_price,quantity,line_total)
            VALUES(?,?,?,?,?,?)"
        );

        foreach ($orderItems as $item) {
            $stmt->execute([
                $orderId,
                $item['id'],
                $item['name'],
                $item['price'],
                $item['qty'],
                round($item['price'] * $item['qty'], 2)
            ]);
        }

        $paymentMethod = $body['paymentMethod'] ?? 'UPI';

        $stmt = $pdo->prepare(
            "INSERT INTO payments(order_id,amount,method,status)
             VALUES(?,?,?,'INITIATED')"
        );

        $stmt->execute([$orderId, $total, $paymentMethod]);

        $pdo->commit();

        respond([
            'id' => $orderId,
            'orderRef' => $orderRef,
            'total' => number_format($total, 2, '.', ''),
            'paymentStatus' => 'INITIATED',
            'status' => 'AWAITING_PAYMENT',
            'items' => $orderItems,
            'upiId' => getenv('CAFETERIA_UPI_ID') ?: 'configure-merchant@upi'
        ], 201);
    }

    // --------------------------------------------------
    // PAYMENT CLAIM
    // --------------------------------------------------

    if ($method === 'POST' &&
        preg_match('#^payments/([A-Z0-9-]+)/claim$#', $route, $matches)) {

        $currentUser = user();
        $transactionReference = need('transactionReference');

        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            "SELECT o.id,o.user_id,o.status
             FROM orders o WHERE o.order_ref=? FOR UPDATE"
        );

        $stmt->execute([$matches[1]]);
        $order = $stmt->fetch();

        if (!$order || (int)$order['user_id'] !== (int)$currentUser['id']) {
            respond(['message' => 'Order not found'], 404);
        }

        if ($order['status'] !== 'AWAITING_PAYMENT') {
            respond(['message' => 'Order is not awaiting payment'], 409);
        }

        $stmt = $pdo->prepare(
            "UPDATE payments
             SET transaction_reference=?,status='PENDING_VERIFICATION',
             claimed_at=NOW()
             WHERE order_id=? AND status='INITIATED'"
        );

        $stmt->execute([$transactionReference, $order['id']]);

        if (!$stmt->rowCount()) {
            respond(['message' => 'Payment claim already submitted'], 409);
        }

        $pdo->prepare(
            "UPDATE orders
             SET payment_status='PENDING_VERIFICATION',
             status='PAYMENT_REVIEW'
             WHERE id=?"
        )->execute([$order['id']]);

        $pdo->commit();

        respond([
            'orderRef' => $matches[1],
            'paymentStatus' => 'PENDING_VERIFICATION',
            'orderStatus' => 'PAYMENT_REVIEW',
            'message' => 'Awaiting independent admin verification'
        ]);
    }

    // --------------------------------------------------
    // CUSTOMER ORDER HISTORY
    // --------------------------------------------------

    if ($method === 'GET' && $route === 'orders/my') {

        $currentUser = user();

        $stmt = $pdo->prepare(
            "SELECT order_ref AS id,total,
             payment_method AS paymentMethod,
             payment_status AS paymentStatus,status,
             created_at AS date
             FROM orders WHERE user_id=? ORDER BY id DESC"
        );

        $stmt->execute([$currentUser['id']]);

        respond($stmt->fetchAll());
    }

    // --------------------------------------------------
    // SINGLE ORDER DETAILS
    // --------------------------------------------------

    if ($method === 'GET' &&
        preg_match('#^orders/([A-Z0-9-]+)$#', $route, $matches)) {

        $currentUser = user();

        $stmt = $pdo->prepare(
            "SELECT * FROM orders WHERE order_ref=?"
        );

        $stmt->execute([$matches[1]]);
        $order = $stmt->fetch();

        if (!$order) {
            respond(['message' => 'Order not found'], 404);
        }

        if ((int)$order['user_id'] !== (int)$currentUser['id'] &&
            $currentUser['role'] !== 'ADMIN') {
            respond(['message' => 'Not your order'], 403);
        }

        $stmt = $pdo->prepare(
            "SELECT item_name AS name,unit_price AS price,
             quantity AS qty,line_total AS lineTotal
             FROM order_items WHERE order_id=?"
        );

        $stmt->execute([$order['id']]);
        $order['items'] = $stmt->fetchAll();

        respond($order);
    }

    // --------------------------------------------------
    // ADMIN PENDING PAYMENTS
    // --------------------------------------------------

    if ($method === 'GET' && $route === 'admin/payments/pending') {

        admin();

        $stmt = $pdo->query(
            "SELECT p.id,
             p.transaction_reference AS transactionReference,
             p.amount,p.method,p.claimed_at AS submittedAt,
             o.order_ref AS orderRef,
             o.customer_name AS customerName
             FROM payments p
             JOIN orders o ON o.id=p.order_id
             WHERE p.status='PENDING_VERIFICATION'
             ORDER BY p.claimed_at"
        );

        respond($stmt->fetchAll());
    }

    // --------------------------------------------------
    // ADMIN PAYMENT APPROVAL / REJECTION
    // --------------------------------------------------

    if ($method === 'POST' &&
        preg_match('#^admin/payments/(\d+)/decision$#', $route, $matches)) {

        $adminUser = admin();
        $action = strtoupper(need('action'));
        $reason = trim((string)($body['reason'] ?? ''));

        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            "SELECT p.*,o.id AS oid
             FROM payments p
             JOIN orders o ON o.id=p.order_id
             WHERE p.id=? FOR UPDATE"
        );

        $stmt->execute([(int)$matches[1]]);
        $payment = $stmt->fetch();

        if (!$payment || $payment['status'] !== 'PENDING_VERIFICATION') {
            respond(['message' => 'Payment not pending review'], 409);
        }

        if ($action === 'APPROVE') {

            $pdo->prepare(
                "UPDATE payments
                 SET status='PAID',verified_by=?,verified_at=NOW()
                 WHERE id=?"
            )->execute([$adminUser['id'], $payment['id']]);

            $pdo->prepare(
                "UPDATE orders SET payment_status='PAID',
                 status='CONFIRMED' WHERE id=?"
            )->execute([$payment['oid']]);

        } elseif ($action === 'REJECT') {

            if ($reason === '') {
                respond(['message' => 'Rejection reason is required'], 400);
            }

            $pdo->prepare(
                "UPDATE payments
                 SET status='REJECTED',verified_by=?,
                 verified_at=NOW(),rejection_reason=?
                 WHERE id=?"
            )->execute([$adminUser['id'], $reason, $payment['id']]);

            $pdo->prepare(
                "UPDATE orders
                 SET payment_status='REJECTED',status='CANCELLED'
                 WHERE id=?"
            )->execute([$payment['oid']]);

        } else {
            respond(['message' => 'Action must be APPROVE or REJECT'], 400);
        }

        audit(
            $adminUser,
            $payment,
            $action,
            'PAYMENT',
            (int)$payment['id'],
            $reason
        );

        $pdo->commit();

        respond(['message' => 'Payment decision saved']);
    }

    // --------------------------------------------------
    // ADMIN ALL ORDERS
    // --------------------------------------------------

    if ($method === 'GET' && $route === 'admin/orders') {

        admin();

        $stmt = $pdo->query(
            "SELECT order_ref AS id,customer_name AS customerName,
             total,payment_status AS paymentStatus,status,
             created_at AS date
             FROM orders ORDER BY id DESC"
        );

        respond($stmt->fetchAll());
    }

    // --------------------------------------------------
    // ADMIN ORDER STATUS UPDATE
    // --------------------------------------------------

    if ($method === 'PATCH' &&
        preg_match('#^admin/orders/([A-Z0-9-]+)/status$#', $route, $matches)) {

        $adminUser = admin();
        $newStatus = strtoupper(need('status'));

        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            "SELECT id,payment_status,status
             FROM orders WHERE order_ref=? FOR UPDATE"
        );

        $stmt->execute([$matches[1]]);
        $order = $stmt->fetch();

        if (!$order) {
            respond(['message' => 'Order not found'], 404);
        }

        if ($order['payment_status'] !== 'PAID') {
            respond(['message' => 'Unpaid orders cannot enter preparation'], 409);
        }

        $allowedTransitions = [
            'CONFIRMED' => ['PREPARING', 'CANCELLED'],
            'PREPARING' => ['READY'],
            'READY' => ['COMPLETED']
        ];

        if (!in_array($newStatus, $allowedTransitions[$order['status']] ?? [], true)) {
            respond(['message' => 'Invalid status transition'], 409);
        }

        $pdo->prepare(
            "UPDATE orders SET status=? WHERE id=?"
        )->execute([$newStatus, $order['id']]);

        audit(
            $adminUser,
            $order,
            'STATUS_CHANGE',
            'ORDER',
            (int)$order['id'],
            $newStatus
        );

        $pdo->commit();

        respond([
            'id' => $matches[1],
            'status' => $newStatus
        ]);
    }

    // --------------------------------------------------
    // ADMIN DASHBOARD
    // --------------------------------------------------

    if ($method === 'GET' && $route === 'admin/dashboard') {

        admin();

        respond([
            'totalOrders' => (int)$pdo->query(
                'SELECT COUNT(*) FROM orders'
            )->fetchColumn(),

            'totalCustomers' => (int)$pdo->query(
                "SELECT COUNT(*) FROM users WHERE role='CUSTOMER'"
            )->fetchColumn(),

            'foodItems' => (int)$pdo->query(
                'SELECT COUNT(*) FROM food_items'
            )->fetchColumn(),

            'pendingVerifications' => (int)$pdo->query(
                "SELECT COUNT(*) FROM payments WHERE status='PENDING_VERIFICATION'"
            )->fetchColumn(),

            'revenue' => (float)$pdo->query(
                "SELECT COALESCE(SUM(amount),0)
                 FROM payments WHERE status='PAID'"
            )->fetchColumn()
        ]);
    }

    // --------------------------------------------------
    // CUSTOMER FEEDBACK
    // --------------------------------------------------

    if ($method === 'POST' && $route === 'feedback') {

        $currentUser = user();
        $rating = (int)($body['rating'] ?? 0);

        if ($rating < 1 || $rating > 5) {
            respond(['message' => 'Rating must be 1-5'], 400);
        }

        $stmt = $pdo->prepare(
            "INSERT INTO feedback(user_id,rating,message)
             VALUES(?,?,?)"
        );

        $stmt->execute([
            $currentUser['id'],
            $rating,
            trim((string)($body['message'] ?? ''))
        ]);

        respond(['message' => 'Feedback submitted'], 201);
    }

    // --------------------------------------------------
    // UNKNOWN ENDPOINT
    // --------------------------------------------------

    respond(['message' => 'Endpoint not found'], 404);

} catch (Throwable $e) {

    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log((string)$e);

    respond(['message' => 'Server error'], 500);
}
