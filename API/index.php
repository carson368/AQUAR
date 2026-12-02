<?php
/**
 * AQUAR Fresh API — single entry point:  API/index.php?route=...
 *
 *  GET  products                         (public)
 *  POST orders                           (logged-in customer)
 *  GET  my-orders                        (logged-in customer)
 *  POST mpesa/stkpush/{order_number}     (logged-in customer)  -- not connected yet
 *  GET  admin/dashboard-stats            (admin)
 *  GET  admin/orders                     (admin)
 *  PUT  admin/orders/{id}/status         (admin)
 *  GET  delivery/orders                  (delivery or admin)
 *  PUT  delivery/orders/{id}/status      (delivery or admin)
 */

ini_set('display_errors', '0');   // never let PHP warnings corrupt the JSON; errors go to the Apache error log
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *"); // dev only; restrict in production
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Access-Control-Allow-Methods: GET, POST, PUT, OPTIONS");

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . "/../endpoints/database.php";   // gives us $conn (aquafresh_db)

const ORDER_STATUSES = ['Pending', 'Confirmed', 'Preparing', 'Out for Delivery', 'Delivered', 'Cancelled'];

// ---------------------------------------------------------------- helpers

function respond(int $code, array $body): void {
    http_response_code($code);
    echo json_encode($body);
    exit;
}

// The pages read either .message or .error, so send both
function fail(int $code, string $message): void {
    respond($code, ["success" => false, "message" => $message, "error" => $message]);
}

function bearerToken(): ?string {
    $h = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($h === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $name => $value) {
            if (strtolower($name) === 'authorization') { $h = $value; break; }
        }
    }
    return preg_match('/^Bearer\s+(\S+)$/i', trim($h), $m) ? $m[1] : null;
}

function authenticate(mysqli $conn, array $roles = []): array {
    $token = bearerToken();
    if (!$token) fail(401, "Please log in to continue.");

    $hash = hash('sha256', $token);
    $now  = date('Y-m-d H:i:s');   // same clock login.php used when it wrote expires_at

    $stmt = $conn->prepare(
        "SELECT u.id, u.fullname, u.email, u.number, u.role
           FROM auth_tokens t JOIN users u ON u.id = t.user_id
          WHERE t.token_hash = ? AND t.expires_at > ? LIMIT 1"
    );
    $stmt->bind_param("ss", $hash, $now);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$user) fail(401, "Your session has expired. Please log in again.");
    if ($roles && !in_array($user['role'], $roles, true)) fail(403, "You do not have access to this.");

    $user['id'] = (int)$user['id'];
    return $user;
}

function inTransaction(mysqli $conn, callable $fn) {
    mysqli_report(MYSQLI_REPORT_STRICT);   // throw exceptions inside the transaction so we can roll back
    $conn->begin_transaction();
    try {
        $result = $fn();
        $conn->commit();
        return $result;
    } catch (Throwable $e) {
        $conn->rollback();
        error_log("AQUAR API error: " . $e->getMessage());
        fail(500, "Something went wrong on the server. Please try again.");
    }
}

// Column names/values below match what the pages already read
const ORDER_SELECT =
    "SELECT o.id, o.order_number, u.fullname AS customer_name,
            COALESCE(NULLIF(o.contact_number, ''), u.number) AS phone,
            o.delivery_address AS address, o.total,
            IF(o.payment_method = 'mpesa', 'M-Pesa', 'Cash') AS payment_method,
            CONCAT(UCASE(LEFT(o.payment_status, 1)), SUBSTRING(o.payment_status, 2)) AS payment_status,
            o.status, o.created_at
       FROM orders o JOIN users u ON u.id = o.user_id";

function fetchOrders(mysqli $conn, string $where = "", string $types = "", array $params = []): array {
    $sql  = ORDER_SELECT . ($where !== "" ? " WHERE $where" : "") . " ORDER BY o.id DESC";
    $stmt = $conn->prepare($sql);
    if ($params) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    foreach ($rows as &$r) {
        $r['id']    = (int)$r['id'];
        $r['total'] = (float)$r['total'];
    }
    unset($r);
    return $rows;
}

