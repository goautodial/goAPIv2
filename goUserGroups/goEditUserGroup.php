<?php
/**
 * @file        goEditUserGroup.php
 * @brief       API to edit specific User Group
 * @copyright   Copyright (C) GOautodial Inc.
 * @author      Original Author <alex@goautodial.com>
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
**/

    include_once (__DIR__ . "/goAPI.php");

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


    // POST or GET Variables
    $user_group 										= $astDB->escape(($_REQUEST['user_group'] ?? ''));
    $group_name 										= $astDB->escape(($_REQUEST['group_name'] ?? ''));
    $group_level 										= $astDB->escape(($_REQUEST['group_level'] ?? ''));
    $allowed_campaigns 									= ($_REQUEST['allowed_campaigns'] ?? '');
    $allowed_usergroups 								= ($_REQUEST['allowed_usergroups'] ?? '');
	$permissions										= ($_REQUEST['permissions'] ?? '');
    $forced_timeclock_login 							= strtoupper((string) $astDB->escape(($_REQUEST['forced_timeclock_login'] ?? '')));
    $shift_enforcement 									= strtoupper((string) $astDB->escape(($_REQUEST['shift_enforcement'] ?? '')));

    // Defaul Values
    $defFTL 											= [ "Y", "N", "ADMIN_EXEMPT" ];
    $defSE 												= [ "OFF", "START", "ALL" ];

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
	} elseif (empty($user_group) || is_null($user_group)) {
		$apiresults 									= [
			"result" 										=> "Error: User Group ID Not Defined."
		];
	} elseif (preg_match('/[\'^£$%&*()}{@#~?><>,|=_+¬-]/', (string) $user_group)){
        $apiresults 									= [
			"result" 										=> "Error: Special characters found in user_group"
		];
    } elseif (preg_match('/[\'^£$%&*()}{@#~?><>,|=_+¬-]/', (string) $group_name)){
        $apiresults 									= [
			"result" 										=> "Error: Special characters found in group_name"
		];
    } elseif ($group_level < 1 && $group_level != null || $group_level > 9 && $group_level != null) {
        $apiresults 									= [
			"result" 										=> "Error: Group Level Value should be in between 1 and 9"
		];
    } elseif (!in_array($forced_timeclock_login, (is_array($defFTL) ? $defFTL : [])) && $forced_timeclock_login != null) {
        $apiresults 									= [
			"result" 										=> "Error: Default value for forced_timeclock_login is Y, N or ADMIN_EXEMPT only."
		];
    } elseif (!in_array($shift_enforcement, (is_array($defSE) ? $defSE : [])) && $shift_enforcement != null) {
        $apiresults	 									= [
			"result" 										=> "Error: Default value for shift_enforcement is OFF, START or ALL only."
		];
    } else {
		// check if goUser and goPass are valid
		$fresults										= $astDB
			->where("user", $goUser)
			->where("pass_hash", $goPass)
			->getOne("vicidial_users", "user,user_level");

		$goapiaccess									= $astDB->getRowCount();
		$userlevel										= $fresults["user_level"];

		if ($goapiaccess > 0 && $userlevel > 7) {
			// set tenant value to 1 if tenant - saves on calling the checkIfTenantf function
			// every time we need to filter out requests
			$tenant										=  (checkIfTenant($log_group, $goDB)) ? 1 : 0;

			if ($tenant) {
				$astDB->where("user_group", $log_group);
			} else {
				if (strtoupper((string) $log_group) !== "ADMIN") {
					if ($userlevel > 8) {
						$astDB->where("user_group", $log_group);
					}
				}
			}

			$astDB->where("user_group", $user_group);
			$query 										= $astDB->getOne("vicidial_user_groups");

			if ($astDB->count > 0) {
				// Use the stored ID for reserved-group checks, including on case-insensitive databases.
				$user_group = $query['user_group'];
				//user_group, group_name, group_level, forced_timeclock_login, shift_enforcement
				if (is_null($allowed_usergroups) || empty($allowed_usergroups)) {
					$allowed_usergroups 				= $query["user_group"];
				}

				if (is_null($group_name)) {
					$group_name 						= $query["group_name"];
				}

				if (is_null($forced_timeclock_login)) {
					$forced_timeclock_login 			= $query["forced_timeclock_login"];
				}

				if (is_null($shift_enforcement)) {
					$shift_enforcement 					= $query["shift_enforcement"];
				}

				if (is_null($allowed_campaigns)) {
					$allowed_campaigns 					= $query["allowed_campaigns"];
				}

				$data 									= [
					"group_name" 							=> $group_name,
					"forced_timeclock_login" 				=> $forced_timeclock_login,
					"shift_enforcement" 					=> $shift_enforcement,
					"allowed_campaigns" 					=> $allowed_campaigns,
					"admin_viewable_groups" 				=> $allowed_usergroups
				];

				$astDB->where("user_group", $user_group);
				$q_update								= $astDB->update("vicidial_user_groups", $data);
				$log_id 								= log_action($goDB, 'MODIFY', $log_user, $log_ip, "Modified User Group: $user_group", $log_group, $astDB->getLastQuery());

				$goDB->where("user_group", $user_group);
				$querygo 								= $goDB->getOne("user_access_group");

				if ($goDB->count > 0) {
					if (is_null($group_level)) {
						$group_level 					= $querygo["group_level"];
					}

					if (strtoupper((string) $user_group) === 'ADMIN') {
						$submittedPermissions = json_decode((string) $permissions);
						$existingPermissions = json_decode((string) $querygo['permissions']);
						$bargeKeys = ['barge_listen', 'barge_barge', 'barge_whisper', 'barge_hijack'];
						$barge = is_object($submittedPermissions) ? ($submittedPermissions->barging ?? null) : null;
						$validBarge = is_object($barge) && count(get_object_vars($barge)) === count($bargeKeys);
						foreach ($bargeKeys as $key) {
							if (!is_object($barge) || !property_exists($barge, $key) || !in_array($barge->$key, ['Y', 'N'], true)) {
								$validBarge = false;
							}
						}
						$permissions = $querygo['permissions'];
						if ($validBarge && is_object($existingPermissions) && (!property_exists($existingPermissions, 'barging') || is_object($existingPermissions->barging)) && ($check_result ?? 0) === 1) {
							$actor = $astDB->where('user', $goUser)->getOne('vicidial_users', 'user,user_level,user_group,active');
							if (is_array($actor) && ($actor['user'] ?? null) === $goUser && (string) ($actor['user_level'] ?? '') === '9' && ($actor['user_group'] ?? null) === 'ADMIN' && ($actor['active'] ?? null) === 'Y') {
								$tenantRows = $goDB->where('tenant_id', 'ADMIN')->get('go_multi_tenant');
								if (is_array($tenantRows) && count($tenantRows) === 0 && $goDB->getLastError() === '') {
									if (!isset($existingPermissions->barging) || !is_object($existingPermissions->barging)) {
										$existingPermissions->barging = new stdClass();
									}
									foreach ($bargeKeys as $key) {
										$existingPermissions->barging->$key = $barge->$key;
									}
									$encodedPermissions = json_encode($existingPermissions);
									if ($encodedPermissions !== false) {
										$permissions = $encodedPermissions;
									}
								}
							}
						}
					} elseif (is_null($permissions) || strtoupper((string) $user_group) === 'AGENTS') {
						$permissions 					= $querygo["permissions"];
					} elseif (($_REQUEST['preserve_unsubmitted_permissions'] ?? '') === 'Y') {
						$existingPermissions = json_decode((string) $querygo['permissions'], true);
						$submittedPermissions = json_decode((string) $permissions, true);
						if (is_array($existingPermissions) && is_array($submittedPermissions)) {
							$permissions = json_encode(array_replace($existingPermissions, $submittedPermissions));
						}
					}

					$datago 							= [
						"group_level" 						=> $group_level,
						"permissions" 						=> $permissions
					];

					$goDB->where("user_group", $user_group);
					$qgo_update							= $goDB->update("user_access_group", $datago);
					$log_id 							= log_action($goDB, 'MODIFY', $log_user, $log_ip, "Modified User Group: $user_group", $log_group, $goDB->getLastQuery());
				}

				if (!$q_update) {
					$apiresults 						= [
						"result" 							=> "Error: Failed Update, Check your details"
					];
				} else {
					$apiresults 						= [
						"result" 							=> "success",
						"data" 								=> $q_update
					];
				}
			} else {
				$apiresults 							= [
					"result" 								=> "Error: User Group doesn't exist"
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
