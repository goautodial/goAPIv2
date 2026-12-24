<?php
/**
 * @file 		goDeleteVoicemail.php
 * @brief 		API for editing Voicemails
 * @copyright 	Copyright (c) 2018 GOautodial Inc.
 * @author		Demian Lizandro A. Biscocho
 * @author     	Chris Lomuntad
 * @author		Jeremiah Sebastian Samatra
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
	$voicemailGroup = voicemailAuthorizedGroup($astDB ?? null, $goDB ?? null, $goUser ?? null, $check_result ?? null, 'voicemail_delete');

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
	$voicemail_id 						= $astDB->escape(($_REQUEST['voicemail_id'] ?? ''));

	### ERROR CHECKING
	if ($voicemailGroup === false || $voicemailGroup === '---ALL---'){
		$apiresults = ["result" => "Error: Permission denied."];
	} elseif ($voicemail_id == null) {
		$apiresults 					= [
			"result" 						=> "Error: Set a value for Voicemail ID."
		];
	} else {
		if ($voicemailGroup !== null) {
			$astDB->where('user_group', $voicemailGroup);
		}
		// check voicemail ID if valid
		$astDB->where('voicemail_id', $voicemail_id);
		$astDB->getOne('vicidial_voicemail');

		if ($astDB->count > 0) {
			if ($voicemailGroup !== null) {
				$astDB->where('user_group', $voicemailGroup);
			}
			$astDB->where('voicemail_id', $voicemail_id);
			$deleted = $astDB->delete('vicidial_voicemail');

			if ($deleted && $astDB->count > 0) {
				$log_id = log_action($goDB, 'DELETE', $goUser, $_SERVER['REMOTE_ADDR'] ?? '', "Deleted Voicemail ID: $voicemail_id", $voicemailGroup ?? 'ADMIN');
				$apiresults = ["result" => "success"];
			} else {
				$apiresults = ["result" => "Error: Delete failed."];
			}
		} else {
			$apiresults 				= [
				"result" 					=> "Error: Voicemail doesn't exist."
			];
		}
	}
?>