/** Change an order's status and keep the history + payment records in step. */
function changeOrderStatus(mysqli $conn, int $orderId, string $status, array $user, array $onlyFrom = []): void {
    $stmt = $conn->prepare("SELECT status, payment_method FROM orders WHERE id = ?");
    $stmt->bind_param("i", $orderId);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$order) fail(404, "Order not found.");
    if ($onlyFrom && !in_array($order['status'], $onlyFrom, true)) {
        fail(409, "This order is not available for delivery updates.");
    }

    inTransaction($conn, function () use ($conn, $orderId, $status, $user, $order) {
        $assign = ($user['role'] === 'delivery') ? $user['id'] : null;

        $stmt = $conn->prepare("UPDATE orders SET status = ?, delivery_user_id = COALESCE(?, delivery_user_id) WHERE id = ?");
        $stmt->bind_param("sii", $status, $assign, $orderId);
        $stmt->execute();
        $stmt->close();

        $stmt = $conn->prepare("INSERT INTO order_status_history (order_id, status, changed_by) VALUES (?, ?, ?)");
        $stmt->bind_param("isi", $orderId, $status, $user['id']);
        $stmt->execute();
        $stmt->close();

        // Cash is collected when the water is handed over
        if ($status === 'Delivered' && $order['payment_method'] === 'cash') {
            $conn->query("UPDATE orders   SET payment_status = 'paid'    WHERE id = $orderId");
            $conn->query("UPDATE payments SET status         = 'success' WHERE order_id = $orderId AND method = 'cash'");
        }
    });
}

// ---------------------------------------------------------------- routing

$route  = trim($_GET['route'] ?? '', '/');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$body   = json_decode(file_get_contents("php://input"), true);
if (!is_array($body)) $body = [];

