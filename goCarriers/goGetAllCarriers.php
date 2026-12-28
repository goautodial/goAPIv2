<?php
/**
 * @file goGetAllCarriers.php
 * @brief API for getting call carriers
 * @copyright Copyright (c) 2018 GOautodial Inc.
 * @author Demian Lizandro A. Biscocho
 * @author Alexander Jim Abenoja
 * @author Jeremiah Sebastian Samatra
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

$limit = isset($_REQUEST['limit']) ? $astDB->escape($_REQUEST['limit']) : 500;
carrierScope($astDB, $authorization['group']);
$astDB->orderBy('carrier_id', 'desc');
$rows = $astDB->get('vicidial_server_carriers', $limit, 'carrier_id,carrier_name,server_ip,protocol,active,user_group,dialplan_entry');
if (!$rows) {
    $apiresults = ['result' => 'success', 'message' => 'Empty'];
} else {
    $apiresults = ['result' => 'success'];
    foreach (['carrier_id', 'carrier_name', 'server_ip', 'protocol', 'active', 'user_group'] as $field) {
        $apiresults[$field] = array_column($rows, $field);
    }
    $apiresults['dial_prefix'] = [];
    foreach ($rows as $row) {
        $firstLine = explode("\n", (string) ($row['dialplan_entry'] ?? ''), 2)[0];
        $prefix = '';
        if (preg_match('/^\s*exten\s*=>\s*_([0-9XN.]+)\s*,/i', $firstLine, $matches)) {
            $pattern = explode('.', strtoupper($matches[1]), 2)[0];
            $prefix = str_replace(['X', 'N'], '', $pattern);
        }
        $apiresults['dial_prefix'][] = $prefix;
    }
}
