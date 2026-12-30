<?php
 /**
 * @file 		goManualDialSkip.php
 * @brief 		API for Agent UI
 * @copyright 	Copyright (C) GOautodial Inc.
 * @author     	Chris Lomuntad <chris@goautodial.com>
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

$agent = get_settings('user', $astDB, $goUser);

$user = is_object($agent) ? ($agent->user ?? '') : '';
$user_group = is_object($agent) ? ($agent->user_group ?? '') : '';
$phone_login = is_object($agent) ? ($agent->phone_login ?? '') : '';
$phone_pass = is_object($agent) ? ($agent->phone_pass ?? '') : '';

### Check if the agent's phone_login is currently connected
$sipIsLoggedIn = check_sip_login($kamDB, $phone_login, $SIPserver);

if ($sipIsLoggedIn) {
    if (isset($_GET['goServerIP'])) { $server_ip = $astDB->escape($_GET['goServerIP']); }
        else if (isset($_POST['goServerIP'])) { $server_ip = $astDB->escape($_POST['goServerIP']); }
    if (isset($_GET['goSessionName'])) { $session_name = $astDB->escape($_GET['goSessionName']); }
        else if (isset($_POST['goSessionName'])) { $session_name = $astDB->escape($_POST['goSessionName']); }
    if (isset($_GET['goLeadID'])) { $lead_id = $astDB->escape($_GET['goLeadID']); }
        else if (isset($_POST['goLeadID'])) { $lead_id = $astDB->escape($_POST['goLeadID']); }
    if (isset($_GET['goConfExten'])) { $conf_exten = $astDB->escape($_GET['goConfExten']); }
        else if (isset($_POST['goConfExten'])) { $conf_exten = $astDB->escape($_POST['goConfExten']); }
    if (isset($_GET['goCalledCount'])) { $called_count = $astDB->escape($_GET['goCalledCount']); }
        else if (isset($_POST['goCalledCount'])) { $called_count = $astDB->escape($_POST['goCalledCount']); }
    if (isset($_GET['goStage'])) { $stage = $astDB->escape($_GET['goStage']); }
        else if (isset($_POST['goStage'])) { $stage = $astDB->escape($_POST['goStage']); }


    $server_ip = $server_ip ?? '';
    $lead_id = $lead_id ?? '';
    $stage = $stage ?? '';
    $called_count = $called_count ?? '';
    // Muhammad: https://goautodial.org/issues/10028
    $lead_authorized = false;
    if (($agentDispatcherAuthorized ?? false) === true && $user !== '' && $user === $goUser
        && $user_group !== '' && !empty($campaign) && $server_ip !== ''
        && preg_match('/^[1-9][0-9]*$/D', (string) $lead_id)) {
        $astDB->where('user', $goUser);
        $astDB->where('server_ip', $server_ip);
        $astDB->where('campaign_id', $campaign);
        $astDB->where('lead_id', $lead_id);
        $live = $astDB->getOne('vicidial_live_agents', 'user,server_ip,campaign_id,lead_id');
        $astDB->where('campaign_id', $campaign);
        $astDB->where('user_group', $user_group);
        $campaign_row = $astDB->getOne('vicidial_campaigns', 'campaign_id');
        $astDB->where('lead_id', $lead_id);
        $lead_row = $astDB->getOne('vicidial_list', 'lead_id,list_id');
        if (is_array($live) && is_array($campaign_row) && is_array($lead_row) && isset($lead_row['list_id'])) {
            $astDB->where('list_id', $lead_row['list_id']);
            $astDB->where('user_group', $user_group);
            $list_row = $astDB->getOne('vicidial_lists', 'list_id');
            $lead_authorized = is_array($list_row);
        }
    }

	$channel_live = 1;
	if (!$lead_authorized || (strlen((string) $stage) < 1) || !preg_match('/^[1-9][0-9]*$/D', (string) $called_count)) {
		$channel_live = 0;
		$APIResult = [ "result" => "error", "message" => "LEAD NOT REVERTED" ];
	} else {
		$called_count -= 1;
		### set the lead back to previous status and called_count
		//$stmt = "UPDATE vicidial_list set status='$stage', called_count='$called_count',user='$user' where lead_id='$lead_id';";
		$updateData = [
			'status' => $stage,
			'called_count' => $called_count,
			'user' => $user
		];
		$astDB->where('lead_id', $lead_id);
        $astDB->where('list_id', $lead_row['list_id']);
		$rslt = $astDB->update('vicidial_list', $updateData);

		### log the skip event
		//$stmt = "INSERT INTO vicidial_agent_skip_log set campaign_id='$campaign', previous_status='$stage', previous_called_count='$called_count',user='$user', lead_id='$lead_id', event_date=NOW();";
		$insertData = [
			'campaign_id' => $campaign,
			'previous_status' => $stage,
			'previous_called_count' => $called_count,
			'user' => $user,
			'lead_id' => $lead_id,
			'event_date' => $NOW_DATE
		];
		$astDB->insert('vicidial_agent_skip_log', $insertData);

		$APIResult = [ "result" => "success", "message" => "LEAD REVERTED" ];
	}

} else {
    $message = "SIP exten '{$phone_login}' is NOT connected";
    if (strlen((string) $phone_login) < 1) {
        $message = "User '$user' does NOT have any phone extension assigned.";
    }
    $APIResult = [ "result" => "error", "message" => $message ];
}
?>
