<?php
/**
 * @file 		goAddVoicemail.php
 * @brief 		API for adding voicemails
 * @copyright 	Copyright (c) 2018 GOautodial Inc.
 * @author		Demian Lizandro A. Biscocho
 * @author     	Chris Lomuntad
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
	$voicemailGroup = voicemailAuthorizedGroup($astDB ?? null, $goDB ?? null, $goUser ?? null, $check_result ?? null, 'voicemail_create');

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
	// PINs must come from the POST body, never the query string.
	$pass = $_POST['pass'] ?? '';
	$invalidPinRequest = ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !is_string($pass) ||
		(isset($_GET['pass']) && $_GET['pass'] !== '') ||
		(isset($_REQUEST['pass']) && $_REQUEST['pass'] !== '' && !array_key_exists('pass', $_POST));
	$fullname 							= $astDB->escape(($_REQUEST['fullname'] ?? ''));
	$email 								= $astDB->escape(($_REQUEST['email'] ?? ''));
	$user_group 						= $astDB->escape(($_REQUEST['user_group'] ?? ''));
	$active 							= $astDB->escape(strtoupper(($_REQUEST['active'] ?? '')));

	### Default values
    $defActive 							= [
		"Y",
		"N"
	];


	### ERROR CHECKING
	if ($voicemailGroup === false || $voicemailGroup === '---ALL---' || $user_group === '' || $user_group === '---ALL---' || ($voicemailGroup !== null && $user_group !== $voicemailGroup)){
		$apiresults = ["result" => "Error: Permission denied."];
	} elseif ($invalidPinRequest) {
		$apiresults = ["result" => "Error: Voicemail creation requires POST without a query-string PIN."];
	} elseif ($voicemail_id == null || strlen((string) $voicemail_id) < 3) {
		$apiresults 					= [
			"result" 						=> "Error: Set a value for Voicemail ID."
		];
	} elseif (preg_match('/[\'^£$%&*()}{@#~?><>,|=_+¬-]/', (string) $voicemail_id)) {
		$apiresults 					= [
			"result" 						=> "Error: Special characters found in voicemail ID"
		];
	} elseif (preg_match('/[\'^£$%&*()}{@#~?><>,|=_+¬-]/', (string) $fullname) || $fullname == null) {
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
	} else {

		if ($voicemailGroup === null) {
			$astDB->where('user_group', $user_group);
			$group = $astDB->getOne('vicidial_user_groups', 'user_group');
			if (!is_array($group) || ($group['user_group'] ?? null) !== $user_group) {
				$apiresults = ['result' => 'Error: Invalid user group.'];
				return;
			}
		}
		$astDB->where("voicemail_id", $voicemail_id);
		$astDB->getOne("vicidial_voicemail");

		if ($astDB->count > 0) {
			$apiresults 				= [
				"result" 					=> "Error: Add failed, Duplicate voicemail ID found!"
			];
		} else {
			$data						= [
				'voicemail_id' 				=> $voicemail_id,
				'pass' 						=> $pass,
				'fullname' 					=> $fullname,
				'active' 					=> $active,
				'email' 					=> $email,
				'user_group' 				=> $user_group
			];

			$q_insert					= $astDB->insert('vicidial_voicemail', $data);
			if($q_insert){
				$log_id = log_action($goDB, 'ADD', $goUser, $_SERVER['REMOTE_ADDR'] ?? '', "Added new voicemail. ID: $voicemail_id", $voicemailGroup ?? 'ADMIN');
				rebuildconfQuery($astDB);

				$apiresults 			= [
					"result" 				=> "success",
					"data" 					=> $q_insert
				];
			} else {
				$apiresults				= [
					"result" 				=> "Error: Add failed, check your details"
				];
			}
		}
	}

?>
