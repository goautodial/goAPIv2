<?php
declare(strict_types=1);

/*
 * Inbound SMS reply handler. Security issue #10034 reported by Muhammad Subhan: https://goautodial.org/issues/10034
 * Chikka callback authentication is not specified in this repository. Enable
 * the shared-token mode only when the provider or a trusted, authenticated
 * gateway can deliver X-GoSMS-Callback-Token over HTTPS. This is a local
 * integration contract, not a claim of Chikka signature support.
 */

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
ini_set('display_errors', '0');

function smsResponse(int $status, string $message): void
{
    http_response_code($status);
    echo $message;
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    smsResponse(405, 'Method not allowed');
}

$token = getenv('GO_SMS_CALLBACK_TOKEN');
$providedToken = $_SERVER['HTTP_X_GOSMS_CALLBACK_TOKEN'] ?? '';
if (getenv('GO_SMS_CALLBACK_TOKEN_ENABLED') !== '1' || !is_string($token)
    || strlen($token) < 32 || !is_string($providedToken)
    || !hash_equals($token, $providedToken)) {
    smsResponse(403, 'Forbidden');
}

$clientId = getenv('GO_SMS_CLIENT_ID');
$secretKey = getenv('GO_SMS_SECRET_KEY');
$shortcode = getenv('GO_SMS_SHORTCODE');
if (!is_string($clientId) || trim($clientId) === '' || !is_string($secretKey)
    || trim($secretKey) === '' || !is_string($shortcode)
    || !preg_match('/\A[0-9]{1,20}\z/', $shortcode)) {
    smsResponse(503, 'Service unavailable');
}

$type = $_POST['message_type'] ?? null;
$mobile = $_POST['mobile_number'] ?? null;
$requestId = $_POST['request_id'] ?? null;
if (!is_string($type) || strtoupper($type) !== 'INCOMING'
    || !is_string($mobile) || !preg_match('/\A\+?[0-9]{7,15}\z/', $mobile)
    || !is_string($requestId) || $requestId === '' || strlen($requestId) > 128
    || preg_match('/[\x00-\x1f\x7f]/', $requestId)) {
    smsResponse(400, 'Invalid request');
}

$messageId = '';
for ($i = 0; $i < 32; $i++) {
    $messageId .= (string) random_int(0, 9);
}
$body = http_build_query([
    'message_type' => 'REPLY',
    'mobile_number' => $mobile,
    'shortcode' => $shortcode,
    'request_id' => $requestId,
    'message_id' => $messageId,
    'message' => 'We have received your text message. This is a reply message from GoAutoDial Inc.',
    'client_id' => $clientId,
    'secret_key' => $secretKey,
], '', '&', PHP_QUERY_RFC3986);

if (!function_exists('curl_init')) {
    smsResponse(503, 'Service unavailable');
}
$ch = curl_init('https://post.chikka.com/smsapi/request');
if ($ch === false) {
    smsResponse(502, 'Reply unavailable');
}
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $body,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_TIMEOUT => 15,
    CURLOPT_FOLLOWLOCATION => false,
]);
$response = curl_exec($ch);
$status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
if ($response === false || $status < 200 || $status >= 300) {
    smsResponse(502, 'Reply unavailable');
}
smsResponse(200, 'Accepted');
