<?php
 /**
 * @file 		goUploadMeJSON.php
 * @brief 		API for Uploading Leads
 * @copyright 	Copyright (C) GOautodial Inc.
 * @author		Jericho James Milo  <james@goautodial.com>
 * @author     	Chris Lomuntad  <chris@goautodial.com>
 * Security issue #10091 reported by Muhammad Subhan: https://goautodial.org/issues/10091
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

	// The dispatcher can accept empty credentials for a missing account; verify again.
	$uploadAccount = null;
	if (($check_result ?? 0) === 1 && !empty($goUser) && is_string($goPass ?? null) && $goPass !== '' && isset($astDB)) {
		$astDB->where('user', $goUser);
		$uploadAccount = $astDB->getOne('vicidial_users', 'user,user_level,user_group,pass,pass_hash');
	}
	$uploadAuthenticated = false;
	if (is_array($uploadAccount) && ($uploadAccount['user'] ?? '') === $goUser && is_array($system_settings ?? null) && isset($system_settings['pass_hash_enabled'])) {
		if ($system_settings['pass_hash_enabled'] > 0) {
			$hash = $uploadAccount['pass_hash'] ?? '';
			$uploadAuthenticated = is_string($hash) && preg_match('/^\$2y\$/', $hash) && (password_verify($goPass, $hash) || hash_equals($hash, $goPass));
		} else {
			$storedPass = $uploadAccount['pass'] ?? '';
			$uploadAuthenticated = is_string($storedPass) && $storedPass !== '' && hash_equals($storedPass, $goPass);
		}
	}
	$uploadGroup = is_array($uploadAccount) ? ($uploadAccount['user_group'] ?? '') : '';
	if (!$uploadAuthenticated || (int) ($uploadAccount['user_level'] ?? 0) <= 7 || !is_string($uploadGroup) || $uploadGroup === '') {
		$apiresults = ['result' => 'error', 'message' => 'Upload access denied.'];
		return;
	}
	$log_user = $goUser;
	$log_group = $uploadGroup;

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


	ini_set('memory_limit','1024M');
	ini_set('upload_max_filesize', '6000M');
	ini_set('post_max_size', '6000M');

	$goDupcheck = $astDB->escape(($_REQUEST["goDupcheck"] ?? ''));
	$jsonDataRequest = json_decode(($_REQUEST['jsonData'] ?? ''), true);
	$jsonDataPost = (array) json_decode(file_get_contents('php://input'), TRUE);

	if(!empty($jsonDataRequest)){
		$jsonData = $jsonDataRequest;
	}else{
		$jsonData = $jsonDataPost;
	}
	$list_id = $jsonData['list_id'] ?? '';
	if ((!is_string($list_id) && !is_int($list_id)) || !preg_match('/^[0-9]+$/D', (string) $list_id)) {
		$apiresults = ['result' => 'error', 'message' => 'Invalid list ID.'];
		return;
	}
	$list_id = (string) $list_id;
	$astDB->where('list_id', $list_id);
	if (strtoupper($uploadGroup) !== 'ADMIN') {
		$astDB->where('user_group', $uploadGroup);
	}
	$uploadList = $astDB->getOne('vicidial_lists', 'list_id');
	if (!is_array($uploadList) || !isset($uploadList['list_id'])) {
		$apiresults = ['result' => 'error', 'message' => 'List not found or access denied.'];
		return;
	}
	$leads = is_array($jsonData['leads'] ?? null) ? $jsonData['leads'] : [];
	// Validate the entire batch before writing any lead or custom field.
	foreach ($leads as $lead) {
		foreach ((is_array($lead['fields'] ?? null) ? $lead['fields'] : []) as $field) {
			if (is_array($field) && ($field['FieldName'] ?? '') === 'list_id' && ($field['FieldType'] ?? '') !== 'custom') {
				$value = $field['FieldValue'] ?? null;
				if ((!is_string($value) && !is_int($value)) || (string) $value !== $list_id) {
					$apiresults = ['result' => 'error', 'message' => 'Lead list ID does not match the selected list.'];
					return;
				}
			}
		}
	}
	$baseFields = ["lead_id", "entry_date", "status", "vendor_lead_code", "list_id", "gmt_offset_now", "phone_code", "phone_number", "title", "first_name", "middle_initial", "last_name", "address1", "address2", "address3", "city", "state", "province", "postal_code", "country_code", "gender", "date_of_birth", "alt_phone", "email", "security_phrase", "comments", "entry_list_id"];

	$resultOfInserts = [];
	$leadsNotSaved = [];

	//$queryGetCustomFields = "SELECT column_name FROM information_schema.columns WHERE table_name='custom_$list_id';";
	$customFields = [];

	// Match the CSV uploader's timezone inputs before calculating lead GMT offsets.
	$isdst = date('I');
	$query = $astDB->getOne('servers', 'local_gmt');
	$serverGmt = is_array($query) ? ($query['local_gmt'] ?? '') : '';
	if ($serverGmt !== '') {
		$LOCAL_GMT_OFF_STD = (float) $serverGmt + ($isdst ? 1 : 0);
	} else {
		$LOCAL_GMT_OFF_STD = (float) date('Z') / 3600;
	}
	$Shour = (int) date('H');
	$Smin = (int) date('i');
	$Ssec = (int) date('s');
	$Smon = (int) date('m');
	$Smday = (int) date('d');
	$Syear = (int) date('Y');
	$postalgmt = '';

	$astDB->where('table_name', "custom_$list_id");
	$sqlCF = $astDB->get('information_schema.columns', null, 'column_name');

	foreach ((is_array($sqlCF) ? $sqlCF : []) as $fresults){
		$columnName = is_array($fresults) ? (string) ($fresults['column_name'] ?? '') : '';
		if ($columnName !== '' && preg_match('/^[A-Za-z0-9_]+$/', $columnName)) {
			$customFields[] = $columnName;
		}
	}
	foreach($leads as $lead){
		$leadsFields = $lead['fields'];
		$insertFields = [];
		$insertValues = [];
		$insertCustomFields = [];
		$insertCustomValues = [];
		$lead_id = "";
		$phone_number = '';
		$phone_code = '';
		$state = '';
		$postal_code = '';
		foreach((is_array($leadsFields) ? $leadsFields : []) as $fields){
			$fieldName = (string) ($fields['FieldName'] ?? '');
			$fieldType = (string) ($fields['FieldType'] ?? '');
			$fieldValue = (string) ($fields['FieldValue'] ?? '');
			if(in_array($fieldName, (is_array($baseFields) ? $baseFields : [])) && $fieldType != "custom"){
				$insertFields[] = $fieldName;
				if($fieldName == "phone_code"){
					if($fieldValue !== ''){
						$insertValues[] = $fieldValue;
						$phone_code = $fieldValue;
					}else{
						$insertValues[] = 1;
						$phone_code = '';
					}
				}else{
					$insertValues[] = $fieldValue;
				}

				if($fieldName == "state"){
					if($fieldValue !== ''){
						$state = $fieldValue;
					}else{
						$state = '';
					}
				}

				if($fieldName == "phone_number"){
					if($fieldValue !== ''){
						$phone_number = $fieldValue;
					}else{
						$phone_number = '';
					}
				}

				if($fieldName == "postal_code"){
					if($fieldValue !== ''){
						$postal_code = $fieldValue;
					}else{
						$postal_code = '';
					}
				}
			}else{
				if(in_array($fieldName, (is_array($customFields) ? $customFields : []), true)){
					$insertCustomFields[] = '`' . str_replace('`', '``', $fieldName) . '`';
					$insertCustomValues[] = $astDB->escape($fieldValue);
				}

			}

			if($fieldName == "lead_id"){
				$lead_id = $fieldValue;
			}
		}
		$USarea = substr((string) $phone_number, 0, 3);
		$gmt_offset = lookup_gmt($astDB, $phone_code,$USarea,$state,$LOCAL_GMT_OFF_STD,$Shour,$Smin,$Ssec,$Smon,$Smday,$Syear,$postalgmt,$postal_code);
		if(!in_array('gmt_offset_now', $insertFields, true)){
			$insertFields[] = "gmt_offset_now";
			$insertValues[] = $gmt_offset;
		}

	// ARRAY TO STRING
	/*
		// Base fields and values
		$insertFields = implode(",", $insertFields);
    	$insertValues = implode(",", $insertValues);
    	// Custom Fields and Values
    	$insertCustomFields = implode(",", $insertCustomFields);
    	$insertCustomValues = implode(",", $insertCustomValues);

    	// INSERT TO DATABASE
    	// insert to vicidial_list
    	if(strpos($insertFields, 'phone_code') !== false){
    		$phone_code_field = "";
    		$phone_code_value = "";
    	}else{
    		$phone_code_field = ", `phone_code`";
    		$phone_code_value = ", '1'";
    	}
    	*/

	/* RAWQUERY INSERT FAIL
    	$insertListQuery = "INSERT INTO vicidial_list (`list_id`, `status`, $insertFields{$phone_code_field}) VALUES ('$list_id', 'NEW', $insertValues{$phone_code_value});";
    	$resultInsertList = $astDB->rawQuery($insertListQuery) or die($astDB->getLastQuery());
	*/
	$fixData = [];
    $counter = (is_countable($insertFields) ? count($insertFields) : 0);
	for($i = 0; $i < $counter; $i++){
		$fixData[$insertFields[$i]] = $insertValues[$i];
	}
	$defaultData = [
		"list_id" => $list_id,
		"status" => "NEW",
	];
	$insertData = array_merge($defaultData, $fixData);
	$insertData['list_id'] = $list_id;
	$resultInsertList = $astDB->insert("vicidial_list", $insertData);
    	if($resultInsertList){
    		//true
    		$resultOfInserts[] = "ok";
    		//$getLastInserted = "SELECT lead_id FROM vicidial_list ORDER BY lead_id DESC LIMIT 1;";
			$astDB->orderBy('lead_id', 'desc');
	    	$resultLastInserted = $astDB->getOne('vicidial_list', 'lead_id');
			$LastID = $resultLastInserted['lead_id'];
    	}else{
    		$resultOfInserts[] = "error";
    		$leadsNotSaved[] = ["fields" => $insertFields, "value" => $insertValues];
    	}

    	if($insertCustomFields !== [] && $insertCustomValues !== []){
    		// insert to custom_$list_id
    		$insertCustomFields = implode(',', $insertCustomFields);
    		$insertCustomValues = "'" . implode("','", $insertCustomValues) . "'";
    		$insertCustomFieldQuery = "INSERT INTO `custom_$list_id`(`lead_id`, $insertCustomFields) VALUES('$LastID', $insertCustomValues);";
	    	$resultInsertCustomField = $astDB->rawQuery($insertCustomFieldQuery);
	    	// array_push($resultOfInserts, $insertCustomFieldQuery);
	    	// array_push($resultOfInserts, $resultInsertCustomField);
	    	if($resultInsertCustomField){
	    		//true
	    		$resultOfInserts[] = "ok";
	    	}else{
	    		$resultOfInserts[] = "error";
	    		$leadsNotSaved[] = ["fields" => $insertCustomFields, "value" => $insertCustomValues];
	    	}
    	}

	}
	// print_r($resultOfInserts);die;
	if(in_array("error", (is_array($resultOfInserts) ? $resultOfInserts : []))){
		$apiresults = ["result" => "error", "message" => "Uploading Leads interrupted due too some errors. Please contact administrator.", "LeadNotSaved" => $leadsNotSaved];
		$log_id = log_action($goDB, 'UPLOAD', $log_user, $log_ip, "Error in uploading leads on List ID $list_id", $log_group);
	}else{
		$apiresults = ["result" => "success", "message" => "Uploading Leads success!"];
		$log_id = log_action($goDB, 'UPLOAD', $log_user, $log_ip, "Successfully uploaded leads on List ID $list_id", $log_group);
	}
?>
