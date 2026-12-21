<?php
/**
 * @file goGetLeadsOfList.php
 * @copyright Copyright (C) GOautodial Inc.
 * @license AGPL-3.0-or-later
 */

// Security report by Muhammad Subhan.
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Direct access denied');
}

$account = null;
if (($check_result ?? 0) === 1 && is_string($goUser ?? null) && $goUser !== '' &&
    is_string($goPass ?? null) && $goPass !== '' && isset($astDB)) {
    $astDB->where('user', $goUser);
    $account = $astDB->getOne('vicidial_users', 'user,user_level,user_group,pass,pass_hash');
}
$authenticated = false;
if (is_array($account) && ($account['user'] ?? null) === $goUser &&
    is_array($system_settings ?? null) && isset($system_settings['pass_hash_enabled'])) {
    if ($system_settings['pass_hash_enabled'] > 0) {
        $hash = $account['pass_hash'] ?? '';
        $authenticated = is_string($hash) && preg_match('/^\$2y\$/', $hash) &&
            (password_verify($goPass, $hash) || hash_equals($hash, $goPass));
    } else {
        $password = $account['pass'] ?? '';
        $authenticated = is_string($password) && $password !== '' && hash_equals($password, $goPass);
    }
}
$group = $account['user_group'] ?? '';
if (!$authenticated || (int) ($account['user_level'] ?? 0) <= 7 || !is_string($group) || $group === '') {
    $apiresults = ['code' => '10001', 'result' => error_handle('10001')];
    return;
}
$listId = $_REQUEST['goListId'] ?? null;
if ((!is_string($listId) && !is_int($listId)) || !preg_match('/^[0-9]+$/D', (string) $listId)) {
    $apiresults = ['result' => 'error', 'message' => 'Invalid list ID'];
    return;
}

// Join ownership in the lead query so a list reassignment cannot bypass the check.
$astDB->join('vicidial_lists lists', 'lists.list_id = leads.list_id', 'INNER');
$astDB->where('leads.list_id', (string) $listId);
$astDB->where('lists.user_group', $group);
$rows = $astDB->get('vicidial_list leads', null, 'leads.phone_number');
if (!is_array($rows)) {
    $apiresults = ['result' => 'error', 'message' => 'Unable to retrieve leads'];
    return;
}
$apiresults = ['result' => 'success', 'data' => $rows];
