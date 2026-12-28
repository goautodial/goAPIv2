<?php
 /**
 * @file 		goActionSettings.php
 * @brief 		API for Settings
 * @copyright 	Copyright (C) GOautodial Inc.
 * @author		Jericho James Milo  <james@goautodial.com>
 * @author     	Chris Lomuntad  <chris@goautodial.com>
 *
 * @par <b>License</b>:
 *  This program is free software: you can redistribute it and/or modify
 *  it under the terms of the GNU Affero General Public License as published by
 *  the Free Software Foundation, either version 3 of the License, or
 *  (at your option) any later version.
 *
 *  This program is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU Affero General Public License for more details.
 *
 *  You should have received a copy of the GNU Affero General Public License
 *  along with this program.  If not, see <http://www.gnu.org/licenses/>.
*/

// Security issue reported by Muhammad Subhan.
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(403);
    exit;
}

if (($check_result ?? 0) !== 1 || !isset($astDB, $goDB) ||
    !is_string($goUser ?? null) || $goUser === '') {
    $apiresults = ['result' => 'error', 'msg' => 'Authentication required.'];
    return;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    $apiresults = ['result' => 'error', 'msg' => 'POST is required.'];
    return;
}

try {
    $actor = $astDB->where('user', $goUser)->getOne('vicidial_users', 'user,user_group,user_level,active');
    if (!is_array($actor) || ($actor['user'] ?? null) !== $goUser ||
        ($actor['user_group'] ?? null) !== 'ADMIN' || (string) ($actor['user_level'] ?? '') !== '9' ||
        ($actor['active'] ?? null) !== 'Y') {
        $apiresults = ['result' => 'error', 'msg' => 'Access denied.'];
        return;
    }

    $tenants = $goDB->where('tenant_id', $actor['user_group'])->get('go_multi_tenant', 1, 'tenant_id');
    if (!is_array($tenants) || count($tenants) !== 0 || $goDB->getLastError() !== '') {
        $apiresults = ['result' => 'error', 'msg' => 'Unable to authorize global administrator.'];
        return;
    }

    $input = $_POST['seats'] ?? null;
    if (!is_string($input) || !preg_match('/\A(?:0|[1-9][0-9]*)\z/', $input) ||
        filter_var($input, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) === false) {
        $apiresults = ['result' => 'error', 'msg' => 'Seats must be a nonnegative integer.'];
        return;
    }
    $seats = (int) $input;
    if ($seats === 0 && ($_POST['confirm_unlimited'] ?? null) !== '1') {
        $apiresults = ['result' => 'error', 'msg' => 'Setting unlimited seats requires confirm_unlimited=1.'];
        return;
    }

    $existing = $goDB->where('setting', 'GO_licensed_seats')->getOne('settings', 'value');
    if (!is_array($existing) && $goDB->getLastError() !== '') {
        $apiresults = ['result' => 'error', 'msg' => 'Could not read licensed seats.'];
        return;
    }
    $created = !is_array($existing);
    if ($created) {
        $saved = $goDB->insert('settings', [
            'setting' => 'GO_licensed_seats',
            'context' => 'module_licensedSeats',
            'value' => $seats
        ]);
    } else {
        $saved = $goDB->where('setting', 'GO_licensed_seats')->update('settings', ['value' => $seats]);
    }
    if (!$saved) {
        $apiresults = ['result' => 'error', 'msg' => 'Could not save licensed seats.'];
        return;
    }

    $display = $seats === 0 ? 'Unlimited' : (string) $seats;
    $audit = $goDB->insert('go_action_logs', [
        'user' => $actor['user'],
        'user_group' => $actor['user_group'],
        'ip_address' => $_SERVER['REMOTE_ADDR'] ?? '',
        'event_date' => date('Y-m-d H:i:s'),
        'action' => 'UPDATE',
        'details' => 'Licensed seats set to ' . $display,
        'db_query' => ''
    ]);
    if (!$audit) {
        $apiresults = ['result' => 'error', 'msg' => 'Licensed seats were saved, but the audit log could not be written.'];
        return;
    }
    $apiresults = ['result' => 'success', 'msg' => ($created ? 'Created' : 'Updated') . " ( $display ) Licensed Seats."];
} catch (Throwable $e) {
    $apiresults = ['result' => 'error', 'msg' => isset($saved) && $saved ?
        'Licensed seats were saved, but the audit log could not be written.' :
        'Could not process licensed seats.'];
}
?>
