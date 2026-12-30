<?php
/**
 * @file goMonitorAgent.php
 * @brief API for Barging
 * @copyright Copyright (C) GOautodial Inc.
 * @author Chris Lomuntad <chris@goautodial.com>
 *
 * This program is free software: you can redistribute it and/or modify it under
 * the terms of the GNU Affero General Public License as published by the Free
 * Software Foundation, either version 3 of the License, or (at your option)
 * any later version. This program is distributed WITHOUT ANY WARRANTY; see
 * <http://www.gnu.org/licenses/> for details.
 *
 * Security issue #10022 reported by Muhammad Subhan: https://goautodial.org/issues/10022
 */

$apiresults = ['result' => 'error', 'message' => 'Monitor request not authorized'];
$monitorOutcome = 'denied';
$monitorReason = 'invalid context';
$monitorUser = isset($goUser) && is_string($goUser) ? $goUser : '';
$monitorInput = [];
foreach (['goSource', 'goFunction', 'goAgent', 'goPhoneLogin', 'goSessionID', 'goServerIP', 'goStage'] as $key) {
    $value = $_GET[$key] ?? $_POST[$key] ?? '';
    $monitorInput[$key] = is_string($value) ? $value : null;
}
$monitorStart = microtime(true);

try {
    if (empty($_SERVER['SCRIPT_FILENAME']) ||
        realpath($_SERVER['SCRIPT_FILENAME']) !== realpath(__DIR__ . '/goAPI.php') ||
        ($check_result ?? 0) !== 1 || ($goAction ?? '') !== 'goMonitorAgent' ||
        !isset($astDB, $goDB) || $monitorUser === '') {
        return;
    }
    $monitorReason = 'invalid request';
    foreach ($monitorInput as $value) {
        if ($value === null || strlen($value) > 100 || preg_match('/[\x00-\x1f\x7f]/', $value)) {
            return;
        }
    }
    $source = $monitorInput['goSource'];
    $agent = $monitorInput['goAgent'];
    $phoneLogin = $monitorInput['goPhoneLogin'];
    $session = $monitorInput['goSessionID'];
    $server = $monitorInput['goServerIP'];
    $mode = $monitorInput['goStage'];
    $modePermissions = [
        'MONITOR' => 'barge_listen', 'BARGE' => 'barge_barge',
        'WHISPER' => 'barge_whisper', 'HIJACK' => 'barge_hijack',
    ];
    if (strlen($source) < 2 || $agent === '' || $phoneLogin === '' ||
        $monitorInput['goFunction'] !== 'blind_monitor' ||
        !isset($modePermissions[$mode]) ||
        !preg_match('/\A[0-9]+\z/', $session) ||
        filter_var($server, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
        return;
    }

    $monitorReason = 'caller permission';
    $astDB->where('user', $monitorUser);
    $users = $astDB->get('vicidial_users', 2, 'user,active,user_level,vdc_agent_api_access,api_allowed_functions,user_group,phone_login');
    if (!is_array($users) || count($users) !== 1) { return; }
    $caller = $users[0];
    $allowed = preg_split('/\s+/', trim((string) ($caller['api_allowed_functions'] ?? '')));
    if (($caller['user'] ?? '') !== $monitorUser || ($caller['active'] ?? '') !== 'Y' ||
        (int) ($caller['user_level'] ?? 0) <= 6 || (string) ($caller['vdc_agent_api_access'] ?? '') !== '1' ||
        !in_array('blind_monitor', $allowed, true) || empty($caller['user_group']) ||
        ($caller['phone_login'] ?? '') !== $phoneLogin) { return; }

    $monitorReason = 'mode permission';
    $goDB->where('user_group', $caller['user_group']);
    $access = $goDB->get('user_access_group', 2, 'user_group,permissions');
    if (!is_array($access) || count($access) !== 1 ||
        ($access[0]['user_group'] ?? '') !== $caller['user_group'] ||
        !is_string($access[0]['permissions'] ?? null)) { return; }
    $permissions = json_decode($access[0]['permissions'], true);
    if (($permissions['barging'][$modePermissions[$mode]] ?? null) !== 'Y') { return; }

    if ($mode === 'WHISPER') {
        $monitorReason = 'whisper disabled';
        $settings = $astDB->get('system_settings', 2, 'agent_whisper_enabled');
        if (!is_array($settings) || count($settings) !== 1 ||
            (string) ($settings[0]['agent_whisper_enabled'] ?? '') !== '1') { return; }
    }

    $monitorReason = 'target scope';
    $astDB->where('user', $agent);
    $targets = $astDB->get('vicidial_users', 2, 'user,active,user_group');
    if (!is_array($targets) || count($targets) !== 1 || ($targets[0]['user'] ?? '') !== $agent ||
        ($targets[0]['active'] ?? '') !== 'Y' || ($targets[0]['user_group'] ?? '') !== $caller['user_group']) { return; }
    $astDB->where('user', $agent);
    $targetLive = $astDB->get('vicidial_live_agents', 2, 'user,server_ip,conf_exten,campaign_id');
    $astDB->where('user', $monitorUser);
    $callerLive = $astDB->get('vicidial_live_agents', 2, 'user,server_ip,conf_exten,campaign_id,extension');
    if (!is_array($targetLive) || count($targetLive) !== 1 || !is_array($callerLive) || count($callerLive) !== 1 ||
        ($targetLive[0]['user'] ?? '') !== $agent || ($callerLive[0]['user'] ?? '') !== $monitorUser ||
        ($targetLive[0]['server_ip'] ?? '') !== $server || (string) ($targetLive[0]['conf_exten'] ?? '') !== $session ||
        empty($targetLive[0]['campaign_id']) || ($targetLive[0]['campaign_id'] ?? '') !== ($callerLive[0]['campaign_id'] ?? '')) { return; }

    $monitorReason = 'destination binding';
    $astDB->where('user', $monitorUser);
    $sessions = $astDB->get('vicidial_session_data', 2, 'user,server_ip,conf_exten,campaign_id,extension');
    $astDB->where('login', $phoneLogin);
    $phones = $astDB->get('phones', 2, 'login,active,extension,protocol,ext_context,dialplan_number,server_ip,outbound_cid');
    if (!is_array($sessions) || count($sessions) !== 1 || !is_array($phones) || count($phones) !== 1) { return; }
    $cs = $sessions[0];
    $phone = $phones[0];
    $phoneExtension = ($phone['protocol'] ?? '') === 'EXTERNAL'
        ? ($phone['dialplan_number'] ?? '') . '@' . ($phone['ext_context'] ?? '') : ($phone['extension'] ?? '');
    if (($cs['user'] ?? '') !== $monitorUser || ($phone['login'] ?? '') !== $phoneLogin ||
        ($phone['active'] ?? '') !== 'Y' || $phoneExtension === '' ||
        ($cs['extension'] ?? '') !== $phoneExtension ||
        empty($cs['server_ip']) || ($cs['server_ip'] ?? '') !== ($callerLive[0]['server_ip'] ?? '') ||
        ($phone['server_ip'] ?? '') !== $cs['server_ip'] || empty($cs['conf_exten']) ||
        (string) $cs['conf_exten'] !== (string) ($callerLive[0]['conf_exten'] ?? '') ||
        ($cs['campaign_id'] ?? '') !== $targetLive[0]['campaign_id'] ||
        !preg_match('/\A[0-9]+\z/', (string) ($phone['dialplan_number'] ?? '')) ||
        !preg_match('/\A[0-9+]*\z/', (string) ($phone['outbound_cid'] ?? '')) ||
        filter_var($phone['server_ip'], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) { return; }

    $monitorReason = 'conference unavailable';
    $astDB->where('server_ip', $server);
    $servers = $astDB->get('servers', 2, 'server_ip,conf_engine');
    if (!is_array($servers) || count($servers) !== 1 || ($servers[0]['server_ip'] ?? '') !== $server ||
        !in_array($servers[0]['conf_engine'] ?? null, ['CONFBRIDGE', 'MEETME'], true)) { return; }
    $confbridge = $servers[0]['conf_engine'] === 'CONFBRIDGE';
    $astDB->where('server_ip', $server);
    $astDB->where('conf_exten', $session);
    $conferences = $astDB->get($confbridge ? 'vicidial_confbridges' : 'vicidial_conferences', 2, 'server_ip,conf_exten');
    if (!is_array($conferences) || count($conferences) !== 1) { return; }
    $octets = array_map(function ($part) { return str_pad($part, 3, '0', STR_PAD_LEFT); }, explode('.', $server));
    $prefixes = [
        'MONITOR' => $confbridge ? '4' : '0', 'BARGE' => $confbridge ? '6' : '',
        'HIJACK' => '', 'WHISPER' => '47378218',
    ];
    $dialed = implode('*', $octets) . '*' . $prefixes[$mode] . $session;
    $channel = 'Local/' . $dialed . '@default';
    $now = date('Y-m-d H:i:s');
    $callerCode = 'BM' . time() . substr(sprintf('%08s', $monitorUser), 0, 8);
    $cid = '"VC Blind Monitor" <' . $phone['outbound_cid'] . '>';
    $monitorReason = 'manager insert failed';
    $manId = $astDB->insert('vicidial_manager', [
        'man_id' => '', 'uniqueid' => '', 'entry_date' => $now, 'status' => 'NEW', 'response' => 'N',
        'server_ip' => $phone['server_ip'], 'channel' => '',
        'action' => 'Originate', 'callerid' => $callerCode, 'cmd_line_b' => 'Channel: ' . $channel,
        'cmd_line_c' => 'Context: default', 'cmd_line_d' => 'Exten: ' . $phone['dialplan_number'],
        'cmd_line_e' => 'Priority: 1', 'cmd_line_f' => 'Callerid: ' . $cid,
        'cmd_line_g' => '', 'cmd_line_h' => '', 'cmd_line_i' => '', 'cmd_line_j' => '', 'cmd_line_k' => '',
    ]);
    if (!$manId) { return; }
    $monitorOutcome = 'queued';
    $monitorReason = 'originate queued';
    $apiresults = ['result' => 'success', 'message' => 'Blind monitor has been launched', 'data' => [
        'phone_login' => $phoneLogin, 'dialed_session' => $dialed, 'dialplan_number' => $phone['dialplan_number'],
        'session_id' => $session, 'man_id' => $manId, 'user' => $monitorUser,
    ]];
    if (!$astDB->insert('vicidial_dial_log', [
        'caller_code' => $callerCode, 'lead_id' => '0', 'server_ip' => $phone['server_ip'],
        'call_date' => $now, 'extension' => $phone['dialplan_number'], 'channel' => $channel,
        'timeout' => '0', 'outbound_cid' => $cid, 'context' => 'default',
    ])) { error_log('goMonitorAgent: dial log insert failed'); }
} catch (Throwable $e) {
    error_log('goMonitorAgent: ' . $e->getMessage());
    if ($monitorOutcome !== 'queued') { $monitorReason = 'internal error'; }
} finally {
    if (isset($astDB) && is_object($astDB)) {
        try {
            $auditResult = $astDB->insert('vicidial_report_log', [
                'event_date' => date('Y-m-d H:i:s'), 'user' => substr($monitorUser, 0, 20),
                'ip_address' => substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
                'report_name' => 'API Blind Monitor', 'browser' => 'API', 'referer' => 'goMonitorAgent.php',
                'notes' => substr(json_encode(['outcome' => $monitorOutcome, 'reason' => $monitorReason,
                    'target' => $monitorInput['goAgent'], 'mode' => $monitorInput['goStage']]), 0, 250),
                'url' => 'REALTIME BLIND MONITOR', 'run_time' => microtime(true) - $monitorStart,
            ]);
            if (!$auditResult) { error_log('goMonitorAgent audit insert failed'); }
        } catch (Throwable $e) { error_log('goMonitorAgent audit failed: ' . $e->getMessage()); }
    } else {
        error_log('goMonitorAgent denied: invalid API context');
    }
}
