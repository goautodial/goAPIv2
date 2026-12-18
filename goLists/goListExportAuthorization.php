<?php
// Shared authorization for list exports (issue #10091).
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Direct access denied');
}

$account = null;
if (($check_result ?? 0) === 1 && is_string($goUser ?? null) && $goUser !== '' && is_string($goPass ?? null) && $goPass !== '' && isset($astDB)) {
    $account = $astDB->where('user', $goUser)->getOne('vicidial_users', 'user,user_level,user_group,pass,pass_hash');
}
$authenticated = false;
if (is_array($account) && ($account['user'] ?? null) === $goUser && isset($system_settings['pass_hash_enabled'])) {
    if ($system_settings['pass_hash_enabled'] > 0) {
        $hash = $account['pass_hash'] ?? '';
        $authenticated = is_string($hash) && preg_match('/^\$2y\$/', $hash) && (password_verify($goPass, $hash) || hash_equals($hash, $goPass));
    } else {
        $password = $account['pass'] ?? '';
        $authenticated = is_string($password) && $password !== '' && hash_equals($password, $goPass);
    }
}
$group = $account['user_group'] ?? '';
if (!$authenticated || (int) ($account['user_level'] ?? 0) <= 7 || !is_string($group) || $group === '') {
    $apiresults = ['code' => '10001', 'result' => error_handle('10001')];
    return false;
}
$list_id = $_REQUEST['list_id'] ?? null;
if ((!is_string($list_id) && !is_int($list_id)) || !preg_match('/^[0-9]+$/D', (string) $list_id)) {
    $apiresults = ['code' => '10107', 'result' => error_handle('10107')];
    return false;
}
$list_id = (string) $list_id;
$list = $astDB->where('list_id', $list_id)->where('user_group', $group)->getOne('vicidial_lists', 'list_id');
if (!$list) {
    $apiresults = ['result' => 'Error: List does not exist or access denied.'];
    return false;
}
return true;