// ---- GET products (public)
if ($method === 'GET' && $route === 'products') {
    $res = $conn->query("SELECT id, name, size_label AS size, description, tag, price, image
                           FROM products WHERE is_active = 1 ORDER BY id");
    if (!$res) fail(500, "Could not load products.");
    $rows = $res->fetch_all(MYSQLI_ASSOC);
    foreach ($rows as &$r) { $r['id'] = (int)$r['id']; $r['price'] = (float)$r['price']; }
    unset($r);
    respond(200, $rows);
}

// ---- POST orders
if ($method === 'POST' && $route === 'orders') {
    $user = authenticate($conn);

    $items      = $body['items'] ?? [];
    $address    = trim($body['address'] ?? '');
    $mpesaPhone = trim($body['mpesa_phone'] ?? '');
    $methodDb   = ['M-Pesa' => 'mpesa', 'Cash' => 'cash'][$body['payment_method'] ?? ''] ?? null;

    if (!is_array($items) || !$items)  fail(400, "Your cart is empty.");
    if ($address === '')               fail(400, "Delivery address is required.");
    if (!$methodDb)                    fail(400, "Please choose M-Pesa or Cash.");
    if ($methodDb === 'mpesa' && !preg_match('/^(07|01)\d{8}$/', $mpesaPhone)) {
        fail(400, "Enter a valid M-Pesa phone number, e.g. 0712345678.");
    }

    // Merge duplicate lines
    $qty = [];
    foreach ($items as $it) {
        $pid = (int)($it['product_id'] ?? 0);
        $q   = (int)($it['quantity'] ?? 0);
        if ($pid <= 0 || $q <= 0 || $q > 100) fail(400, "Invalid item in your cart.");
        $qty[$pid] = ($qty[$pid] ?? 0) + $q;
    }

    // Prices always come from the database, never from the browser
    $ids = array_keys($qty);
    $ph  = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $conn->prepare("SELECT id, price FROM products WHERE is_active = 1 AND id IN ($ph)");
    $stmt->bind_param(str_repeat('i', count($ids)), ...$ids);
    $stmt->execute();
    $prices = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) $prices[(int)$r['id']] = (float)$r['price'];
    $stmt->close();

    if (count($prices) !== count($ids)) fail(400, "One of the products in your cart is no longer available.");

    $total = 0.0;
    foreach ($qty as $pid => $q) $total += $prices[$pid] * $q;

    $contact = $user['number'] !== '' ? $user['number'] : $mpesaPhone;
    $payPhone = $methodDb === 'mpesa' ? $mpesaPhone : null;

    $orderNumber = inTransaction($conn, function () use ($conn, $user, $address, $contact, $methodDb, $payPhone, $total, $qty, $prices) {
        $stmt = $conn->prepare(
            "INSERT INTO orders (user_id, delivery_address, contact_number, payment_method, payment_status, status, total)
             VALUES (?, ?, ?, ?, 'unpaid', 'Pending', ?)"
        );
        $stmt->bind_param("isssd", $user['id'], $address, $contact, $methodDb, $total);
        $stmt->execute();
        $orderId = $conn->insert_id;
        $stmt->close();

        $number = sprintf('AQ-%04d', 1000 + $orderId);
        $stmt = $conn->prepare("UPDATE orders SET order_number = ? WHERE id = ?");
        $stmt->bind_param("si", $number, $orderId);
        $stmt->execute();
        $stmt->close();

        $stmt = $conn->prepare("INSERT INTO order_items (order_id, product_id, quantity, unit_price) VALUES (?, ?, ?, ?)");
        foreach ($qty as $pid => $q) {
            $price = $prices[$pid];
            $stmt->bind_param("iiid", $orderId, $pid, $q, $price);
            $stmt->execute();
        }
        $stmt->close();

        $stmt = $conn->prepare("INSERT INTO order_status_history (order_id, status, changed_by) VALUES (?, 'Pending', ?)");
        $stmt->bind_param("ii", $orderId, $user['id']);
        $stmt->execute();
        $stmt->close();

        $stmt = $conn->prepare("INSERT INTO payments (order_id, method, amount, mpesa_phone, status) VALUES (?, ?, ?, ?, 'pending')");
        $stmt->bind_param("isds", $orderId, $methodDb, $total, $payPhone);
        $stmt->execute();
        $stmt->close();

        return $number;
    });

    respond(201, [
        "success" => true,
        "message" => "Order placed.",
        "order_number" => $orderNumber,
        "total" => $total
    ]);
}

// ---- GET my-orders
if ($method === 'GET' && $route === 'my-orders') {
    $user = authenticate($conn);
    respond(200, fetchOrders($conn, "o.user_id = ?", "i", [$user['id']]));
}

// ---- POST mpesa/stkpush/{order_number}
// ---- POST mpesa/stkpush/{order_number}

