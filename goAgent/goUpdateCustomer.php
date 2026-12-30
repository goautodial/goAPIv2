<?php
/**
 * Agent customer update API.
 * Copyright (C) GOautodial Inc. Licensed under AGPL-3.0-or-later.
 * Issue #10028 reported by Muhammad: https://goautodial.org/issues/10028
 */
if (($agentDispatcherAuthorized ?? false) !== true || ($auth ?? 0) !== 1 || empty($allowedAPIAccess) || !isset($goUser) || !is_string($goUser) || $goUser === '' || (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__)) {
    http_response_code(403);
    exit('Direct access denied');
}
require_once __DIR__ . '/includes/customerAuthorization.php';

$leadInfo = $_GET['goLeadInfo'] ?? $_POST['goLeadInfo'] ?? [];
$customInfo = $_GET['goCustomInfo'] ?? $_POST['goCustomInfo'] ?? [];
$saveCustomer = $_GET['goSaveAsCustomer'] ?? $_POST['goSaveAsCustomer'] ?? 'false';
$APIResult = ['result' => 'error', 'message' => 'Invalid customer update'];
if (!is_array($leadInfo) || !is_array($customInfo) || !is_scalar($saveCustomer)) return;
$editable = array_fill_keys(['title', 'first_name', 'middle_initial', 'last_name', 'phone_number', 'alt_phone', 'email', 'address1', 'address2', 'city', 'state', 'postal_code', 'country_code', 'gender', 'date_of_birth'], true);
$values = [];
$ids = [];
foreach ($leadInfo as $entry) {
    if (!is_array($entry) || !isset($entry['name'], $entry['value']) || !is_string($entry['name']) || !is_scalar($entry['value']) || !preg_match('/^viewCust_([A-Za-z0-9_]+)$/D', $entry['name'], $m)) return;
    $name = $m[1];
    if (isset($ids[$name]) || isset($values[$name])) return;
    if ($name === 'lead_id' || $name === 'list_id') $ids[$name] = (string) $entry['value'];
    elseif (isset($editable[$name])) $values[$name] = (string) $entry['value'];
    else return;
}
$scope = go_agent_customer_scope($astDB, $goUser, $ids['lead_id'] ?? '');
if (!$scope || (isset($ids['list_id']) && $ids['list_id'] !== $scope['list_id'])) {
    $APIResult['message'] = 'Lead not found or access denied';
    return;
}
$leadId = $scope['lead_id'];
$customTable = 'custom_' . $scope['list_id'];
$customValues = [];
if ($customInfo) {
    $table = $astDB->rawQuery("SHOW TABLES LIKE '{$customTable}'");
    if (!is_array($table) || count($table) !== 1) return;
    $columns = $astDB->rawQuery("SHOW COLUMNS FROM `{$customTable}`");
    if (!is_array($columns) || !$columns) return;
    $allowed = [];
    foreach ($columns as $column) {
        if (isset($column['Field']) && is_string($column['Field']) && strcasecmp($column['Field'], 'lead_id') !== 0) $allowed[$column['Field']] = true;
    }
    foreach ($customInfo as $entry) {
        if (!is_array($entry) || !isset($entry['name'], $entry['value']) || !is_string($entry['name']) || !is_scalar($entry['value']) || !preg_match('/^viewCustom_([A-Za-z0-9_]+)(?:\[\])?$/D', $entry['name'], $m) || !isset($allowed[$m[1]]) || strcasecmp($m[1], 'lead_id') === 0) return;
        $customValues[$m[1]] = isset($customValues[$m[1]]) ? $customValues[$m[1]] . ',' . (string) $entry['value'] : (string) $entry['value'];
    }
}
$convert = in_array(strtolower((string) $saveCustomer), ['1', 'true', 'on'], true);
$groupListId = null;
if ($convert) {
    $goDB->where('user_group', $scope['user_group']);
    $group = $goDB->getOne('user_access_group', 'group_list_id');
    if (!is_array($group) || !isset($group['group_list_id']) || (string) $group['group_list_id'] === '') return;
    $groupListId = $group['group_list_id'];
}
if ($values) {
    $astDB->where('lead_id', $leadId);
    $astDB->where('list_id', $scope['list_id']);
    if (!$astDB->update('vicidial_list', $values)) return;
}
if ($customValues) {
    $astDB->where('lead_id', $leadId);
    $existing = $astDB->getOne($customTable, 'lead_id');
    if ($existing) {
        $astDB->where('lead_id', $leadId);
        $ok = $astDB->update($customTable, $customValues);
    } else {
        if ($astDB->getLastError() !== '') return;
        $customValues['lead_id'] = $leadId;
        $ok = $astDB->insert($customTable, $customValues);
    }
    if (!$ok) return;
}
$message = "Lead file '{$leadId}' updated successfully.";
if ($convert) {
    $goDB->where('lead_id', $leadId);
    $customer = $goDB->getOne('go_customers', 'lead_id');
    if (!$customer) {
        if ($goDB->getLastError() !== '' || !$goDB->insert('go_customers', ['lead_id' => $leadId, 'group_list_id' => $groupListId])) return;
        $message .= '<br><br>Lead file also converted to customer.';
    }
}
$APIResult = ['result' => 'success', 'lead_id' => $leadId, 'message' => $message];
