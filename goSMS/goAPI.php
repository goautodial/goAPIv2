<?php
/**
 * SMS API dispatcher.
 * Security issue #10034 reported by Muhammad Subhan.
 * Copyright (C) GOautodial Inc. Licensed under AGPL-3.0-or-later.
 */

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('POST required');
}

$userResponseType = $_POST['responsetype'] ?? 'xml';
if (!in_array($userResponseType, ['json', 'xml', ''], true)) {
    http_response_code(400);
    exit('result=error;message=This API function only accepts XML or JSON value on responsetype;');
}

require_once __DIR__ . '/../goDBasterisk.php';
require_once __DIR__ . '/../goDBgoautodial.php';
require_once __DIR__ . '/../goFunctions.php';

$goAction = $_POST['goAction'] ?? '';
$goUser = $_POST['goUser'] ?? '';
$goPass = $_POST['log_pass'] ?? ($_POST['goPass'] ?? '');
$check_result = 0;

if (is_string($goUser) && $goUser !== '' && is_string($goPass) && $goPass !== '') {
    $system_settings = $astDB->getOne('system_settings', 'pass_hash_enabled,pass_cost,pass_key');
    $astDB->where('user', $goUser);
    $account = $astDB->getOne('vicidial_users', 'pass,pass_hash');
    if (is_array($account) && is_array($system_settings) && isset($system_settings['pass_hash_enabled'])) {
        if ($system_settings['pass_hash_enabled'] > 0) {
            $hash = $account['pass_hash'] ?? '';
            $check_result = is_string($hash) && preg_match('/^\$2y\$/', $hash)
                && (password_verify($goPass, $hash) || hash_equals($hash, $goPass));
        } else {
            $stored = $account['pass'] ?? '';
            $check_result = is_string($stored) && $stored !== '' && hash_equals($stored, $goPass);
        }
    }
}

$check_result = $check_result ? 1 : 0;

if (!$check_result) {
    http_response_code(401);
    $apiresults = ['result' => 'error', 'message' => 'Invalid Username/Password'];
} elseif ($goAction !== 'goSendSMS') {
    http_response_code(400);
    $apiresults = ['result' => 'error', 'message' => 'Command Not Found'];
} else {
    $smsDispatcherAuthenticated = true;
    include __DIR__ . '/goSendSMS.php';
    unset($smsDispatcherAuthenticated);
}

if ($userResponseType === 'json') {
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($apiresults);
} elseif ($userResponseType === 'xml' || $userResponseType === '') {
    header('Content-Type: application/xml; charset=UTF-8');
    echo '<?xml version="1.0" encoding="UTF-8"?><goautodialapi version="4.0"><action>';
    echo htmlspecialchars(is_string($goAction) ? $goAction : '', ENT_XML1 | ENT_QUOTES, 'UTF-8');
    echo '</action>';
    apiXMLOutput($apiresults);
    echo '</goautodialapi>';
}