// ---- POST mpesa/stkpush/{order_number}
if ($method === 'POST' && preg_match('#^mpesa/stkpush/([A-Za-z0-9-]+)$#', $route, $m)) {

    $user = authenticate($conn);

    // Find the customer's order
    $stmt = $conn->prepare(
        "SELECT id, total FROM orders WHERE order_number = ? AND user_id = ? AND payment_method = 'mpesa'"
    );
    $stmt->bind_param("si", $m[1], $user['id']);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$order) {
        fail(404, "M-Pesa order not found.");
    }

    // Find the pending M-Pesa payment
    $stmt = $conn->prepare(
        "SELECT id, mpesa_phone, amount, status FROM payments
         WHERE order_id = ? AND method = 'mpesa'
         ORDER BY id DESC LIMIT 1"
    );
    $stmt->bind_param("i", $order['id']);
    $stmt->execute();
    $payment = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$payment) {
        fail(404, "Payment record not found.");
    }

    if ($payment['status'] === 'success') {
        fail(409, "This order has already been paid.");
    }

    if (empty($payment['mpesa_phone'])) {
        fail(400, "M-Pesa phone number is missing.");
    }

    if ((float)$payment['amount'] <= 0) {
        fail(400, "Invalid payment amount.");
    }

    // Load the M-Pesa functions
    require_once __DIR__ . '/../endpoints/mpesa.php';

    try {

        // Send STK Push to the customer's phone
        $result = sendMpesaSTKPush(
            $payment['mpesa_phone'],
            $payment['amount'],
            $m[1]
        );

        // Check Safaricom's response
        if (!isset($result['ResponseCode']) || (string)$result['ResponseCode'] !== '0') {
            fail(502, $result['errorMessage'] ?? "Safaricom could not initiate the payment.");
        }

        $checkoutId = $result['CheckoutRequestID'] ?? '';
        $merchantId = $result['MerchantRequestID'] ?? '';

        if ($checkoutId === '' || $merchantId === '') {
            fail(502, "Safaricom returned incomplete payment details.");
        }

        // Save the Safaricom request references
        $stmt = $conn->prepare(
            "UPDATE payments
             SET checkout_request_id = ?, merchant_request_id = ?
             WHERE id = ?"
        );

        $stmt->bind_param("ssi", $checkoutId, $merchantId, $payment['id']);
        $stmt->execute();
        $stmt->close();

        // Respond to the frontend
        http_response_code(200);
        echo json_encode([
            "success" => true,
            "message" => "M-Pesa STK Push sent. Please enter your M-Pesa PIN on your phone.",
            "order_number" => $m[1],
            "checkout_request_id" => $checkoutId
        ]);
        exit;

    } catch (Throwable $e) {
        error_log("M-Pesa STK Push error: " . $e->getMessage());
        fail(500, "Unable to initiate M-Pesa payment. Please try again.");
    }
}

// ---- admin/*
if ($method === 'GET' && $route === 'admin/dashboard-stats') {
    authenticate($conn, ['admin']);
    $row = $conn->query(
        "SELECT COUNT(*) AS total_orders,
                COALESCE(SUM(CASE WHEN status = 'Delivered' THEN total END), 0) AS completed_sales,
                COALESCE(SUM(status NOT IN ('Delivered', 'Cancelled')), 0) AS active_orders,
                COALESCE(SUM(status = 'Delivered'), 0) AS delivered_orders
           FROM orders"
    )->fetch_assoc();
    respond(200, [
        "total_orders"     => (int)$row['total_orders'],
        "completed_sales"  => (float)$row['completed_sales'],
        "active_orders"    => (int)$row['active_orders'],
        "delivered_orders" => (int)$row['delivered_orders']
    ]);
}

if ($method === 'GET' && $route === 'admin/orders') {
    authenticate($conn, ['admin']);
    respond(200, fetchOrders($conn));
}

if ($method === 'PUT' && preg_match('#^admin/orders/(\d+)/status$#', $route, $m)) {
    $user   = authenticate($conn, ['admin']);
    $status = $body['status'] ?? '';
    if (!in_array($status, ORDER_STATUSES, true)) fail(400, "Invalid status.");
    changeOrderStatus($conn, (int)$m[1], $status, $user);
    respond(200, ["success" => true, "message" => "Order status updated."]);
}

// ---- delivery/*
if ($method === 'GET' && $route === 'delivery/orders') {
    authenticate($conn, ['delivery', 'admin']);
    respond(200, fetchOrders($conn, "o.status IN ('Confirmed', 'Preparing', 'Out for Delivery')"));
}

if ($method === 'PUT' && preg_match('#^delivery/orders/(\d+)/status$#', $route, $m)) {
    $user   = authenticate($conn, ['delivery', 'admin']);
    $status = $body['status'] ?? '';
    if (!in_array($status, ['Out for Delivery', 'Delivered'], true)) fail(400, "Invalid status.");
    changeOrderStatus($conn, (int)$m[1], $status, $user, ['Confirmed', 'Preparing', 'Out for Delivery']);
    respond(200, ["success" => true, "message" => "Delivery status updated."]);
}

fail(404, "Unknown API route.");