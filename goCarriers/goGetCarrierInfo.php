<?php
/**
 * @file goGetCarrierInfo.php
 * @brief API for getting carrier details
 * @copyright Copyright (c) 2018 GOautodial Inc.
 * @author Demian Lizandro A. Biscocho
 * @author Alexander Jim Abenoja
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 * This program is distributed WITHOUT ANY WARRANTY; see the GNU Affero
 * General Public License for more details: https://www.gnu.org/licenses/.
 */
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit;
}
include_once __DIR__ . '/goAPI.php';
require_once __DIR__ . '/carrierAuthorization.php';

$authorization = carrierAuthorization($astDB ?? null, $goDB ?? null, $goUser ?? null, $check_result ?? null);
if ($authorization === false) {
    $apiresults = ['result' => 'Error: Permission denied.'];
    return;
}
$carrier_id = $_REQUEST['carrier_id'] ?? '';
if (!is_string($carrier_id) || $carrier_id === '') {
    $apiresults = ['result' => 'Error: Set a value for Carrier ID.'];
    return;
}
carrierScope($astDB, $authorization['group']);
$astDB->where('carrier_id', $carrier_id);
$row = $astDB->getOne('vicidial_server_carriers');
log_action($goDB, 'VIEW', $goUser, $log_ip ?? '', "Viewed carrier ID: $carrier_id", $authorization['group'] ?? 'ADMIN', $astDB->getLastQuery());
if (!$row) {
    $apiresults = ['result' => 'Error: Empty.'];
    return;
}
if (!$authorization['update'] || ($authorization['group'] !== null && ($row['user_group'] ?? null) !== $authorization['group'])) {
    $row = array_intersect_key($row, array_flip(['carrier_id', 'carrier_name', 'carrier_description', 'server_ip', 'protocol', 'active', 'user_group']));
}
$apiresults = ['result' => 'success', 'data' => $row];
