<?php
/**
 * @file 		goEditVoicemail.php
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
	$voicemailGroup = voicemailAuthorizedGroup($astDB, $goDB, $goUser ?? null, $check_result ?? null, 'voicemail_update');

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
	$pass = $_POST['pass'] ?? '';
	$invalidPinRequest = !is_string($pass) ||
		(isset($_GET['pass']) && $_GET['pass'] !== '') ||
		(($pass !== '' || (isset($_REQUEST['pass']) && $_REQUEST['pass'] !== '')) &&
		 (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !array_key_exists('pass', $_POST)));
	$fullname 						= $astDB->escape(($_REQUEST["fullname"] ?? ''));
	$email 							= $astDB->escape(($_REQUEST["email"] ?? ''));
	$active 						= $astDB->escape(strtoupper(($_REQUEST["active"] ?? '')));
	$delete_vm_after_email 					= $astDB->escape(($_REQUEST["delete_vm_after_email"] ?? ''));
	$voicemail_greeting					= $astDB->escape(($_REQUEST["voicemail_greeting"] ?? ''));

	### Default values
    $defActive 							= [
		"Y",
		"N"
	];

	$defDelVM 							= [
		"N",
		"Y"
	];

	### ERROR CHECKING
	if ($voicemailGroup === false || $voicemailGroup === '---ALL---'){
		$apiresults 					= [
			"result" 						=> "Error: Permission denied."
		];
	} elseif ($invalidPinRequest) {
		$apiresults = ["result" => "Error: PIN changes require POST without a query-string PIN."];
	} elseif ($voicemail_id == null || strlen((string) $voicemail_id) < 3) {
		$apiresults 					= [
			"result" 						=> "Error: Set a value for Voicemail ID."
		];
	} elseif (preg_match("/[\"^£$%&*()}{@#~?><>,|=_+¬-]/", (string) $fullname) || $fullname == null) {
		$apiresults 					= [
			"result" 						=> "Error: Special characters found in fullname and must not be empty"
		];
	} elseif (!in_array($active, (is_array($defActive) ? $defActive : [])) && $active != null) {
		$apiresults 					= [
			"result" 						=> "Error: Default value for active is Y or N only."
		];
	} elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
		$apiresults 					= [
			"result" 						=> "Error: Invalid email format."
		];
	} elseif (!in_array($delete_vm_after_email, (is_array($defDelVM) ? $defDelVM : [])) && $delete_vm_after_email != null) {
		$apiresults 					= [
			"result" 						=> "Error: Default value for delete_vm_after_email is Y or N only."
		];
	} else {
		if ($voicemailGroup !== null) {
			$astDB->where('user_group', $voicemailGroup);
		}

		$astDB->where("voicemail_id", $voicemail_id);
		$query 							= $astDB->getOne("vicidial_voicemail");

		if ($astDB->count > 0 && is_array($query)) {

			$dataactive 			= $query["active"] ?? 'Y';
			$datafullname 			= $query["fullname"] ?? '';
			$dataemail 			= $query["email"] ?? '';
			$datadeleteVMemail 		= $query["delete_vm_after_email"] ?? 'N';
			$dataVM_greeting		= $query["voicemail_greeting"] ?? '';


			if ($active == null) {
				$active 				= $dataactive;
			}
			if ($fullname == null) {
				$fullname 				= $datafullname;
			}
			if ($email == null) {
				$email 					= $dataemail;
			}
			if ($delete_vm_after_email == null) {
				$delete_vm_after_email 	= $datadeleteVMemail;
			}
			if ($voicemail_greeting == null) {
                                $voicemail_greeting                     = $dataVM_greeting;
                        }

			$data 						= [

				"fullname" 					=> $fullname,
				"email" 					=> $email,
				"active" 					=> $active,
				"delete_vm_after_email" 			=> $delete_vm_after_email,
				"voicemail_greeting"				=> $voicemail_greeting
			];

			if ($pass !== '') {
				$data['pass'] = $pass;
			}
			if ($voicemailGroup !== null) {
				$astDB->where('user_group', $voicemailGroup);
			}
			$astDB->where("voicemail_id", $voicemail_id);
			$q_update					= $astDB->update("vicidial_voicemail", $data);
			if ($q_update) {
				$log_id = log_action($goDB, "MODIFY", $goUser, $_SERVER['REMOTE_ADDR'] ?? '', "Modified Voicemail ID: $voicemail_id", $voicemailGroup ?? 'ADMIN');
				rebuildconfQuery($astDB);

				$apiresults 			= [
					"result" 				=> "success",
					"data" 					=> $q_update
				];
			} else {
				$apiresults				= [
					"result" 				=> "Error: Add failed, check your details"
				];
			}

		} else {
			$apiresults 				= [
				"result" 					=> "Error: Voicemail doesn't exist"
			];
		}
	}
?>
