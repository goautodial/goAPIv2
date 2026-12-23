<?php
// Security issue #10058 reported by Muhammad Subhan: https://goautodial.org/issues/10058
// Included only by the callback actions after the agent API dispatcher authenticates.
$APIResult = ['result' => 'error', 'message' => 'Invalid API context'];
if (($auth ?? 0) !== 1 || empty($allowedAPIAccess) || !isset($astDB, $goDB) ||
    !is_string($goUser ?? null) || $goUser === '' || !function_exists('get_settings') ||
    !function_exists('check_agent_login')) {
    return;
}

$callbackId = $_GET['goCallbackID'] ?? $_POST['goCallbackID'] ?? null;
if ((!is_string($callbackId) && !is_int($callbackId)) || !preg_match('/\A[1-9][0-9]*\z/', (string) $callbackId)) {
    $APIResult = ['result' => 'error', 'message' => 'Invalid callback ID'];
    return;
}
$agent = get_settings('user', $astDB, $goUser);
if (!$agent || ($agent->user ?? null) !== $goUser || empty($agent->user_id) || !check_agent_login($astDB, $goUser)) {
    $APIResult = ['result' => 'error', 'message' => 'Agent is not logged in'];
    return;
}
$settings = get_settings('system', $astDB);
$lock = $settings->agentonly_callback_campaign_lock ?? null;
if (!is_numeric($lock) || (float) $lock < 0) {
    $APIResult = ['result' => 'error', 'message' => 'Callback campaign settings unavailable'];
    return;
}
$lockedCampaign = null;
if ((float) $lock > 0) {
    $astDB->where('user', $goUser);
    $liveAgent = $astDB->getOne('vicidial_live_agents', 'campaign_id');
    $lockedCampaign = $liveAgent['campaign_id'] ?? null;
    if (!is_string($lockedCampaign) || $lockedCampaign === '') {
        $APIResult = ['result' => 'error', 'message' => 'Agent campaign unavailable'];
        return;
    }
}

$astDB->where('callback_id', $callbackId);
$astDB->where('user', $goUser);
$astDB->where('recipient', 'USERONLY');
$astDB->where('status', ['INACTIVE', 'DEAD'], 'NOT IN');
if ($lockedCampaign !== null) { $astDB->where('campaign_id', $lockedCampaign); }
$callback = $astDB->getOne('vicidial_callbacks', 'lead_id');
if (!is_array($callback) || !isset($callback['lead_id'])) {
    $APIResult = ['result' => 'error', 'message' => 'Callback not found or not available'];
    return;
}

$callbackTime = date('Y-m-d H:i:s', strtotime('+6 hours'));
$update = ['status' => 'ACTIVE', 'callback_time' => $callbackTime];
if ($callbackOperation === 'reschedule') {
    $date = $_GET['goCallbackDate'] ?? $_POST['goCallbackDate'] ?? null;
    $comments = $_GET['goCallbackComment'] ?? $_POST['goCallbackComment'] ?? '';
    if (($date !== null && !is_string($date)) || !is_string($comments)) {
        $APIResult = ['result' => 'error', 'message' => 'Invalid callback details'];
        return;
    }
    if (is_string($date) && strlen($date) >= 10) { $callbackTime = $date; }
    if (strtotime($callbackTime) === false) {
        $APIResult = ['result' => 'error', 'message' => 'Invalid callback date'];
        return;
    }
    $update['callback_time'] = $callbackTime;
    $update['comments'] = $comments;
}

// Repeat all authorization predicates on the write; never change owner or recipient.
$astDB->where('callback_id', $callbackId);
$astDB->where('user', $goUser);
$astDB->where('recipient', 'USERONLY');
$astDB->where('status', ['INACTIVE', 'DEAD'], 'NOT IN');
if ($lockedCampaign !== null) { $astDB->where('campaign_id', $lockedCampaign); }
if (!$astDB->update('vicidial_callbacks', $update) || $astDB->getRowCount() !== 1) {
    $APIResult = ['result' => 'error', 'message' => 'Callback was not updated'];
    return;
}

if ($callbackOperation === 'reschedule') {
    $goDB->where('callback_id', $callbackId);
    if (!$goDB->update('go_callback_lists', ['callback_time' => $callbackTime, 'seen' => false])) {
        $APIResult = ['result' => 'error', 'message' => 'Callback updated, but callback list update failed'];
        return;
    }
}
$astDB->where('lead_id', $callback['lead_id']);
$lead = $astDB->getOne('vicidial_list', 'phone_number');
if (!is_array($lead) || !isset($lead['phone_number'])) {
    $APIResult = ['result' => 'error', 'message' => 'Callback updated, but lead lookup failed'];
    return;
}
$event = [
    'user_id' => $agent->user_id,
    'title' => 'CALLBACK -- Call ' . $lead['phone_number'] . ' around ' . date('h:i A', strtotime($callbackTime)),
    'all_day' => 0,
    'start_date' => date('Y-m-d H:i:s', strtotime('-30 minutes', strtotime($callbackTime))),
    'end_date' => $callbackTime,
    'url' => '', 'alarm' => '', 'notification_sent' => 0, 'color' => '#03a9f4'
];
if (!$goDB->insert('events', $event)) {
    $APIResult = ['result' => 'error', 'message' => 'Callback updated, but event creation failed'];
    return;
}
$APIResult = ['result' => 'success', 'message' => $callbackOperation === 'skip'
    ? 'Callback Lead re-scheduled in 6 hours.'
    : "Callback Lead re-scheduled in {$callbackTime}."];
