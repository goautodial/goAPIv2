<?php
/**
 * @file 		goGetVoicemailinfo.php
 * @brief 		API for getting voicemail details
 * @copyright 	Copyright (c) 2018 GOautodial Inc.
 * @author		Demian Lizandro A. Biscocho
 * @author		Alexander Jim Abenoja
 * @author     	Jeremiah Sebastian Samatra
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
		exit;
	}
	include_once (__DIR__ . "/goAPI.php");
	require_once __DIR__ . '/voicemailAuthorization.php';
	$voicemailGroup = voicemailAuthorizedGroup($astDB, $goDB, $goUser ?? null, $check_result ?? null, 'voicemail_read');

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


	### POST or GET Variables
	$voicemail_id 						= $astDB->escape(($_REQUEST["voicemail_id"] ?? ''));
	$active								= $astDB->escape(($_REQUEST['active'] ?? ''));

	### Default values
    $defActive 							= [
		"Y",
		"N"
	];

	if ($voicemailGroup === false){
		$apiresults 					= [
			"result" 						=> "Error: Permission denied."
		];
	} elseif ($voicemail_id == null || strlen((string) $voicemail_id) < 3) {
		$apiresults 					= [
			"result" 						=> "Error: Set a value for Voicemail ID."
		];
	} elseif (!in_array($active, (is_array($defActive) ? $defActive : [])) && $active != null) {
		$apiresults 					= [
			"result" 						=> "Error: Default value for active is Y or N only."
		];
	} else {
		voicemailScope($astDB, $voicemailGroup);

		$astDB->where("voicemail_id", $voicemail_id);
		$astDB->orderBy("voicemail_id", "desc");
		$rsltv 							= $astDB->getOne("vicidial_voicemail");
		//$log_id 						= log_action($goDB, "VIEW", $log_user, $log_ip, "Viewed voicemail ID: $carrier_id", $astDB->getLastQuery());

		if ($astDB->count > 0 && is_array($rsltv)) {
			unset($rsltv['pass']);
			$apiresults 				= [
				"result" 					=> "success",
				"data"						=> $rsltv
			];
		} else {
			$apiresults 				= [
				"result" 					=> "Error: Empty."
			];
		}
	}
?>
