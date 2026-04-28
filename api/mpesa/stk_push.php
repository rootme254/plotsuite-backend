<?php
// =============================================================
// POST /api/mpesa/stk_push.php
// Initiates an M-Pesa STK Push to the buyer's phone
// Body: { "reservation_id": 1, "phone": "0712345678", "amount": 50000 }
// =============================================================

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../middleware/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error('Method not allowed', 405);

required_fields(['reservation_id', 'phone', 'amount']);
$b = body();

$reservationId = (int) $b['reservation_id'];
$phone         = trim($b['phone']);
$amount        = (int) $b['amount'];

// ---- Load tenant M-Pesa config ----------------------------
$tenant = db()->prepare(
    'SELECT mpesa_shortcode, mpesa_passkey, mpesa_env
     FROM tenants WHERE id = ? AND is_active = 1'
);
$tenant->execute([$TENANT_ID]);
$tenant = $tenant->fetch();

if (!$tenant['mpesa_shortcode'] || !$tenant['mpesa_passkey']) {
    json_error('M-Pesa not configured for this tenant. Add shortcode and passkey in tenant settings.', 422);
}

// ---- Verify reservation -----------------------------------
$res = db()->prepare(
    'SELECT r.*, pl.plot_number, l.name AS buyer_name
     FROM reservations r
     JOIN plots pl ON pl.id = r.plot_id
     JOIN leads l  ON l.id  = r.lead_id
     WHERE r.id = ? AND r.tenant_id = ?'
);
$res->execute([$reservationId, $TENANT_ID]);
$reservation = $res->fetch();
if (!$reservation)                   json_error('Reservation not found', 404);
if ($reservation['status'] !== 'active') json_error('Reservation is not active', 422);

// ---- Normalise phone to 254 format ------------------------
$phone = preg_replace('/\D/', '', $phone);
if (str_starts_with($phone, '0'))  $phone = '254' . substr($phone, 1);
if (str_starts_with($phone, '+'))  $phone = substr($phone, 1);
if (!str_starts_with($phone, '254')) $phone = '254' . $phone;

// ---- Get OAuth token from Daraja --------------------------
$isProduction  = $tenant['mpesa_env'] === 'production';
$baseUrl       = $isProduction
    ? 'https://api.safaricom.co.ke'
    : 'https://sandbox.safaricom.co.ke';

$ch = curl_init("$baseUrl/oauth/v1/generate?grant_type=client_credentials");
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_USERPWD        => MPESA_CONSUMER_KEY . ':' . MPESA_CONSUMER_SECRET,
    CURLOPT_TIMEOUT        => 15,
]);
$tokenResponse = json_decode(curl_exec($ch), true);
curl_close($ch);

if (empty($tokenResponse['access_token'])) {
    json_error('Failed to get M-Pesa token. Check consumer key/secret in constants.php', 502);
}

$accessToken = $tokenResponse['access_token'];

// ---- Build STK Push request -------------------------------
$shortcode  = $tenant['mpesa_shortcode'];
$passkey    = $tenant['mpesa_passkey'];
$timestamp  = date('YmdHis');
$password   = base64_encode($shortcode . $passkey . $timestamp);
$callbackUrl = MPESA_CALLBACK_URL;

$stkPayload = [
    'BusinessShortCode' => $shortcode,
    'Password'          => $password,
    'Timestamp'         => $timestamp,
    'TransactionType'   => 'CustomerPayBillOnline',
    'Amount'            => $amount,
    'PartyA'            => $phone,
    'PartyB'            => $shortcode,
    'PhoneNumber'       => $phone,
    'CallBackURL'       => $callbackUrl,
    'AccountReference'  => 'Plot-' . $reservation['plot_number'],
    'TransactionDesc'   => 'Payment for plot ' . $reservation['plot_number'],
];

$ch = curl_init("$baseUrl/mpesa/stkpush/v1/processrequest");
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => json_encode($stkPayload),
    CURLOPT_HTTPHEADER     => [
        'Authorization: Bearer ' . $accessToken,
        'Content-Type: application/json',
    ],
    CURLOPT_TIMEOUT => 30,
]);
$stkResponse  = json_decode(curl_exec($ch), true);
$httpStatus   = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($httpStatus !== 200 || ($stkResponse['ResponseCode'] ?? '1') !== '0') {
    json_error('STK Push failed: ' . ($stkResponse['errorMessage'] ?? json_encode($stkResponse)), 502);
}

// ---- Store pending callback record ------------------------
db()->prepare(
    'INSERT INTO mpesa_callbacks
     (tenant_id, checkout_request_id, merchant_request_id, result_code, result_desc,
      amount, phone, raw_payload)
     VALUES (?, ?, ?, -1, "pending", ?, ?, ?)'
)->execute([
    $TENANT_ID,
    $stkResponse['CheckoutRequestID'],
    $stkResponse['MerchantRequestID'],
    $amount,
    $phone,
    json_encode($stkResponse),
]);

log_activity($TENANT_ID, $USER_ID, 'mpesa.stk_pushed', 'reservation', $reservationId,
    "STK Push of KES $amount sent to $phone for plot {$reservation['plot_number']}");

json_success([
    'checkout_request_id' => $stkResponse['CheckoutRequestID'],
    'message'             => 'STK Push sent. Waiting for customer to enter PIN.',
], 'STK Push initiated');
