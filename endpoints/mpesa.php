<?php

// Load M-Pesa credentials
$config = require __DIR__ . "/mpesa_config.php";

/**
 * Generate Safaricom Daraja access token
 */
function getMpesaAccessToken()
{
    global $config;

    $credentials = base64_encode(
        $config['consumer_key'] . ":" . $config['consumer_secret']
    );

    $url = "https://sandbox.safaricom.co.ke/oauth/v1/generate?grant_type=client_credentials";

    $ch = curl_init($url);

    curl_setopt_array($ch, [
        CURLOPT_HTTPHEADER => [
            "Authorization: Basic " . $credentials
        ],
        CURLOPT_RETURNTRANSFER => true
    ]);

    $response = curl_exec($ch);

    if ($response === false) {
        throw new Exception("M-Pesa token error: " . curl_error($ch));
    }

    $result = json_decode($response, true);
    curl_close($ch);

    if (empty($result['access_token'])) {
        throw new Exception("Could not obtain M-Pesa access token.");
    }

    return $result['access_token'];
}

/**
 * Send M-Pesa STK Push
 */
function sendMpesaSTKPush($phone, $amount, $orderNumber)
{
    global $config;

    $accessToken = getMpesaAccessToken();

    // Convert phone number to 254 format
    $phone = preg_replace('/\D/', '', $phone);

    if (preg_match('/^(07|01)\d{8}$/', $phone)) {
        $phone = "254" . substr($phone, 1);
    }

    $timestamp = date("YmdHis");

    $password = base64_encode(
        $config['shortcode'] .
        $config['passkey'] .
        $timestamp
    );

    $callbackUrl = "https://moonscape-elude-radar.ngrok-free.dev/AQUAR-master/AQUAR/endpoints/mpesa_callback.php";

    $payload = [
        "BusinessShortCode" => $config['shortcode'],
        "Password" => $password,
        "Timestamp" => $timestamp,
        "TransactionType" => "CustomerPayBillOnline",
        "Amount" => (int) round($amount),
        "PartyA" => $phone,
        "PartyB" => $config['shortcode'],
        "PhoneNumber" => $phone,
        "CallBackURL" => $callbackUrl,
        "AccountReference" => $orderNumber,
        "TransactionDesc" => "AQUAR Fresh Order"
    ];

    $url = "https://sandbox.safaricom.co.ke/mpesa/stkpush/v1/processrequest";

    $ch = curl_init($url);

    curl_setopt_array($ch, [
        CURLOPT_HTTPHEADER => [
            "Authorization: Bearer " . $accessToken,
            "Content-Type: application/json"
        ],
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_RETURNTRANSFER => true
    ]);

    $response = curl_exec($ch);

    if ($response === false) {
        throw new Exception("STK Push error: " . curl_error($ch));
    }

    $result = json_decode($response, true);
curl_close($ch);

file_put_contents(
    __DIR__ . "/stk_response_log.txt",
    print_r($result, true)
);

return $result;
}