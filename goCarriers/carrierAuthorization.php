<?php
// Issue #10043 reported by Muhammad Subhan: https://goautodial.org/issues/10043
function carrierAuthorization($astDB, $goDB, $goUser, $checkResult)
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
    $group = $user['user_group'];
    if (strtoupper($group) === 'ADMIN') {
        try {
            $goDB->where('tenant_id', $group);
            $tenants = $goDB->get('go_multi_tenant', 1, 'tenant_id');
            if (is_array($tenants) && count($tenants) === 0 && $goDB->getLastError() === '') {
                return ['group' => null, 'update' => true];
            }
        } catch (Throwable $e) {
            return false;
        }
    }
    $goDB->where('user_group', $group);
    $access = $goDB->getOne('user_access_group', 'permissions');
    $permissions = json_decode((string) ($access['permissions'] ?? ''), true);
    if (($permissions['carriers']['carriers_read'] ?? null) !== 'R') {
        return false;
    }
    return ['group' => $group, 'update' => ($permissions['carriers']['carriers_update'] ?? null) === 'U'];
}

function carrierScope($astDB, $group)
{
    if ($group !== null) {
        $astDB->where('user_group', [$group, '---ALL---'], 'IN');
    }
}
