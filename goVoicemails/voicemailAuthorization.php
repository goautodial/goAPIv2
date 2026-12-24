<?php
// Issue #10046 reported by Muhammad Subhan: https://goautodial.org/issues/10046
function voicemailAuthorizedGroup($astDB, $goDB, $goUser, $checkResult, $permission)
{
    if ($checkResult !== 1 || !is_string($goUser) || $goUser === '') {
        return false;
    }
    $astDB->where('user', $goUser);
    $user = $astDB->getOne('vicidial_users', 'user,user_level,user_group,active');
    if (!is_array($user) || ($user['user'] ?? null) !== $goUser ||
        (string) ($user['user_level'] ?? '') !== '9' || ($user['active'] ?? '') !== 'Y' ||
        !is_string($user['user_group'] ?? null) || $user['user_group'] === '') {
        return false;
    }
    // null represents a verified global administrator; false means denied.
    if (strtoupper($user['user_group']) === 'ADMIN') {
        try {
            $goDB->where('tenant_id', $user['user_group']);
            $tenants = $goDB->get('go_multi_tenant', 1, 'tenant_id');
            if (is_array($tenants) && count($tenants) === 0 && $goDB->getLastError() === '') {
                return null;
            }
        } catch (Throwable $e) {
            // An indeterminate tenant lookup must never grant global access.
        }
    }
    $goDB->where('user_group', $user['user_group']);
    $access = $goDB->getOne('user_access_group', 'permissions');
    $permissions = json_decode((string) ($access['permissions'] ?? ''), true);
    $required = [
        'voicemail_read' => 'R',
        'voicemail_create' => 'C',
        'voicemail_update' => 'U',
        'voicemail_delete' => 'D',
    ][$permission] ?? null;
    if ($required === null || ($permissions['voicemail'][$permission] ?? null) !== $required) {
        return false;
    }
    return $user['user_group'];
}

function voicemailScope($astDB, $group)
{
    if ($group !== null) {
        $astDB->where('(user_group = ? OR user_group = ?)', [$group, '---ALL---']);
    }
}
