<?php
/**
 * Update the Google Sheet IDs for a campaign.
 * Security issue #10058 reported by Muhammad Subhan: https://goautodial.org/issues/10058
 */

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Direct access denied');
}

$apiresults = ['result' => 'error', 'message' => 'Not authorized or campaign not found'];
if (($check_result ?? null) !== 1 || !is_string($goUser ?? null) || $goUser === '' ||
    !is_string($goPass ?? null) || $goPass === '' || !isset($system_settings['pass_hash_enabled'])) {
    return;
}

$account = $astDB->where('user', $goUser)->getOne('vicidial_users', 'user,user_level,user_group,pass,pass_hash');
if (!is_array($account) || ($account['user'] ?? null) !== $goUser ||
    (int) ($account['user_level'] ?? 0) <= 7 || !is_string($account['user_group'] ?? null) || $account['user_group'] === '') {
    return;
}
if ($system_settings['pass_hash_enabled'] > 0) {
    $hash = $account['pass_hash'] ?? '';
    $valid = is_string($hash) && preg_match('/^\$2y\$/', $hash) &&
        (password_verify($goPass, $hash) || hash_equals($hash, $goPass));
} else {
    $password = $account['pass'] ?? '';
    $valid = is_string($password) && $password !== '' && hash_equals($password, $goPass);
}
if (!$valid) {
    return;
}

$campaign_id = $_REQUEST['campaign_id'] ?? null;
$google_sheet_ids = $_REQUEST['google_sheet_ids'] ?? null;
if (!is_string($campaign_id) || $campaign_id === '' || !is_string($google_sheet_ids)) {
    $apiresults = ['result' => 'error', 'message' => 'Invalid campaign or Google Sheet IDs'];
    return;
}

try {
    $group = $goDB->where('user_group', $account['user_group'])
        ->getOne('user_access_group', 'permissions');
    $permissions = is_array($group) && is_string($group['permissions'] ?? null)
        ? json_decode($group['permissions'], true) : null;
    if (($permissions['campaign']['campaign_update'] ?? null) !== 'U') {
        return;
    }

    // Match allowed_campaigns(): ADMIN is unrestricted only when it is not a tenant.
    $restrictGroup = true;
    if (strtoupper($account['user_group']) === 'ADMIN') {
        $tenants = $goDB->where('tenant_id', $account['user_group'])
            ->get('go_multi_tenant', 1, 'tenant_id');
        if (!is_array($tenants) || $goDB->getLastError() !== '') {
            return;
        }
        $restrictGroup = count($tenants) > 0;
    }
    $astDB->where('campaign_id', $campaign_id);
    if ($restrictGroup) {
        $astDB->where('user_group', $account['user_group']);
    }
    $campaign = $astDB->getOne('vicidial_campaigns', 'campaign_id');
    if (!is_array($campaign) || ($campaign['campaign_id'] ?? null) !== $campaign_id) {
        return;
    }
} catch (Throwable $e) {
    return;
}

$goDB->where('campaign_id', $campaign_id);
if (!$goDB->getOne('go_campaigns', 'campaign_id')) {
    return;
}
$goDB->where('campaign_id', $campaign_id);
if (!$goDB->update('go_campaigns', ['google_sheet_ids' => $google_sheet_ids], 1)) {
    $apiresults = ['result' => 'error', 'message' => 'Unable to update campaign Google Sheet IDs'];
    return;
}
$updateQuery = $goDB->getLastQuery();
if ($goDB->getRowCount() === 0) {
    $goDB->where('campaign_id', $campaign_id);
    $current = $goDB->getOne('go_campaigns', 'google_sheet_ids');
    if (!is_array($current) || ($current['google_sheet_ids'] ?? null) !== $google_sheet_ids) {
        $apiresults = ['result' => 'error', 'message' => 'Unable to update campaign Google Sheet IDs'];
        return;
    }
}

log_action($goDB, 'MODIFY', $account['user'], $_SERVER['REMOTE_ADDR'] ?? '',
    "Updated Google Sheets for Campaign ID: $campaign_id", $account['user_group'], $updateQuery);
$apiresults = ['result' => 'success'];
