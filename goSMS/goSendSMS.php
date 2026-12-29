<?php
/**
 * Send SMS through the API dispatcher.
 * Security issue #10034 reported by Muhammad Subhan: https://goautodial.org/issues/10034
 */

$apiresults = ['result' => 'error', 'error_message' => 'SMS request failed'];

// The dispatcher authenticates $goUser before including this handler.
if (empty($_SERVER['SCRIPT_FILENAME']) ||
    realpath($_SERVER['SCRIPT_FILENAME']) !== realpath(__DIR__ . '/goAPI.php') ||
    ($smsDispatcherAuthenticated ?? false) !== true ||
    ($check_result ?? 0) !== 1 || !isset($astDB, $goDB) ||
    !isset($goUser) || !is_string($goUser) || $goUser === '') {
    http_response_code(403);
    return;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    return;
}

try {
    $account = $astDB->where('user', $goUser)
        ->where('active', 'Y')
        ->where('vdc_agent_api_access', '1')
        ->getOne('vicidial_users', 'user_id,user,api_allowed_functions');
    if (!is_array($account) || !isset($account['user_id'], $account['user'], $account['api_allowed_functions']) ||
        (string) $account['user_id'] === '' || (string) $account['user_id'] === '0' ||
        $account['user'] !== $goUser || !is_string($account['api_allowed_functions']) ||
        !in_array('goSendSMS', preg_split('/\s+/', trim($account['api_allowed_functions'])), true)) {
        http_response_code(403);
        return;
    }

    $shortcode = getenv('GO_SMS_SHORTCODE');
    $clientId = getenv('GO_SMS_CLIENT_ID');
    $secret = getenv('GO_SMS_SECRET_KEY');
    $phone = $_POST['phone_number'] ?? null;
    $message = $_POST['message'] ?? null;
    if (!is_string($shortcode) || !preg_match('/\A[0-9]{1,20}\z/', $shortcode) ||
        !is_string($clientId) || trim($clientId) === '' || !is_string($secret) || trim($secret) === '') {
        http_response_code(503);
        return;
    }
    if (!is_string($phone) || !preg_match('/\A\+?[0-9]{1,15}\z/', $phone) ||
        !is_string($message) || trim($message) === '' || strlen($message) > 1600 ||
        !preg_match('//u', $message) || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $message)) {
        http_response_code(400);
        return;
    }

    $messageId = '';
    for ($i = 0; $i < 32; $i++) {
        $messageId .= random_int(0, 9);
    }
    $body = [
        'message_type' => 'SEND',
        'mobile_number' => $phone,
        'shortcode' => $shortcode,
        'message_id' => $messageId,
        'message' => $message,
        'client_id' => $clientId,
        'secret_key' => $secret,
    ];
    $ch = curl_init('https://post.chikka.com/smsapi/request');
    if ($ch === false) {
        http_response_code(502);
        return;
    }
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($body, '', '&', PHP_QUERY_RFC3986),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30,
    ]);
    $response = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($response === false || $status < 200 || $status >= 300 ||
        !preg_match('/\b200\b/', $response) || !preg_match('/\bACCEPTED\b/', $response)) {
        http_response_code(502);
        return;
    }

    $inserted = $goDB->insert('go_sms', [
        'message_type' => 'SEND',
        'mobile_number' => $phone,
        'shortcode' => $shortcode,
        'message_id' => $messageId,
        'message' => urlencode($message),
        'created' => date('Y-m-d H:i:s'),
        'status' => 1,
        'is_deleted' => 0,
        'user_id' => $account['user_id'],
    ]);
    if (!$inserted) {
        // The provider accepted the message; a retry could send it twice.
        $apiresults['error_message'] = 'SMS accepted but could not be recorded';
        http_response_code(500);
        return;
    }
    $apiresults = ['result' => 'success'];
} catch (Throwable $e) {
    http_response_code(500);
}
