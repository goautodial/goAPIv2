<?php
 /**
 * @file 		goMonitorCall.php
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

$is_logged_in = check_agent_login($astDB, $goUser);

$agent = get_settings('user', $astDB, $goUser);
$campaign_settings = get_settings('campaign', $astDB, $campaign);
$system_settings = get_settings('system', $astDB);
$phone_settings = get_settings('phone', $astDB, $agent->phone_login, $agent->phone_pass);

if (isset($_GET['goSessionName'])) { $session_name = $astDB->escape($_GET['goSessionName']); }
    else if (isset($_POST['goSessionName'])) { $session_name = $astDB->escape($_POST['goSessionName']); }
if (isset($_GET['goTask'])) { $ACTION = $astDB->escape($_GET['goTask']); }
    else if (isset($_POST['goTask'])) { $ACTION = $astDB->escape($_POST['goTask']); }
if (isset($_GET['goServerIP'])) { $server_ip = $astDB->escape($_GET['goServerIP']); }
    else if (isset($_POST['goServerIP'])) { $server_ip = $astDB->escape($_POST['goServerIP']); }
if (isset($_GET['goChannel'])) { $channel = $astDB->escape($_GET['goChannel']); }
    else if (isset($_POST['goChannel'])) { $channel = $astDB->escape($_POST['goChannel']); }
if (isset($_GET['goQueryCID'])) { $queryCID = $astDB->escape($_GET['goQueryCID']); }
    else if (isset($_POST['goQueryCID'])) { $queryCID = $astDB->escape($_POST['goQueryCID']); }
if (isset($_GET['goUniqueID'])) { $uniqueid = $astDB->escape($_GET['goUniqueID']); }
    else if (isset($_POST['goUniqueID'])) { $uniqueid = $astDB->escape($_POST['goUniqueID']); }
if (isset($_GET['goLeadID'])) { $lead_id = $astDB->escape($_GET['goLeadID']); }
    else if (isset($_POST['goLeadID'])) { $lead_id = $astDB->escape($_POST['goLeadID']); }
if (isset($_GET['goFilename'])) { $filename = $astDB->escape($_GET['goFilename']); }
    else if (isset($_POST['goFilename'])) { $filename = $astDB->escape($_POST['goFilename']); }
if (isset($_GET['goExten'])) { $exten = $astDB->escape($_GET['goExten']); }
    else if (isset($_POST['goExten'])) { $exten = $astDB->escape($_POST['goExten']); }
if (isset($_GET['goExtContext'])) { $ext_context = $astDB->escape($_GET['goExtContext']); }
    else if (isset($_POST['goExtContext'])) { $ext_context = $astDB->escape($_POST['goExtContext']); }
if (isset($_GET['goExtPriority'])) { $ext_priority = $astDB->escape($_GET['goExtPriority']); }
    else if (isset($_POST['goExtPriority'])) { $ext_priority = $astDB->escape($_POST['goExtPriority']); }
if (isset($_GET['goFromVDC'])) { $FROMvdc = $astDB->escape($_GET['goFromVDC']); }
    else if (isset($_POST['goFromVDC'])) { $FROMvdc = $astDB->escape($_POST['goFromVDC']); }
if (isset($_GET['goFormat'])) { $format = $astDB->escape($_GET['goFormat']); }
    else if (isset($_POST['goFormat'])) { $format = $astDB->escape($_POST['goFormat']); }
if (isset($_GET['goFromAPI'])) { $FROMapi = $astDB->escape($_GET['goFromAPI']); }
    else if (isset($_POST['goFromAPI'])) { $FROMapi = $astDB->escape($_POST['goFromAPI']); }

$user = $agent->user ?? '';
$server_ip = !empty($server_ip) ? $server_ip : ($phone_settings->server_ip ?? '');
$ACTION = $ACTION ?? '';
$session_name = $session_name ?? '';
$channel = $channel ?? '';
$filename = $filename ?? '';
$exten = $exten ?? '';
$ext_context = $ext_context ?? '';
$queryCID = $queryCID ?? '';

$VDCL_ingroup_recording_override = '';
$VDCL_ingroup_rec_filename = '';
$Ctype = 'A';
$MT[0] = '';
$row = '';
$rowx = '';
$vidSQL = '';
$VDterm_reason = '';
$ext_priority ??= 1;
$FROMvdc ??= 'YES';

// Authorize targets before side effects; issue #10073 reported by Muhammad Subhan (Subhan1794): https://goautodial.org/issues/10073
$authorized = false;
$deny_reason = 'invalid request';
$recording = null;
$actions = ['Monitor', 'StopMonitor', 'MonitorConf', 'StopMonitorConf'];
if ($is_logged_in && $user !== '' && $user === $goUser && in_array($ACTION, $actions, true)
    && is_string($session_name) && $session_name !== ''
    && is_string($server_ip) && preg_match('/\A[0-9a-fA-F:.]+\z/D', $server_ip)
    && is_string($filename) && preg_match('/\A[A-Za-z0-9_-]{8,200}\z/D', $filename)
    && is_string($channel) && preg_match('/\A[A-Za-z0-9_@.\/-]+(?:[;,][12])?\z/D', $channel)
    && is_string($exten) && preg_match('/\A[A-Za-z0-9_*#.-]*\z/D', $exten)
    && is_string($ext_context) && preg_match('/\A[A-Za-z0-9_.-]*\z/D', $ext_context)
    && is_string($queryCID) && preg_match('/\A[A-Za-z0-9_.-]*\z/D', $queryCID)
    && (string) $ext_priority === '1') {
    $astDB->where('user', $user);
    $astDB->where('session_name', $session_name);
    $sessions = $astDB->get('vicidial_session_data', 2, 'server_ip,conf_exten');
    if (is_array($sessions) && count($sessions) === 1 && !empty($sessions[0]['server_ip']) && !empty($sessions[0]['conf_exten'])) {
        $astDB->where('user', $user);
        $astDB->where('server_ip', $sessions[0]['server_ip']);
        $agents = $astDB->get('vicidial_live_agents', 2, 'server_ip,conf_exten,channel,call_server_ip');
        if (is_array($agents) && count($agents) === 1
            && (string) $agents[0]['conf_exten'] === (string) $sessions[0]['conf_exten']) {
            $live = $agents[0];
            $conf = (string) $sessions[0]['conf_exten'];
            if ($ACTION === 'MonitorConf' || $ACTION === 'StopMonitorConf') {
                $authorized = $server_ip === $sessions[0]['server_ip']
                    && $server_ip === ($phone_settings->server_ip ?? '')
                    && $ext_context !== '' && $ext_context === ($phone_settings->ext_context ?? '')
                    && $channel === 'Local/5' . $conf . '@' . $ext_context
                    && ($ACTION === 'MonitorConf'
                        ? $exten !== '' && $exten === ($phone_settings->recording_exten ?? '')
                        : $exten === $conf);
            } else {
                $call_server = !empty($live['call_server_ip']) ? $live['call_server_ip'] : $live['server_ip'];
                $authorized = $channel !== '' && $channel === $live['channel'] && $server_ip === $call_server;
            }
            $deny_reason = 'target mismatch';
        } else {
            $deny_reason = 'live agent mismatch';
        }
    } else {
        $deny_reason = 'session mismatch';
    }
    if ($authorized && ($ACTION === 'StopMonitor' || $ACTION === 'StopMonitorConf')) {
        $astDB->where('user', $user);
        $astDB->where('server_ip', $server_ip);
        $astDB->where('channel', $channel);
        $astDB->where('filename', $filename);
        $recordings = $astDB->get('recording_log', 2, 'recording_id,start_epoch');
        if (!is_array($recordings) || count($recordings) !== 1) {
            $authorized = false;
            $deny_reason = 'recording missing or ambiguous';
        } else {
            $recording = $recordings[0];
        }
    }
}
error_log('goMonitorCall authorization ' . ($authorized ? 'allowed' : 'denied') . ' user_hash=' . hash('sha256', (string) $user) . ' action=' . (in_array($ACTION, $actions, true) ? $ACTION : 'invalid') . ($authorized ? '' : ' reason=' . $deny_reason));

if ($authorized) {
    if ( ($ACTION=="Monitor") || ($ACTION=="StopMonitor") ) {
		if ($ACTION=="StopMonitor")
			{$SQLfile = "";}
		else
			{$SQLfile = "File: $filename";}

		$row = '';
		$rowx = '';
		$channel_live = 1;
		if ( (strlen((string) $channel) < 3) || (strlen((string) $queryCID) < 15) || (strlen((string) $filename) < 8) ) {
			$channel_live = 0;
			$APIResult = [ "result" => "error", "message" => "Either channel, queryCID or filename is NOT valid, $ACTION command not inserted" ];
		} else {
			//$stmt="SELECT count(*) FROM live_channels where server_ip = '$server_ip' and channel='$channel';";
			$astDB->where('server_ip', $server_ip);
			$astDB->where('channel', $channel);
			$rslt = $astDB->get('live_channels');
			$row_ct = $astDB->getRowCount();
			if ($row_ct == 0) {
				//$stmt="SELECT count(*) FROM live_sip_channels where server_ip = '$server_ip' and channel='$channel';";
				$astDB->where('server_ip', $server_ip);
				$astDB->where('channel', $channel);
				$rslt = $astDB->get('live_sip_channels');
				$rowx_ct = $astDB->getRowCount();
				if ($rowx_ct == 0) {
					$channel_live = 0;
					$APIResult = [ "result" => "error", "message" => "Channel $channel is not live on $server_ip, $ACTION command not inserted" ];
				}
			}
			if ($channel_live === 1) {
				//$stmt="INSERT INTO vicidial_manager values('','','$NOW_TIME','NEW','N','$server_ip','','$ACTION','$queryCID','Channel: $channel','$SQLfile','','','','','','','','');";
				$insertData = [
                    'man_id' => '',
                    'uniqueid' => '',
                    'entry_date' => $NOW_TIME,
                    'status' => 'NEW',
                    'response' => 'N',
                    'server_ip' => $server_ip,
                    'channel' => '',
                    'action' => $ACTION,
                    'callerid' => $queryCID,
                    'cmd_line_b' => "Channel: $channel",
                    'cmd_line_c' => "$SQLfile",
                    'cmd_line_d' => "",
                    'cmd_line_e' => '',
                    'cmd_line_f' => "",
                    'cmd_line_g' => "",
                    'cmd_line_h' => '',
                    'cmd_line_i' => '',
                    'cmd_line_j' => '',
                    'cmd_line_k' => ''
                ];
				$rslt = $astDB->insert('vicidial_manager', $insertData);

				if ($ACTION == "Monitor") {
					//$stmt = "INSERT INTO recording_log (channel,server_ip,extension,start_time,start_epoch,filename,lead_id,user) values('$channel','$server_ip','$exten','$NOW_TIME','$StarTtimE','$filename','$lead_id','$user')";
					$insertData = [
						'channel' => $channel,
						'server_ip' => $server_ip,
						'extension' => $exten,
						'start_time' => $NOW_TIME,
						'start_epoch' => $StarTtimE,
						'filename' => $filename,
						'lead_id' => $lead_id,
						'user' => $user
					];
					$rslt = $astDB->insert('recording_log', $insertData);

					//$stmt="SELECT recording_id FROM recording_log where filename='$filename'";
					//$astDB->where('filename', $filename);
					//$rslt = $astDB->get('recording_log', null, 'recording_id');
					$recording_id = $astDB->getInsertId();
				} else {
					if ($recording !== null) {
						$row = $recording;
						$recording_id = $row['recording_id'];
						$start_time = $row['start_epoch'];
						$length_in_sec = ($StarTtimE - $start_time);
						$length_in_min = ($length_in_sec / 60);
						$length_in_min = sprintf("%8.2f", $length_in_min);

						//$stmt = "UPDATE recording_log set end_time='$NOW_TIME',end_epoch='$StarTtimE',length_in_sec=$length_in_sec,length_in_min='$length_in_min' where filename='$filename'";
						$updateData = [
							'end_time' => $NOW_TIME,
							'end_epoch' => $StarTtimE,
							'length_in_sec' => $length_in_sec,
							'length_in_min' => $length_in_min
						];
						$astDB->where('recording_id', $recording_id);
						$rslt = $astDB->update('recording_log', $updateData);
					}
				}

				$APIResult = [ "result" => "success", "message" => "$ACTION command sent for Channel $channel on $server_ip", "filename" => $filename, "recording_id" => $recording_id ];
			}
		}
	}

	######################
	# ACTION=MonitorConf or StopMonitorConf  - insert Monitor/StopMonitor Manager statement to start recording on a conference
	######################
	if ( ($ACTION == "MonitorConf") || ($ACTION == "StopMonitorConf") ) {
		$row='';
		$rowx='';
		$channel_live = 1;
		$uniqueidSQL = '';

		if ( (strlen((string) $exten) < 3) || (strlen((string) $channel) < 4) || (strlen((string) $filename) < 8) ) {
			$channel_live = 0;
			$APIResult = [ "result" => "error", "message" => "Either the channel, exten or filename is NOT valid, $ACTION command not inserted" ];
		} else {
			$VDvicidial_id = '';

			if ($ACTION=="MonitorConf") {
				//$stmt="INSERT INTO vicidial_manager values('','','$NOW_TIME','NEW','N','$server_ip','','Originate','$filename','Channel: $channel','Context: $ext_context','Exten: $exten','Priority: $ext_priority','Callerid: $filename','','','','','');";
				$insertData = [
                    'man_id' => '',
                    'uniqueid' => '',
                    'entry_date' => $NOW_TIME,
                    'status' => 'NEW',
                    'response' => 'N',
                    'server_ip' => $server_ip,
                    'channel' => '',
                    'action' => 'Originate',
                    'callerid' => $filename,
                    'cmd_line_b' => "Channel: $channel",
                    'cmd_line_c' => "Context: $ext_context",
                    'cmd_line_d' => "Exten: $exten",
                    'cmd_line_e' => "Priority: $ext_priority",
                    'cmd_line_f' => "Callerid: $filename",
                    'cmd_line_g' => "",
                    'cmd_line_h' => '',
                    'cmd_line_i' => '',
                    'cmd_line_j' => '',
                    'cmd_line_k' => ''
                ];
				$rslt = $astDB->insert('vicidial_manager', $insertData);

				//$stmt = "INSERT INTO recording_log (channel,server_ip,extension,start_time,start_epoch,filename,lead_id,user) values('$channel','$server_ip','$exten','$NOW_TIME','$StarTtimE','$filename','$lead_id','$user')";
				$insertData = [
					'channel' => $channel,
					'server_ip' => $server_ip,
					'extension' => $exten,
					'start_time' => $NOW_TIME,
					'start_epoch' => $StarTtimE,
					'filename' => $filename,
					'lead_id' => $lead_id,
					'user' => $user
				];
				$rslt = $astDB->insert('recording_log', $insertData);
				$RLaffected_rows = $astDB->getRowCount();
				if ($RLaffected_rows > 0) {
					$recording_id = $astDB->getInsertId();
				}

				if ($FROMvdc == 'YES') {
					##### update vla record with recording_id
					//$stmt = "UPDATE vicidial_live_agents SET external_recording='$recording_id' where user='$user';";
					$astDB->where('user', $user);
					$astDB->where('server_ip', $sessions[0]['server_ip']);
					$astDB->where('conf_exten', $conf);
					$rslt = $astDB->update('vicidial_live_agents', ['external_recording' => $recording_id]);

					##### get call type from vicidial_live_agents table
					$VLA_inOUT = 'NONE';
					//$stmt="SELECT comments FROM vicidial_live_agents where user='$user' order by last_update_time desc limit 1;";
					$astDB->where('user', $user);
					$astDB->orderBy('last_update_time', 'desc');
					$rslt = $astDB->getOne('vicidial_live_agents', 'comments');
					$VLA_inOUT_ct = $astDB->getRowCount();
					if ($VLA_inOUT_ct > 0) {
						$row = $rslt;
						$VLA_inOUT = $row['comments'];
					}
					if ($VLA_inOUT == 'INBOUND') {
						$four_hours_ago = date("Y-m-d H:i:s", mktime(date("H")-4,date("i"),date("s"),date("m"),date("d"),date("Y")));

						##### look for the vicidial ID in the vicidial_closer_log table
						//$stmt="SELECT closecallid FROM vicidial_closer_log where lead_id='$lead_id' and user='$user' and call_date > \"$four_hours_ago\" order by closecallid desc limit 1;";
						$astDB->where('lead_id', $lead_id);
						$astDB->where('user', $user);
						$astDB->where('call_date', $four_hours_ago, '>');
						$astDB->orderBy('closecallid', 'desc');
						$rslt = $astDB->getOne('vicidial_closer_log', 'closecallid AS vicidial_id');
					} else {
						##### look for the vicidial ID in the vicidial_log table
						//$stmt="SELECT uniqueid FROM vicidial_log where uniqueid='$uniqueid' and lead_id='$lead_id';";
						$astDB->where('lead_id', $lead_id);
						$astDB->where('uniqueid', $uniqueid);
						$rslt = $astDB->getOne('vicidial_log', 'uniqueid AS vicidial_id');
					}
					$VM_mancall_ct = $astDB->getRowCount();
					if ($VM_mancall_ct > 0) {
						$row = $rslt;
						$VDvicidial_id = $row['vicidial_id'];

						//$stmt = "UPDATE recording_log SET vicidial_id='$VDvicidial_id' where recording_id='$recording_id';";
						$astDB->where('recording_id', $recording_id);
						$rslt = $astDB->update('recording_log', ['vicidial_id' => $VDvicidial_id]);
					}
				}
			}

		##### StopMonitorConf steps #####
			else {
				if ($uniqueid == 'IN') {
					$four_hours_ago = date("Y-m-d H:i:s", mktime(date("H")-4,date("i"),date("s"),date("m"),date("d"),date("Y")));

					### find the value to put in the vicidial_id field if this was an inbound call
					//$stmt="SELECT closecallid from vicidial_closer_log where lead_id='$lead_id' and call_date > \"$four_hours_ago\" order by call_date desc limit 1;";
					$astDB->where('lead_id', $lead_id);
					$astDB->where('user', $user);
					$astDB->where('call_date', $four_hours_ago, '>');
					$astDB->orderBy('call_date', 'desc');
					$rslt = $astDB->getOne('vicidial_closer_log', 'closecallid');
					$VAC_qm_ct = $astDB->getRowCount();
					if ($VAC_qm_ct > 0) {
						$row = $rslt;
						$uniqueidSQL	= $row['closecallid'];
					}
				} else {
					if (strlen((string) $uniqueid) > 8) {
						$uniqueidSQL	= $uniqueid;
					}
				}

				if ($FROMvdc=='YES') {
					##### update vla recording record to blank
					//$stmt = "UPDATE vicidial_live_agents SET external_recording='' where user='$user';";
					$astDB->where('user', $user);
					$astDB->where('server_ip', $sessions[0]['server_ip']);
					$astDB->where('conf_exten', $conf);
					$astDB->where('external_recording', $recording['recording_id']);
					$rslt = $astDB->update('vicidial_live_agents', ['external_recording' => '']);
				}

				if ($recording !== null) {
					$row = $recording;
					$recording_id = $row['recording_id'];
					$start_time = $row['start_epoch'];
					$length_in_sec = ($StarTtimE - $start_time);
					$length_in_min = ($length_in_sec / 60);
					$length_in_min = sprintf("%8.2f", $length_in_min);

					//$stmt = "UPDATE recording_log set end_time='$NOW_TIME',end_epoch='$StarTtimE',length_in_sec=$length_in_sec,length_in_min='$length_in_min' $uniqueidSQL where filename='$filename'";
					$updateData = [
						'end_time' => $NOW_TIME,
						'end_epoch' => $StarTtimE,
						'length_in_sec' => $length_in_sec,
						'length_in_min' => $length_in_min,
						'vicidial_id' => $uniqueidSQL
					];
					$astDB->where('recording_id', $recording_id);
					$rslt = $astDB->update('recording_log', $updateData);
				}

				# find and hang up all recordings going on in this conference # and extension = '$exten'
				$rslt = $astDB->rawQuery(
					"SELECT channel FROM live_sip_channels WHERE server_ip = ? AND LEFT(channel, ?) = ? AND (RIGHT(channel, 2) = ',1' OR RIGHT(channel, 2) = ';1')",
					[$server_ip, strlen($channel) + 1, $channel . '-']
				);
			#	$rec_count = intval(mysql_num_rows($rslt) / 2);
				$rec_count = $astDB->getRowCount();
				$h = 0;
				while ($rec_count > $h) {
					$rowx = $rslt[$h];
					$HUchannel[$h] = $rowx['channel'];
					$h++;
				}
				$i = 0;
				while ($h > $i) {
					if (!preg_match('/\A[A-Za-z0-9_@.\/-]+[;,]1\z/D', $HUchannel[$i])) {
						$i++;
						continue;
					}
					//$stmt="INSERT INTO vicidial_manager values('','','$NOW_TIME','NEW','N','$server_ip','','Hangup','RH12345$StarTtimE$i','Channel: $HUchannel[$i]','','','','','','','','','');";
					$insertData = [
						'man_id' => '',
						'uniqueid' => '',
						'entry_date' => $NOW_TIME,
						'status' => 'NEW',
						'response' => 'N',
						'server_ip' => $server_ip,
						'channel' => '',
						'action' => 'Hangup',
						'callerid' => "RH12345$StarTtimE$i",
						'cmd_line_b' => "Channel: $HUchannel[$i]",
						'cmd_line_c' => "",
						'cmd_line_d' => "",
						'cmd_line_e' => "",
						'cmd_line_f' => "",
						'cmd_line_g' => "",
						'cmd_line_h' => '',
						'cmd_line_i' => '',
						'cmd_line_j' => '',
						'cmd_line_k' => ''
					];
					$rslt = $astDB->insert('vicidial_manager', $insertData);
					$i++;
				}
			}

			$APIResult = [ "result" => "success", "message" => "$ACTION command sent for Channel $channel on $server_ip", "filename" => $filename, "recording_id" => $recording_id, "rec_message" => "RECORDING WILL LAST UP TO 60 MINUTES" ];
		}
	}
} else {
    $APIResult = [ "result" => "error", "message" => "Monitor request not authorized." ];
}
?>
