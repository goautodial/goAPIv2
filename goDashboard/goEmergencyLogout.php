<?php
 /**
 * @file 		goEmergencyLogout.php
 * @brief 		API for Dashboard
 * @copyright 	Copyright (C) GOautodial Inc.
 * @author     	Jericho James Milo  <james@goautodial.com>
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
	include_once (__DIR__ . "/goAPI.php");

	// Only the dispatcher-authenticated account can supply the actor and scope.
	if (($check_result ?? 0) !== 1 || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' ||
		!is_string($goUser ?? null) || $goUser === '' || !is_string($_POST['goUserAgent'] ?? null) || trim($_POST['goUserAgent']) === '') {
		$apiresults = ['result' => 'error'];
		return;
	}
	$actor = $astDB->where('user', $goUser)->getOne('vicidial_users', 'user,user_group,user_level,active');
	if (!is_array($actor) || ($actor['user'] ?? null) !== $goUser || (string) ($actor['user_level'] ?? '') !== '9' ||
		($actor['active'] ?? null) !== 'Y' || !is_string($actor['user_group'] ?? null) || $actor['user_group'] === '') {
		$apiresults = ['result' => 'error'];
		return;
	}
	$access = $goDB->where('user_group', $actor['user_group'])->getOne('user_access_group', 'permissions');
	$permissions = json_decode((string) ($access['permissions'] ?? ''));
	if (($permissions->user->user_update ?? null) !== 'U') {
		$apiresults = ['result' => 'error'];
		return;
	}
	$target = $astDB->where('user', $_POST['goUserAgent'])->where('user_group', $actor['user_group'])->getOne('vicidial_users', 'user');
	if (!is_array($target) || ($target['user'] ?? null) !== $_POST['goUserAgent']) {
		$apiresults = ['result' => 'error'];
		return;
	}
	$log_user = $actor['user'];
	$log_group = $actor['user_group'];
	$log_ip = $_SERVER['REMOTE_ADDR'] ?? '';

/** @var MySQLiDB $astDB */
/** @var MySQLiDB $goDB */
/** @var MySQLiDB $kamDB */
/** @var string $goUser */
/** @var string $goPass */
/** @var string $goAction */
/** @var string $goURL */
/** @var string $userResponseType */
/** @var string $session_user */
/** @var string $log_user */
/** @var string|false $log_group */
/** @var string $log_ip */


	$user_name = $_POST['goUserAgent'];
	$LogoutKickAll										= isset($_REQUEST['LogoutKickAll']) ? $astDB->escape($_REQUEST['LogoutKickAll']) : null;

	// ERROR CHECKING
	if (empty($goUser) || is_null($goUser)) {
		$apiresults 									= [
			"result" 										=> "Error: goAPI User Not Defined."
		];
	} elseif (empty($goPass) || is_null($goPass)) {
		$apiresults 									= [
			"result" 										=> "Error: goAPI Password Not Defined."
		];
	} elseif (empty($log_user) || is_null($log_user)) {
		$apiresults 									= [
			"result" 										=> "Error: Session User Not Defined."
		];
	} else {
		// check if goUser and goPass are valid
		$goapiaccess = 1;
		$userlevel = (int) $actor['user_level'];

		if ($goapiaccess > 0 && $userlevel > 7) {
			if (!empty($user_name)) {
				$NOW_TIME 								= date("Y-m-d H:i:s");
				$thedate 								= date('U');
				$inactive_epoch 						= ($thedate - 60);

				$astDB->where('user', $user_name);
				$Vliveagent 							= $astDB->get('vicidial_live_agents', null, 'user,campaign_id,UNIX_TIMESTAMP(last_update_time) AS last_update_time,extension');
				//$Vliveagent =  mysqli_fetch_array($Vliveagent, MYSQLI_ASSOC);

				if (!empty($Vliveagent)) {
					#the result is
					//$query2 = "SELECT agent_log_id,user,server_ip,event_time,lead_id,campaign_id,pause_epoch,pause_sec,wait_epoch,wait_sec,talk_epoch,talk_sec,dispo_epoch,dispo_sec,status,user_group,comments,sub_status,dead_epoch,dead_sec FROM vicidial_agent_log WHERE user='$user_name' ORDER BY agent_log_id DESC LIMIT 1;";
					$astDB->where('user', $user_name);
					$astDB->orderBy('agent_log_id', 'desc');
					$agents 							= $astDB->getOne('vicidial_agent_log', 'agent_log_id,user,server_ip,event_time,lead_id,campaign_id,pause_epoch,pause_sec,wait_epoch,wait_sec,talk_epoch,talk_sec,dispo_epoch,dispo_sec,status,user_group,comments,sub_status,dead_epoch,dead_sec');
					//$agents =  mysqli_fetch_array($agentlog, MYSQLI_ASSOC);

					if ($astDB->getRowCount() > 0) {
						$updatefields = [];

						if ($agents['wait_epoch'] < 1 || ($agents['status'] == 'PAUSE' && $agents['dispo_epoch'] < 1) ) {
							$agents['pause_sec'] 		= (($thedate-$agents['pause_epoch'])+$agents['pause_sec']);
							$updatefields 				= [
								'wait_epoch'				=> $thedate,
								'pause_sec'					=> $agents['pause_sec']
							];
						} else {
							if ($agents['talk_epoch'] < 1) {
								$agents['wait_sec'] 	= (($thedate-$agents['wait_epoch']) + $agents['wait_sec']);
								$updatefields 			= [
									'talk_epoch'			=>$thedate,
									'wait_sec'				=>$agents['wait_sec']
								];
							} else {
								if (is_null($agents['status']) && $agents['lead_id'] > 0) {
									//$query3 = "UPDATE vicidial_list SET status='PU' WHERE lead_id='".$agents['lead_id']."'";
									$astDB->where('lead_id', $agents['lead_id']);
									$rslt3  			= $astDB->update('vicidial_list', ['status' => 'PU']);
								}

								if ($agents['dispo_epoch'] < 1) {
									$updatethis = is_array($updatethis ?? null) ? $updatethis : [];
									$agents['talk_sec'] = ($thedate-$agents['talk_epoch']);
									$updatefields 		= array_merge([
										'dispo_epoch'		=> $thedate,
										'talk_sec'			=> $agents['talk_sec']],
										$updatethis
									);
								} else {
									if ($agents['dispo_epoch'] < 1) {
										$agents['dispo_sec'] = ($thedate-$agents['dispo_epoch']);
										$updatefields 	= [
											'dispo_sec'		=> $agents['dispo_sec']
										];
									}
								}
							}
						}

						if ($updatefields !== []) {
							$astDB->where('agent_log_id', $agents['agent_log_id']);
							$rslt4 = $astDB->update('vicidial_agent_log', $updatefields, 1);
						}
					}

					##### Hangup existing channels
					$StarTtimE = date("U");
					$NOW_TIME = date("Y-m-d H:i:s");
					$extension = $Vliveagent['extension'] ?? '';
					$astDB->where('server_ip', $agents['server_ip']);
					$astDB->where('channel', "$extension%", 'like');
					$astDB->orderBy('channel');
					$query = $astDB->getOne('live_sip_channels', 'channel');
					$agent_channel = '';
					if ($astDB->getRowCount() > 0) {
						$agent_channel = $query['channel'];
						$insertData = [
							'man_id' => '',
							'uniqueid' => '',
							'entry_date' => $NOW_TIME,
							'status' => 'NEW',
							'response' => 'N',
							'server_ip' => $agents['server_ip'],
							'channel' => '',
							'action' => 'Hangup',
							'callerid' => "ULGH3459$StarTtimE",
							'cmd_line_b' => "Channel: $agent_channel",
							'cmd_line_c' => '',
							'cmd_line_d' => '',
							'cmd_line_e' => '',
							'cmd_line_f' => '',
							'cmd_line_g' => '',
							'cmd_line_h' => '',
							'cmd_line_i' => '',
							'cmd_line_j' => '',
							'cmd_line_k' => ''
						];
						$rslt = $astDB->insert('vicidial_manager', $insertData);
					}

					//$sql_getsessID = "SELECT agent_session_id FROM go_agent_sessions WHERE sess_agent_user='$user_name';";
					$astDB->where('sess_agent_user', $user_name);
					$fetch_sessID 						= $astDB->getOne('go_agent_sessions', 'agent_session_id');
					//$fetch_sessID = mysqli_fetch_array($query_sessID);

					//$query5 = "DELETE FROM vicidial_live_agents WHERE user='".$agents['user']."' LIMIT 1;";
					$astDB->where('user', $agents['user']);
					$rslt5  							= $astDB->delete('vicidial_live_agents', 1);
					//$query6 = "DELETE FROM go_agent_sessions WHERE sess_agent_user='".$agents['user']."' LIMIT 1;";
					$astDB->where('sess_agent_user', $agents['user']);
					$rslt6  							= $astDB->delete('go_agent_sessions', 1);

					//insert to user_log
					//$query7 = "INSERT INTO vicidial_user_log(user, event, campaign_id, event_date, user_group, server_ip, session_id) VALUE('".$agents['user']."', 'FORCE-LOGOUT', '".$agents['campaign_id']."', '".$NOW_TIME."', '".$agents['user_group']."', '".$log_ip."', '".$fetch_sessID['agent_session_id']."');";
					$insertData 						= [
						'user'								=> $agents['user'],
						'event' 							=> 'FORCE-LOGOUT',
						'campaign_id' 						=> $agents['campaign_id'],
						'event_date' 						=> $NOW_TIME,
						'user_group' 						=> $agents['user_group'],
						'server_ip' 						=> $log_ip,
						'session_id' 						=> $fetch_sessID['agent_session_id']
					];

					$rslt7  							= $astDB->insert('vicidial_user_log', $insertData);
					$log_id 							= log_action($goDB, 'LOGOUT', $log_user, $log_ip, "User $log_user used emergency log out on $user_name", $log_group);

					$apiresults 						= [
						"result" 							=> "success"
					];
				} else {
					//$query7 = "SELECT * FROM go_agent_sessions WHERE sess_agent_user='$user_name';";
					$astDB->where('sess_agent_user', $user_name);
					$VliveagentSess 					= $astDB->getOne('go_agent_sessions');
					//$VliveagentSess = mysqli_fetch_array($VliveagentSess, MYSQLI_ASSOC);

					if (!empty($VliveagentSess)) {
						//$query8 = "DELETE FROM go_agent_sessions WHERE sess_agent_user='$user_name';";
						$astDB->where('sess_agent_user', $user_name);
						$rslt8  						= $astDB->delete('go_agent_sessions');

						//$query7 = "INSERT INTO vicidial_user_log(user, event, campaign_id, event_date, user_group, server_ip, session_id) VALUE('".$user_name."', 'FORCE-LOGOUT', '".$agents['campaign_id']."', '".$NOW_TIME."', '".$agents['user_group']."', '".$log_ip."', '".$VliveagentSess['agent_session_id']."');";
						$insertData 					= [
							'user' 							=> $user_name,
							'event' 						=> 'FORCE-LOGOUT',
							'campaign_id' 					=> $agents['campaign_id'],
							'event_date' 					=> $NOW_TIME,
							'user_group' 					=> $agents['user_group'],
							'server_ip' 					=> $log_ip,
							'session_id' 					=> $VliveagentSess['agent_session_id']
						];

						$rslt7  						= $astDB->insert('vicidial_user_log', $insertData);

						$log_id 						= log_action($goDB, 'LOGOUT', $log_user, $log_ip, "User $log_user used emergency log out on $user_name", $log_group);
						$apiresults 					= [
							"result" 						=> "success"
						];
					} else {
						$apiresults 					= [
							"result" 						=> "Error: Agent $user_name is not logged in"
						];
					}
				}
			} else {
				$apiresults 							= [
					"result" 								=> "Error: Set parameter goUserAgent"
				];
			}
		} else {
			$err_msg 									= error_handle("10001");
			$apiresults 								= [
				"code" 										=> "10001",
				"result" 									=> $err_msg
			];
		}
	}

?>
