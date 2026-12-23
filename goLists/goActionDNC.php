<?php
/**
 * @file        goActionDNC.php
 * @brief       API to Add or Delete DNC
 * @copyright   Copyright (C) GOautodial Inc.
 * @author      Alexander Jim Abenoja  <alex@goautodial.com>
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

    if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
        http_response_code(403);
        exit('Direct access denied');
    }

    // Security issue reported by Muhammad Subhan (issue number unknown).
    // Request-supplied session and group values are not authentication evidence.
    $account = null;
    if (($check_result ?? null) === 1 && is_string($goUser ?? null) && $goUser !== '' && is_string($goPass ?? null) && $goPass !== '' && is_array($system_settings ?? null) && isset($system_settings['pass_hash_enabled'])) {
        $account = $astDB->where('user', $goUser)->getOne('vicidial_users', 'user,user_level,user_group,pass,pass_hash');
    }
    $valid = false;
    if (is_array($account) && ($account['user'] ?? null) === $goUser && (int) ($account['user_level'] ?? 0) > 7 && is_string($account['user_group'] ?? null) && $account['user_group'] !== '') {
        if ($system_settings['pass_hash_enabled'] > 0) {
            $hash = $account['pass_hash'] ?? '';
            $valid = is_string($hash) && preg_match('/^\$2y\$/', $hash) && (password_verify($goPass, $hash) || hash_equals($hash, $goPass));
        } else {
            $password = $account['pass'] ?? '';
            $valid = is_string($password) && $password !== '' && hash_equals($password, $goPass);
        }
    }
    if (!$valid) {
        $apiresults = ['code' => '10001', 'result' => error_handle('10001')];
        return;
    }
    $log_user = $account['user'];
    $log_group = $account['user_group'];
    $log_ip = is_string($_SERVER['REMOTE_ADDR'] ?? null) ? $_SERVER['REMOTE_ADDR'] : '';

    $requestedCampaign = $_REQUEST['campaign_id'] ?? '';
    $requestedStage = $_REQUEST['stage'] ?? '';
    if (!is_string($requestedCampaign) || !is_string($requestedStage)) {
        $apiresults = ['code' => '40001', 'result' => error_handle('40001')];
        return;
    }
    if ($requestedStage === 'DELETE') {
        $groupAccess = $goDB->where('user_group', $log_group)->getOne('user_access_group', 'permissions');
        $permissions = json_decode($groupAccess['permissions'] ?? '', true);
        if (($permissions['list']['list_delete'] ?? null) !== 'D') {
            $apiresults = ['code' => '10001', 'result' => error_handle('10001')];
            return;
        }
        if ($requestedCampaign === '' || $requestedCampaign === 'INTERNAL') {
            if ($log_group !== 'ADMIN' || (int) $account['user_level'] < 9 || ($_POST['confirm_global_delete'] ?? null) !== '1') {
                $apiresults = ['code' => '10001', 'result' => error_handle('10001')];
                return;
            }
        }
    }
    if ($requestedCampaign !== '' && $requestedCampaign !== 'INTERNAL') {
        $campaign = $astDB->where('campaign_id', $requestedCampaign)->where('user_group', $log_group)->getOne('vicidial_campaigns', 'campaign_id');
        if (!is_array($campaign) || ($campaign['campaign_id'] ?? null) !== $requestedCampaign) {
            $apiresults = ['code' => '10001', 'result' => error_handle('10001')];
            return;
        }
    } elseif ($requestedCampaign === '' && $requestedStage !== 'DELETE') {
        $apiresults = ['code' => '40001', 'result' => error_handle('40001')];
        return;
    }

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



	$campaign_id 										= $astDB->escape(($_REQUEST['campaign_id'] ?? ''));
	$phone_numbers										= rawurldecode(($_REQUEST['phone_numbers'] ?? ''));
	$phone_numbers										= explode("\r\n", (string) ($phone_numbers ?? ''));
	//$phone_numbers 									= str_replace(" ", "\n", rawurldecode($astDB->escape(($_REQUEST['phone_numbers'] ?? ''))));
	$stage 												= $astDB->escape(($_REQUEST['stage'] ?? ''));
	//$cnt 												= 0;

	// Error Checking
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

	} elseif ($phone_numbers === [] || is_null($phone_numbers)) {
		$err_msg 										= error_handle("40001");
        $apiresults 									= [
			"code" 											=> "40001",
			"result" 										=> $err_msg
		];
    } else {
		if ($valid) {
			if ($stage == "ADD") {
				$error_count							= 0;

				foreach ($phone_numbers as $phone_number) {
					$dnc								= $phone_number;
					if ($campaign_id == "INTERNAL" && $log_group == "ADMIN") {
						$astDB->where('phone_number', $dnc);
						$idnc 							= $astDB->getOne('vicidial_dnc', 'phone_number');

						if ($idnc) {
							$error_count 				= 1;
						} else {
							$astDB->insert( 'vicidial_dnc', [ 'phone_number' => $dnc] );

							$log_id 					= log_action($goDB, $stage, $log_user, $log_ip, "$dnc added to internal DNC list", $log_group);
						}
					} elseif ($campaign_id == "INTERNAL" && $log_group != "ADMIN") {
						$error_count 					= 2;
					} elseif ($campaign_id != "INTERNAL") {
						$cdnc_exist 					= $astDB
							->where('phone_number', $dnc)
							->where('campaign_id', $campaign_id)
							->get('vicidial_campaign_dnc');

						if ($astDB->count <= 0) {
							$error_count 				= 0;
							$data						= [
								'phone_number' 				=> $dnc,
								'campaign_id'				=> $campaign_id
							];

							$astDB->insert('vicidial_campaign_dnc', $data);

							$log_id 					= log_action($goDB, $stage, $log_user, $log_ip, "$dnc added to internal DNC list", $log_group);
						} else {
							$error_count 				= 1;
						}
					}

					if ( $error_count === 0 ) {
						$apiresults 					=  [
							"result" 						=> "success"
						];
					}

					if ( $error_count === 1 ) {
						$err_msg 						= error_handle( "10116", " internal DNC list" );
						$apiresults 					= [
							"code" 							=> "10116",
							"result" 						=> $err_msg
						];
					}

					if ( $error_count === 2 ) {
						$err_msg 						= error_handle( "10001", "Insufficient permision. You must belong to the ADMIN user group" );
						$apiresults 					= [
							"code" 							=> "10001",
							"result" 						=> $err_msg
						];
					}
				}
			}

			if ($stage == "DELETE") {
                    $deletedCount = 0;
                    $apiresults = ['result' => 'success'];
                    foreach ($phone_numbers as $dnc) {
                        $globalList = $campaign_id === 'INTERNAL' || $campaign_id === '';
                        $table = $globalList ? 'vicidial_dnc' : 'vicidial_campaign_dnc';
                        $astDB->where('phone_number', $dnc);
                        if (!$globalList) {
                            $astDB->where('campaign_id', $campaign_id);
                        }
                        // delete() does not expose affected rows. Query immediately
                        // on the same connection, before issuing any other query.
                        $unknownOutcome = false;
                        try {
                            $deleted = $astDB->delete($table);
                            $rows = $deleted ? $astDB->query('SELECT ROW_COUNT() AS affected_rows') : null;
                            $affected = $rows[0]['affected_rows'] ?? null;
                            $unknownOutcome = $deleted && (!is_numeric($affected) || (int) $affected < 0);
                        } catch (\Throwable $exception) {
                            $deleted = false;
                            $affected = null;
                            $unknownOutcome = true;
                        }
                        if (!$deleted || $unknownOutcome || (int) $affected === 0) {
                            $missing = $deleted && !$unknownOutcome;
                            $apiresults = [
                                'code' => $missing ? '10117' : '40001',
                                'result' => $missing ? error_handle('10117') : 'Error: Unable to verify DNC deletion.',
                                'deleted_count' => $deletedCount,
                                'partial' => $deletedCount > 0 || $unknownOutcome,
                                'outcome_unknown' => $unknownOutcome,
                            ];
                            break;
                        }
                        $deletedCount++;
                        $details = $globalList ? "$dnc removed from internal DNC list" : "$dnc removed from campaign ID: $campaign_id DNC list";
                        log_action($goDB, $stage, $log_user, $log_ip, $details, $log_group);
                    }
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
