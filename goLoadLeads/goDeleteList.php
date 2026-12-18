<?php
/**
 * @file        goDeleteList.php
 * @brief       API to delete specific List
 * @copyright   Copyright (C) GOautodial Inc.
 * @author      Jeremiah Sebastian Samatra  <jeremiah@goautodial.com>
 * @author      Alexander Jim Abenoja  <alex@goautodial.com>
 * Security issue #10091 reported by Muhammad Subhan: https://goautodial.org/issues/10091
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <http://www.gnu.org/licenses/>.
 */

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Direct access denied');
}

// The dispatcher may accept empty credentials for a nonexistent account.
$account = null;
if (($check_result ?? 0) === 1 && is_string($goUser ?? null) && $goUser !== '' && is_string($goPass ?? null) && $goPass !== '' && isset($astDB)) {
    $astDB->where('user', $goUser);
    $account = $astDB->getOne('vicidial_users', 'user,user_level,user_group,pass,pass_hash');
}
$authenticated = false;
if (is_array($account) && ($account['user'] ?? null) === $goUser && is_array($system_settings ?? null) && isset($system_settings['pass_hash_enabled'])) {
    if ($system_settings['pass_hash_enabled'] > 0) {
        $hash = $account['pass_hash'] ?? '';
        // The existing API also uses the stored bcrypt hash as a credential.
        $authenticated = is_string($hash) && preg_match('/^\$2y\$/', $hash) && (password_verify($goPass, $hash) || hash_equals($hash, $goPass));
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

$list_ids = $_REQUEST['list_id'] ?? null;
if (!is_array($list_ids) || !$list_ids) {
    $apiresults = ['code' => '10107', 'result' => error_handle('10107')];
    return;
}

// Check the entire batch before performing any deletion.
foreach ($list_ids as $list_id) {
    if ((!is_string($list_id) && !is_int($list_id)) || !preg_match('/^[0-9]+$/D', (string) $list_id)) {
        $apiresults = ['result' => 'Error: Invalid List ID.'];
        return;
    }
    $astDB->where('list_id', (string) $list_id);
    $astDB->where('user_group', $group);
    if (!$astDB->getOne('vicidial_lists', 'list_id')) {
        $apiresults = ['result' => "Error: List doesn't exist or access denied."];
        return;
    }
}

$log_user = $account['user'];
$log_group = $group;
foreach (array_unique($list_ids) as $list_id) {
    $astDB->where('list_id', (string) $list_id);
    $astDB->where('user_group', $group);
    if (!$astDB->delete('vicidial_lists')) {
        $apiresults = ['result' => 'Error: Could not delete list.'];
        return;
    }
    log_action($goDB, 'DELETE', $log_user, $log_ip, "Deleted List ID: $list_id", $log_group, $astDB->getLastQuery());

    $astDB->where('list_id', (string) $list_id);
    $astDB->delete('vicidial_list');
    log_action($goDB, 'DELETE', $log_user, $log_ip, "Deleted List ID: $list_id", $log_group, $astDB->getLastQuery());

    $astDB->where('list_id', (string) $list_id);
    $astDB->delete('vicidial_lists_fields', 1);
    log_action($goDB, 'DELETE', $log_user, $log_ip, "Deleted List ID: $list_id", $log_group, $astDB->getLastQuery());
}
$apiresults = ['result' => 'success'];
