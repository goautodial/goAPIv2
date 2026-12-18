<?php
// Resource authorization for issue #10091. The dispatcher supplies credentials,
// but its session/log identity is not an authenticated tenant identity.
function authorizeLeadResource($astDB, $goUser, $goPass, $checkResult, $settings, $leadId) {
    if ($checkResult !== 1 || !is_string($goUser) || $goUser === '' || !is_string($goPass) || $goPass === '' || !is_array($settings) || !isset($settings['pass_hash_enabled'])) {
        return false;
    }
    $account = $astDB->where('user', $goUser)->getOne('vicidial_users', 'user,user_level,user_group,pass,pass_hash');
    if (!is_array($account) || ($account['user'] ?? null) !== $goUser || (int) ($account['user_level'] ?? 0) <= 7 || !is_string($account['user_group'] ?? null) || $account['user_group'] === '') {
        return false;
    }
    if ($settings['pass_hash_enabled'] > 0) {
        $hash = $account['pass_hash'] ?? '';
        $valid = is_string($hash) && preg_match('/^\$2y\$/', $hash) && (password_verify($goPass, $hash) || hash_equals($hash, $goPass));
    } else {
        $password = $account['pass'] ?? '';
        $valid = is_string($password) && $password !== '' && hash_equals($password, $goPass);
    }
    if (!$valid) {
        return false;
    }
    if ((!is_string($leadId) && !is_int($leadId)) || !preg_match('/^[0-9]+$/D', (string) $leadId)) {
        return false;
    }
    $lead = $astDB->where('lead_id', (string) $leadId)->getOne('vicidial_list', 'lead_id,list_id');
    if (!is_array($lead) || !isset($lead['list_id'])) {
        return false;
    }
    $list = $astDB->where('list_id', $lead['list_id'])->where('user_group', $account['user_group'])->getOne('vicidial_lists', 'list_id');
    if (!$list) {
        return false;
    }
    return ['user' => $account['user'], 'group' => $account['user_group'], 'level' => (int) $account['user_level'], 'list_id' => $lead['list_id']];
}
