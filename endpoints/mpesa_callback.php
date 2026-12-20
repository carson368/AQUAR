<?php
header("Content-Type: application/json");

require_once __DIR__ . "/database.php";

$callback = json_decode(file_get_contents("php://input"), true);
$stk = $callback['Body']['stkCallback'] ?? null;

if (!$stk) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Invalid callback"]);
    exit;
}

$checkoutId = $stk['CheckoutRequestID'] ?? '';
$merchantId = $stk['MerchantRequestID'] ?? '';
$resultCode = $stk['ResultCode'] ?? null;

if ($checkoutId === '' || $resultCode === null) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Missing payment details"]);
    exit;
}

try {
    $conn->begin_transaction();

    $stmt = $conn->prepare(
        "SELECT id, order_id, amount, mpesa_phone, status, merchant_request_id
         FROM payments
         WHERE checkout_request_id = ?
         LIMIT 1
         FOR UPDATE"
    );

    $stmt->bind_param("s", $checkoutId);
    $stmt->execute();
    $payment = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$payment) {
        $conn->rollback();
        http_response_code(404);
        echo json_encode(["success" => false, "message" => "Payment not found"]);
        exit;
    }

    // Do not process a payment already confirmed as successful.
    if ($payment['status'] === 'success') {
        $conn->commit();
        echo json_encode(["success" => true, "message" => "Payment already processed"]);
        exit;
    }

    // Verify the merchant request reference.
    if (
        !empty($payment['merchant_request_id']) &&
        $payment['merchant_request_id'] !== $merchantId
    ) {
        throw new Exception("Merchant request reference mismatch");
    }

    $status = ((int)$resultCode === 0) ? 'success' : 'failed';
    $receipt = null;

    if ($status === 'success') {
        $items = $stk['CallbackMetadata']['Item'] ?? [];

        $metadata = [];

        foreach ($items as $item) {
            if (isset($item['Name'])) {
                $metadata[$item['Name']] = $item['Value'] ?? null;
            }
        }

        $receipt = $metadata['MpesaReceiptNumber'] ?? null;
        $paidAmount = $metadata['Amount'] ?? null;
        $paidPhone = $metadata['PhoneNumber'] ?? null;

        $expectedPhone = preg_replace('/\D/', '', $payment['mpesa_phone']);

if (preg_match('/^(07|01)\d{8}$/', $expectedPhone)) {
    $expectedPhone = '254' . substr($expectedPhone, 1);
}
        $actualPhone = preg_replace('/\D/', '', (string)$paidPhone);

        if (
            empty($receipt) ||
            $paidAmount === null ||
            (int)$paidAmount !== (int)round($payment['amount']) ||
            $actualPhone !== $expectedPhone
        ) {
            throw new Exception("Payment details do not match the saved order");
        }
    }

    $stmt = $conn->prepare(
        "UPDATE payments
         SET status = ?, mpesa_receipt = ?, merchant_request_id = ?
         WHERE id = ?"
    );

    $stmt->bind_param("sssi", $status, $receipt, $merchantId, $payment['id']);
    $stmt->execute();
    $stmt->close();

    $orderStatus = ($status === 'success') ? 'paid' : 'failed';

    $stmt = $conn->prepare(
        "UPDATE orders SET payment_status = ? WHERE id = ?"
    );

    $stmt->bind_param("si", $orderStatus, $payment['order_id']);
    $stmt->execute();
    $stmt->close();

    $conn->commit();

    echo json_encode([
        "success" => true,
        "message" => "Payment callback processed",
        "payment_status" => $status
    ]);

} catch (Throwable $e) {
    $conn->rollback();

    error_log("M-Pesa callback error: " . $e->getMessage());

    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Callback processing failed"
    ]);
}