<?php
 /**
 * @file 		goUploadMe.php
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
	$uploadListId = $_REQUEST['goListId'] ?? '';
	if ((!is_string($uploadListId) && !is_int($uploadListId)) || !preg_match('/^[0-9]+$/D', (string) $uploadListId)) {
		$apiresults = ['result' => 'error', 'message' => 'Invalid list ID.'];
		return;
	}
	$astDB->where('list_id', (string) $uploadListId);
	if (strtoupper($uploadGroup) !== 'ADMIN') {
		$astDB->where('user_group', $uploadGroup);
	}
	$uploadList = $astDB->getOne('vicidial_lists', 'list_id');
	if (!is_array($uploadList) || !isset($uploadList['list_id'])) {
		$apiresults = ['result' => 'error', 'message' => 'List not found or access denied.'];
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


	ini_set('memory_limit','2048M');
	ini_set('upload_max_filesize', '600M');
	ini_set('post_max_size', '600M');
    ini_set('max_execution_time', 3600);

	//ini_set('display_errors', 1);
	//error_reporting(E_ALL);

	if (empty($_FILES['goFileMe']['tmp_name']) || !is_uploaded_file($_FILES['goFileMe']['tmp_name'])) {
		$apiresults = [
			'result' => 'error',
			'message' => 'No upload file was provided.',
			'duplicates' => []
		];
		return;
	}

	$thefile = $_FILES['goFileMe']['tmp_name'];
	$theList = (string) $uploadListId;
	$goDupcheck = $astDB->escape(($_REQUEST["goDupcheck"] ?? ''));
	$goCountInsertedLeads = 0;
	$counter = 0;
	$default_delimiter = ",";
	$delimiters = [];
	$phone_code_override = $astDB->escape(($_REQUEST["phone_code_override"] ?? ''));

	$lead_mapping = NULL;
	if(!empty($_REQUEST["lead_mapping"]))
		$lead_mapping = $astDB->escape(($_REQUEST["lead_mapping"] ?? ''));

	$alex = [];
	$goGetCheckcustomFieldNamesCorrect = ""; //constant

	// path where your CSV file is located
	define('CSV_PATH','/tmp/');

	// Name of your CSV file
	//$csv_file = CSV_PATH . "$thefile";
	$csv_file = $thefile;

	// REPLACE DELIMITER to SEMI-COLON -- CUSTOMIZATION!!!!!
	if(!empty($_REQUEST["custom_delimiter"]) && isset($_REQUEST["custom_delimiter"])){
		//$default_delimiter = ($_REQUEST["custom_delimiter"] ?? '');

		$delimiters = explode(" ", ($_REQUEST["custom_delimiter"] ?? ''));
		$str = file_get_contents($csv_file);
		if ($str !== false) {
			$str1 = str_replace($delimiters, $default_delimiter, $str);
			file_put_contents($csv_file, $str1);
		}
	}

	// REGEX to prevent weird characters from ending up in the fields
	$field_regx = "/['\"`\\;]/";
	$field_regx = str_replace($delimiters, "", $field_regx);

	$isdst = date("I");
    $query = $astDB->getOne('servers', 'local_gmt');
    $asterisk_version = is_array($query) ? ($query['asterisk_version'] ?? '') : '';
    $DBSERVER_GMT = is_array($query) ? ($query['local_gmt'] ?? '') : '';
    $gmt_recs = ((string) $DBSERVER_GMT !== '') ? 1 : 0;
    if ($gmt_recs > 0) {
        if ((string) $DBSERVER_GMT !== '')
            {$SERVER_GMT = $DBSERVER_GMT;}
        if ($isdst)
            {$SERVER_GMT++;}
    } else {
        $SERVER_GMT = date("O");
        $SERVER_GMT = preg_replace("/\+/i", "", $SERVER_GMT);
        $SERVER_GMT += 0;
        $SERVER_GMT /= 100;
    }
    $LOCAL_GMT_OFF_STD = $SERVER_GMT;

	$duplicates = 0;
	$getHeder = "";
	$goCountTheHeader = "";
	$goGetLastHeader = '';
	$goGetLastCustomFiledsName = '';
	$goGetLastHeader2 = [];
	$goGetLastCustomFiledsName2 = [];
	$col = [];
	$standard_array = [];
	$custom_array = [];
	$Shour = date('H');
	$Smin = date('i');
	$Ssec = date('s');
	$Smon = date('m');
	$Smday = date('d');
	$Syear = date('Y');
	$postalgmt = '';
	$goDUPLists = [];
	$hasMappedCustomFields = false;
	$autoLeadMapping = false;
	$autoLeadMappingIndexes = [];

	if (!empty($lead_mapping)) {
		$leadMappingData = explode(',', ($_REQUEST['lead_mapping_data'] ?? ''));
		$leadMappingFields = explode(',', ($_REQUEST['lead_mapping_fields'] ?? ''));
		$standardMappingFields = ["Phone","VendorLeadCode","PhoneCode","Title","FirstName","MiddleInitial","LastName","Address1","Address2","Address3","City","State","Province","PostalCode","CountryCode","Gender","DateOfBirth","AltPhone","Email","SecurityPhrase","Comments"];
		$mappedCustomFields = [];

		foreach ($leadMappingFields as $index => $fieldName) {
			$mappedColumn = $leadMappingData[$index] ?? '';
			if (!in_array($fieldName, $standardMappingFields, true) && $mappedColumn !== '' && $mappedColumn !== '.') {
				$mappedCustomFields[] = $fieldName;
			}
		}

		if (!empty($mappedCustomFields) && goCheckCustomFieldsName($astDB, $theList, 'lead_id,' . implode(',', $mappedCustomFields)) !== 'success') {
			$apiresults = [
				'result' => 'error',
				'message' => 'The selected list is not configured for the mapped custom fields.',
				'duplicates' => []
			];
			return;
		}
	}

	//die($theList."<br>".$thefile."<br>".$csv_file);
	if (($handle = fopen($csv_file, "r")) !== FALSE) {
		$getHeder = fgetcsv($handle, escape: '\\');
		//$goInsertSuccess = 0;
		//$array 21 last column

		// Recognize files exported by this application and map their standard
		// fields by header name, rather than treating their system columns as
		// custom upload fields.
		$headerIndexes = [];
		foreach ((is_array($getHeder) ? $getHeder : []) as $headerIndex => $headerName) {
			$headerIndexes[trim((string) $headerName)] = $headerIndex;
		}
		$exportSignature = ['lead_id', 'entry_date', 'list_id', 'phone_number'];
		$isSystemExport = empty($lead_mapping);
		foreach ($exportSignature as $headerName) {
			if (!array_key_exists($headerName, $headerIndexes)) {
				$isSystemExport = false;
				break;
			}
		}
		if ($isSystemExport) {
			$autoLeadMapping = true;
			$lead_mapping = 'auto';
			$autoLeadMappingIndexes = $headerIndexes;
		}

		//for custom fields start GLOBAL varaibles
		$goCountTheHeader = (is_countable($getHeder) ? count($getHeder) : 0);

		if($goCountTheHeader > 21 && !empty($lead_mapping)) {
			$counter = (is_countable($getHeder) ? count($getHeder) : 0);
            for($x=21; $x < $counter; $x++) {
				$goGetLastHeader .= $x.","; #get digits for specific data
				$goGetLastCustomFiledsName .= $getHeder[$x].","; #get the digits for specific custom field
			}

			$goGetLastHeader = preg_replace("/,$/",'',(string) $goGetLastHeader);
			$goGetLastHeader2 = explode(",",$goGetLastHeader);
			$goGetLastCustomFiledsName = preg_replace("/,$/",'',(string) $goGetLastCustomFiledsName);
			$goGetLastCustomFiledsName2 = explode(",",$goGetLastCustomFiledsName);

		} elseif($goCountTheHeader > 21) {
			$counter = (is_countable($getHeder) ? count($getHeder) : 0);
            for($x=21; $x < $counter; $x++) {
				$goGetLastHeader .= $x.","; #get digits for specific data
				$goGetLastCustomFiledsName .= $getHeder[$x].","; #get the digits for specific custom field
			}

			$goGetLastHeader = preg_replace("/,$/",'',(string) $goGetLastHeader);
			$goGetLastHeader2 = explode(",",$goGetLastHeader);

			$goGetLastCustomFiledsName = preg_replace("/,$/",'',(string) $goGetLastCustomFiledsName);
			$goGetLastCustomFiledsName2 = explode(",",$goGetLastCustomFiledsName);

			# check custom field names are correct
			$goGetLastCustomFiledsNameWithLeadID = "lead_id,".$goGetLastCustomFiledsName;
			$goGetCheckcustomFieldNamesCorrect = goCheckCustomFieldsName($astDB, $theList, $goGetLastCustomFiledsNameWithLeadID);
			if($goGetCheckcustomFieldNamesCorrect != "success") {
				fclose($handle);
				$apiresults = [
					'result' => 'error',
					'message' => 'This file cannot be imported as-is. Use Lead Mapping or upload an import-ready CSV with phone_number as the first column.',
					'duplicates' => []
				];
				return;
			}
		}
		//end for custom fields start GLOBAL varaibles


		while (($data = fgetcsv($handle, 1000, $default_delimiter, escape: '\\')) !== FALSE) {
			$num = (is_countable($data) ? count($data) : 0);
			$col = array_fill(0, max(22, $num), '');

			for ($c=0; $c < $num; $c++) {
				$col[$c] = $data[$c] ?? '';
			}
			# REGEX to prevent weird characters from ending up in the fields
			$field_regx = "/['|\"`\\\\;]/";

			# SQL Query to insert data into DataBase
			$entry_date = date("Y-m-d H:i:s");
			$status = "NEW";
			$vendor_lead_code = preg_replace($field_regx, "", $col[1]);
			$list_id = $theList;
			$gmt_offset = "0";
			// PHONE CODE OVERRIDE
			if(!empty($phone_code_override)) {
				$phone_code = preg_replace($field_regx, "", (string) $phone_code_override);
			}
			else {
				$phone_code = preg_replace($field_regx, "", $col[2]);
			}
			$phone_number = preg_replace($field_regx, "", $col[0]);
			$title = preg_replace($field_regx, "", $col[3]);
			$first_name = preg_replace($field_regx, "", $col[4]);
			$middle_initial = preg_replace($field_regx, "", $col[5]);
			$last_name = preg_replace($field_regx, "", $col[6]);
			$address1 = preg_replace($field_regx, "", $col[7]);
			$address2 = preg_replace($field_regx, "", $col[8]);
			$address3 = preg_replace($field_regx, "", $col[9]);
			$city = preg_replace($field_regx, "", $col[10]);
			$state = preg_replace($field_regx, "", $col[11]);
			$province = preg_replace($field_regx, "", $col[12]);
			$postal_code = preg_replace($field_regx, "", $col[13]);
			$country_code = preg_replace($field_regx, "", $col[14]);
			$gender = preg_replace($field_regx, "", $col[15]);
			$date_of_birth = preg_replace($field_regx, "", $col[16]);
			$date_of_birth = date("Y-m-d", strtotime($date_of_birth));
			$alt_phone = preg_replace($field_regx, "", $col[17]);
			$email = preg_replace($field_regx, "", $col[18]);
			$security_phrase = preg_replace($field_regx, "", $col[19]);
			$comments = preg_replace($field_regx, "", $col[20]);
			$entry_list_id = 0;
			$called_since_last_reset = "N";

			// LEAD MAPPING -- CUSTOMIZATION!!!!!
			if(!empty($lead_mapping)){
				$standard_fields = ["Phone","VendorLeadCode","PhoneCode","Title","FirstName","MiddleInitial","LastName","Address1","Address2","Address3","City","State","Province","PostalCode","CountryCode","Gender","DateOfBirth","AltPhone","Email","SecurityPhrase","Comments"];
				if ($autoLeadMapping) {
					$exportFieldMapping = [
						'Phone' => 'phone_number',
						'VendorLeadCode' => 'vendor_lead_code',
						'PhoneCode' => 'phone_code',
						'Title' => 'title',
						'FirstName' => 'first_name',
						'MiddleInitial' => 'middle_initial',
						'LastName' => 'last_name',
						'Address1' => 'address1',
						'Address2' => 'address2',
						'Address3' => 'address3',
						'City' => 'city',
						'State' => 'state',
						'Province' => 'province',
						'PostalCode' => 'postal_code',
						'CountryCode' => 'country_code',
						'Gender' => 'gender',
						'DateOfBirth' => 'date_of_birth',
						'AltPhone' => 'alt_phone',
						'Email' => 'email',
						'SecurityPhrase' => 'security_phrase',
						'Comments' => 'comments'
					];
					$lead_mapping_fields = [];
					$lead_mapping_data = [];
					foreach ($exportFieldMapping as $mappingField => $exportField) {
						if (array_key_exists($exportField, $autoLeadMappingIndexes)) {
							$lead_mapping_fields[] = $mappingField;
							$lead_mapping_data[] = $autoLeadMappingIndexes[$exportField];
						}
					}
				} else {
					$lead_mapping_data = explode(",",($_REQUEST["lead_mapping_data"] ?? ''));
					$lead_mapping_fields = explode(",", ($_REQUEST["lead_mapping_fields"] ?? ''));
				}
                $counter = (is_countable($lead_mapping_fields) ? count($lead_mapping_fields) : 0);
				// MAKE MAP FIELDS AN INDEX OF MAP DATA & SEPARATE STANDARD FROM CUSTOM ARRAYS

				for($l=0; $l < $counter;$l++){
					if(in_array($lead_mapping_fields[$l], (is_array($standard_fields) ? $standard_fields : [])))
						$standard_array[$lead_mapping_fields[$l]] = $lead_mapping_data[$l];
					else {
						$custom_array[$lead_mapping_fields[$l]] = $lead_mapping_data[$l];
						if(($lead_mapping_data[$l] ?? '') !== '' && ($lead_mapping_data[$l] ?? '') !== '.')
							$hasMappedCustomFields = true;
					}
				}
				//set default values to none
				$phone_number = "";
                $vendor_lead_code = "";
				if(!empty($phone_code_override))
					$phone_code = $phone_code_override;
				else
                    $phone_code = 1;
				$log = $phone_code_override;
				$title = "";
				$first_name = "";
				$middle_initial = "";
				$last_name = "";
				$address1 = "";
				$address2 = "";
				$address3 = "";
				$city = "";
				$state = "";
				$province = "";
				$postal_code = "";
				$country_code = "";
				$gender = "";
				$date_of_birth = "";
				$alt_phone = "";
				$email = "";
				$security_phrase = "";
				$comments = "";

				//get arrayed lead mapping requests
				foreach($standard_array as $l => $map_data){
					//$logthis[] = $map_data;
					if($map_data !== "" && $map_data !== "."){
						$mappedValue = $col[$map_data] ?? '';
						// one by one sort through columns to overwrite lead mapping data
						if($l == "Phone")
							$phone_number = $mappedValue;
						if($l == "VendorLeadCode")
							$vendor_lead_code = $mappedValue;
						if($l == "PhoneCode"){
							if(!empty($phone_code_override))
								$phone_code = $phone_code_override;
							else
								$phone_code = $mappedValue;
						}if($l == "Title")
							$title = $mappedValue;
						if($l == "FirstName")
							$first_name = $mappedValue;
						if($l == "MiddleInitial")
							$middle_initial = $mappedValue;
						if($l == "LastName")
							$last_name = $mappedValue;
						if($l == "Address1")
							$address1 = $mappedValue;
						if($l == "Address2")
							$address2 = $mappedValue;
						if($l == "Address3")
							$address3 = $mappedValue;
						if($l == "City")
							$city = $mappedValue;
						if($l == "State")
							$state = $mappedValue;
						if($l == "Province")
							$province = $mappedValue;
						if($l == "PostalCode")
							$postal_code = $mappedValue;
						if($l == "CountryCode")
							$country_code = $mappedValue;
						if($l == "Gender")
							$gender = $mappedValue;
						if($l == "DateOfBirth")
							$date_of_birth = $mappedValue;
						if($l == "AltPhone")
							$alt_phone = $mappedValue;
						if($l == "Email")
							$email = $mappedValue;
						if($l == "SecurityPhrase")
							$security_phrase = $mappedValue;
						if($l == "Comments")
							$comments = $mappedValue;
					}// end if
				}// end loop
			} // END OF LEAD MAPPING


			if($goDupcheck === "DUPSYS"){ // Duplicate check all phone numbers in entire system
				if($goGetCheckcustomFieldNamesCorrect == "error" && empty($lead_mapping)) {
					fclose($handle);
				} else {
					//check in vicidial_list
					$astDB->where('phone_number', $phone_number);
					$resultCheckPhone = $astDB->getOne('vicidial_list', 'phone_number');
					$countCheck1 = $astDB->getRowCount();

					//check in vicidial_dnc
					$astDB->where('phone_number', $phone_number);
					$resultCheckPhone = $astDB->getOne('vicidial_dnc', 'phone_number');
					$countCheck2 = $astDB->getRowCount();

					if($countCheck1 < 1 && $countCheck2 < 1){
						$USarea = substr((string) $phone_number, 0, 3);
						if (empty($phone_code)) {
							$gmt_offset = $LOCAL_GMT_OFF_STD;
						} else {
							$gmt_offset = lookup_gmt($astDB, $phone_code,$USarea,$state,$LOCAL_GMT_OFF_STD,$Shour,$Smin,$Ssec,$Smon,$Smday,$Syear,$postalgmt,$postal_code);
						}
						$insertData = [
							'lead_id' => '',
							'entry_date' => $entry_date,
							'status' => $status,
							'vendor_lead_code' => $vendor_lead_code,
							'list_id' => $list_id,
							'gmt_offset_now' => $gmt_offset,
							'phone_code' => $phone_code,
							'phone_number' => $phone_number,
							'title' => $title,
							'first_name' => mb_convert_encoding((string) $first_name, 'UTF-8', 'ISO-8859-1'),
							'middle_initial' => mb_convert_encoding((string) $middle_initial, 'UTF-8', 'ISO-8859-1'),
							'last_name' => mb_convert_encoding((string) $last_name, 'UTF-8', 'ISO-8859-1'),
							'address1' => $address1,
							'address2' => $address2,
							'address3' => $address3,
							'city' => $city,
							'state' => $state,
							'province' => $province,
							'postal_code' => $postal_code,
							'country_code' => $country_code,
							'gender' => $gender,
							'date_of_birth' => $date_of_birth,
							'alt_phone' => $alt_phone,
							'email' => $email,
							'security_phrase' => $security_phrase,
							'comments' => $comments,
							'entry_list_id' => $entry_list_id,
							'last_local_call_time' => '0000-00-00 00:00:00'
						];
						$insertQuery = $astDB->insert('vicidial_list', $insertData);
						$goLastInsertedLeadIDDUPSYS = $astDB->getInsertId();

						# start set query for custom fields
						if(!empty($lead_mapping) && $hasMappedCustomFields){ // LEAD MAPPING CUSTOMIZATION
							$goCustomKeyData = [];
							$goCustomValuesData = [];
							$goCustomUpdateData = [];

							foreach($custom_array as $custom_key => $map_data){
								$custom_key = (string) $custom_key;
								if (!preg_match('/^[A-Za-z0-9_]+$/', $custom_key) || !is_numeric($map_data)) {
									continue;
								}
								$map_index = (int) $map_data;
								$goCustomValues = preg_replace($field_regx, "", (string) ($col[$map_index] ?? ''));
								//8626
								if(is_null($goCustomValues)  || $goCustomValues === "")
									$goCustomValues = "";
								else
									$goCustomValues = str_replace($default_delimiter, "", $goCustomValues);
								$goCustomValues = $astDB->escape((string) $goCustomValues);
								$goCustomKeyData[] = "`$custom_key`";
								$goCustomValuesData[] = "'$goCustomValues'";
								$goCustomUpdateData[] = "`$custom_key`='$goCustomValues'";
							}

							$custom_keyValues = implode(",", $goCustomKeyData);
							$goCustomValues = implode(",", $goCustomValuesData);
							$goCustomUpdate = implode(", ",  $goCustomUpdateData);

							$goQueryCustomFields = "INSERT INTO `custom_$theList`(lead_id, $custom_keyValues)
								VALUES('$goLastInsertedLeadIDDUPSYS', $goCustomValues)
								ON DUPLICATE KEY UPDATE $goCustomUpdate";
							$rsltGoQueryCustomFields = $astDB->rawQuery($goQueryCustomFields);

						}elseif($goCountTheHeader > 21 && empty($lead_mapping)) {
							$goShowCustomFields = "DESC custom_$list_id;";
							$rsltgoShowCustomFields = $astDB->rawQuery($goShowCustomFields);
							$countResultrsltgoShowCustomFields = $astDB->getRowCount();

							if($countResultrsltgoShowCustomFields > 1) {
								$totalExplode = (is_countable($goGetLastHeader2) ? count($goGetLastHeader2) : 0);

								$goCustomValuesData = [];
								$goCustomUpdateData = [];

								for($ax=0; $ax < $totalExplode; $ax++) {
									$goHeaderOfCustomFields = (string) ($goGetLastCustomFiledsName2[$ax] ?? ''); #get the header name of the custom fields
									$header_index = $goGetLastHeader2[$ax] ?? null;
									if (!preg_match('/^[A-Za-z0-9_]+$/', $goHeaderOfCustomFields) || !is_numeric($header_index)) {
										continue;
									}
									$goCustomValues = preg_replace($field_regx, "", (string) ($col[(int) $header_index] ?? '')); #get the values of the custom fields
									//8626
									if(is_null($goCustomValues)  || $goCustomValues === "")
										$goCustomValues = "";
									else
										$goCustomValues = str_replace($default_delimiter, "", $goCustomValues);
									$goCustomValues = $astDB->escape((string) $goCustomValues);
									$goCustomValuesData[] = "'$goCustomValues'";
									$goCustomUpdateData[] = "`$goHeaderOfCustomFields`='$goCustomValues'";
								}
								$goHeaderOfCustomFields = implode(",", array_map(static function ($fieldName) { return "`" . str_replace("`", "``", (string) $fieldName) . "`"; }, array_filter($goGetLastCustomFiledsName2, static function ($fieldName) { return preg_match('/^[A-Za-z0-9_]+$/', (string) $fieldName); })));
								$goCustomValues = implode(",", $goCustomValuesData);
								$goCustomUpdate = implode(", ",  $goCustomUpdateData);
								$goQueryCustomFields = "INSERT INTO `custom_$theList`(lead_id, $goHeaderOfCustomFields)
									VALUES('$goLastInsertedLeadIDDUPSYS', $goCustomValues)
									ON DUPLICATE KEY UPDATE $goCustomUpdate";
								$rsltGoQueryCustomFields = $astDB->rawQuery($goQueryCustomFields);
							}
							}// end set query for custom fields
						$goCountInsertedLeads++;
					}else{
						$duplicates++;
					}
				}// end else dupsys
			}elseif($goDupcheck == "DUPCAMP") {
				#Duplicate check all LIST in CAMPAIGN
				if($goGetCheckcustomFieldNamesCorrect == "error" && empty($lead_mapping)) {
					fclose($handle);
				} else {
					//$goQueryCheckDupPhone = "SELECT campaign_id, list_id FROM vicidial_lists WHERE list_id='$list_id';";
					$astDB->where('list_id', $list_id);
					$rsltCheckDupPhone = $astDB->get('vicidial_lists', null, 'campaign_id');
					$countResult = $astDB->getRowCount();

					if($countResult > 0) {
						foreach ($rsltCheckDupPhone as $fresults){
							$goCampaignID = $fresults['campaign_id'];
							$goReturnCampList = goGetCampaignList($astDB, $goCampaignID);
						}
						$CampLists = $goReturnCampList;

						$goDUPLists = preg_replace("/,$/",'',$CampLists);

						//$goCheckCampPhoneList = "SELECT phone_number FROM vicidial_list WHERE phone_number='$phone_number' AND list_id IN($goDUPLists) LIMIT 1;";
						$astDB->where('phone_number', $phone_number);
						$astDB->where('list_id', explode(',', $goDUPLists), 'in');
						$rsltgoCheckCampPhoneList = $astDB->getOne('vicidial_list', 'phone_number');
						$countCheckCampPhoneList = $astDB->getRowCount();

						if($countCheckCampPhoneList < 1) {
							$USarea = substr((string) $phone_number, 0, 3);
							if (empty($phone_code)) {
								$gmt_offset = $LOCAL_GMT_OFF_STD;
							} else {
								$gmt_offset = lookup_gmt($astDB, $phone_code,$USarea,$state,$LOCAL_GMT_OFF_STD,$Shour,$Smin,$Ssec,$Smon,$Smday,$Syear,$postalgmt,$postal_code);
							}

							//$goQueryInsNotDUP = "INSERT INTO vicidial_list (lead_id, entry_date, status, vendor_lead_code, list_id, gmt_offset_now, phone_code, phone_number, title, first_name, middle_initial, last_name, address1, address2, address3, city, state, province, postal_code, country_code, gender, date_of_birth, alt_phone, email, security_phrase, comments, entry_list_id) VALUES ('', '$entry_date', '$status', '$vendor_lead_code', '$list_id', '$gmt_offset', '$phone_code', '$phone_number', '$title',	'$first_name', '$middle_initial', '$last_name',	'$address1', '$address2', '$address3', '$city',	'$state', '$province', '$postal_code', '$country_code',	'$gender', '$date_of_birth', '$alt_phone', '$email', '$security_phrase', '$comments', '$entry_list_id');";
							$insertData = [
								'lead_id' => '',
								'entry_date' => $entry_date,
								'status' => $status,
								'vendor_lead_code' => $vendor_lead_code,
								'list_id' => $list_id,
								'gmt_offset_now' => $gmt_offset,
								'phone_code' => $phone_code,
								'phone_number' => $phone_number,
								'title' => $title,
								'first_name' => mb_convert_encoding((string) $first_name, 'UTF-8', 'ISO-8859-1'),
								'middle_initial' => mb_convert_encoding((string) $middle_initial, 'UTF-8', 'ISO-8859-1'),
								'last_name' => mb_convert_encoding((string) $last_name, 'UTF-8', 'ISO-8859-1'),
								'address1' => $address1,
								'address2' => $address2,
								'address3' => $address3,
								'city' => $city,
								'state' => $state,
								'province' => $province,
								'postal_code' => $postal_code,
								'country_code' => $country_code,
								'gender' => $gender,
								'date_of_birth' => $date_of_birth,
								'alt_phone' => $alt_phone,
								'email' => $email,
								'security_phrase' => $security_phrase,
								'comments' => $comments,
								'entry_list_id' => $entry_list_id,
								'last_local_call_time' => '0000-00-00 00:00:00'
							];
							$rsltGoQueryInsNotDUP = $astDB->insert('vicidial_list', $insertData);
							$goLastInsertedLeadIDDUPCAMP = $astDB->getInsertId();

							# start set query for custom fields
							if(!empty($lead_mapping) && $hasMappedCustomFields){ // LEAD MAPPING CUSTOMIZATION
								$goCustomKeyData = [];
								$goCustomValuesData = [];
								$goCustomUpdateData = [];

								foreach($custom_array as $custom_key => $map_data){
									$custom_key = (string) $custom_key;
									if (!preg_match('/^[A-Za-z0-9_]+$/', $custom_key) || !is_numeric($map_data)) {
										continue;
									}
									$map_index = (int) $map_data;
									$goCustomValues = preg_replace($field_regx, "", (string) ($col[$map_index] ?? ''));
									//8626
                                                                        if(is_null($goCustomValues) || $goCustomValues === "")
                                                                                $goCustomValues = "";
									else
                                                                                $goCustomValues = str_replace($default_delimiter, "", $goCustomValues);
									$goCustomValues = $astDB->escape((string) $goCustomValues);
									$goCustomKeyData[] = "`$custom_key`";
									$goCustomValuesData[] = "'$goCustomValues'";
									$goCustomUpdateData[] = "`$custom_key`='$goCustomValues'";

									//$goQueryCustomFields = "INSERT INTO `custom_$theList`(lead_id, $custom_key) VALUES('$goLastInsertedLeadIDNODUP', '$goCustomValues') ON DUPLICATE KEY UPDATE $custom_key='$goCustomValues'";
									//$rsltGoQueryCustomFields = $astDB->rawQuery($goQueryCustomFields);
								}

								$custom_keyValues = implode(",", $goCustomKeyData);
								$goCustomValues = implode(",", $goCustomValuesData);
								$goCustomUpdate = implode(", ",  $goCustomUpdateData);

								$goQueryCustomFields = "INSERT INTO `custom_$theList`(lead_id, $custom_keyValues) VALUES('$goLastInsertedLeadIDDUPCAMP', $goCustomValues) ON DUPLICATE KEY UPDATE $goCustomUpdate";
								$rsltGoQueryCustomFields = $astDB->rawQuery($goQueryCustomFields);

							}elseif($goCountTheHeader > 21 && empty($lead_mapping)) {
								$goShowCustomFields = "DESC custom_$list_id;";
								$rsltgoShowCustomFields = $astDB->rawQuery($goShowCustomFields);
								$countResultrsltgoShowCustomFields = $astDB->getRowCount();

								if($countResultrsltgoShowCustomFields > 1) {
									$totalExplode = (is_countable($goGetLastHeader2) ? count($goGetLastHeader2) : 0);
									$goCustomValuesData = [];
																		$goCustomUpdateData = [];

									for($ax=0; $ax < $totalExplode; $ax++) {
										$goHeaderOfCustomFields = (string) ($goGetLastCustomFiledsName2[$ax] ?? ''); #get the header name of the custom fields
										$header_index = $goGetLastHeader2[$ax] ?? null;
										if (!preg_match('/^[A-Za-z0-9_]+$/', $goHeaderOfCustomFields) || !is_numeric($header_index)) {
											continue;
										}
										$goCustomValues = preg_replace($field_regx, "", (string) ($col[(int) $header_index] ?? '')); #get the values of the custom fields
										//8626
	                                                                        	if(is_null($goCustomValues) || $goCustomValues === "")
	                                                                        	        $goCustomValues = "";
										else
		                                                                                $goCustomValues = str_replace($default_delimiter, "", $goCustomValues);
										$goCustomValues = $astDB->escape((string) $goCustomValues);
										#$goQueryCustomFields .= "INSERT INTO `custom_$theList` (lead_id,".$goHeaderOfCustomFields.") VALUES ('$goLastInsertedLeadIDDUPCAMP','".$goCustomValues."');";
										#$rsltGoQueryCustomFields = mysqli_query($link, $goQueryCustomFields);

										#$goQueryCustomFields = "INSERT INTO `custom_$theList`(lead_id, $goHeaderOfCustomFields) VALUES('$goLastInsertedLeadIDDUPCAMP', '$goCustomValues') ON DUPLICATE KEY UPDATE $goHeaderOfCustomFields='$goCustomValues'";
										#$rsltGoQueryCustomFields = $astDB->rawQuery($goQueryCustomFields);

										#$apiresults = array("result" => "success", "message" => "$goCountInsertedLeads");
										$goCustomValuesData[] = "'$goCustomValues'";
										$goCustomUpdateData[] = "`$goHeaderOfCustomFields`='$goCustomValues'";

									}

									$goHeaderOfCustomFields = implode(",", array_map(static function ($fieldName) { return "`" . str_replace("`", "``", (string) $fieldName) . "`"; }, array_filter($goGetLastCustomFiledsName2, static function ($fieldName) { return preg_match('/^[A-Za-z0-9_]+$/', (string) $fieldName); })));
									$goCustomValues = implode(",", $goCustomValuesData);
									$goCustomUpdate = implode(", ",  $goCustomUpdateData);
									$goQueryCustomFields = "INSERT INTO `custom_$theList`(lead_id, $goHeaderOfCustomFields) VALUES('$goLastInsertedLeadIDDUPCAMP', $goCustomValues) ON DUPLICATE KEY UPDATE $goCustomUpdate";
									$rsltGoQueryCustomFields = $astDB->rawQuery($goQueryCustomFields);

								}
							}
							# end set query for custom fields
							$goCountInsertedLeads++;
															$apiresults = ["result" => "success", "message" => "$goCountInsertedLeads"];
						}// end of IF
						else{
							$duplicates++;
						}
					}
				}

			}elseif($goDupcheck == "DUPLIST") {
				#Duplicate check within the LIST
				if($goGetCheckcustomFieldNamesCorrect === "error" && empty($lead_mapping)) {
					fclose($handle);
				} else {
					//$goQueryCheckDupPhone = "SELECT phone_number FROM vicidial_list WHERE phone_number='$phone_number' AND list_id='$list_id';";
					$astDB->where('phone_number', $phone_number);
					$astDB->where('list_id', $list_id);
					$rsltCheckDupPhone = $astDB->get('vicidial_list', null, 'phone_number');
					$countResult = $astDB->getRowCount();

					////check in vicidial_dnc
					//$astDB->where('phone_number', $phone_number);
					//$resultCheckPhone = $astDB->getOne('vicidial_dnc', 'phone_number');
					//$countResult2 = $astDB->getRowCount();

					if($countResult < 1) {
						$USarea = substr((string) $phone_number, 0, 3);
						if (empty($phone_code)) {
							$gmt_offset = $LOCAL_GMT_OFF_STD;
						} else {
							$gmt_offset = lookup_gmt($astDB, $phone_code,$USarea,$state,$LOCAL_GMT_OFF_STD,$Shour,$Smin,$Ssec,$Smon,$Smday,$Syear,$postalgmt,$postal_code);
						}

						//$goQueryInsDupList = "INSERT INTO vicidial_list (lead_id, entry_date, status, vendor_lead_code, list_id, gmt_offset_now, phone_code, phone_number, title, first_name, middle_initial, last_name, address1, address2, address3, city, state, province, postal_code, country_code, gender, date_of_birth, alt_phone, email, security_phrase, comments, entry_list_id) VALUES ('', '$entry_date', '$status', '$vendor_lead_code', '$list_id', '$gmt_offset', '$phone_code', '$phone_number', '$title',	'$first_name', '$middle_initial', '$last_name',	'$address1', '$address2', '$address3', '$city',	'$state', '$province', '$postal_code', '$country_code',	'$gender', '$date_of_birth', '$alt_phone', '$email', '$security_phrase', '$comments', '$entry_list_id');";
						$insertData = [
							'lead_id' => '',
							'entry_date' => $entry_date,
							'status' => $status,
							'vendor_lead_code' => $vendor_lead_code,
							'list_id' => $list_id,
							'gmt_offset_now' => $gmt_offset,
							'phone_code' => $phone_code,
							'phone_number' => $phone_number,
							'title' => $title,
							'first_name' => mb_convert_encoding((string) $first_name, 'UTF-8', 'ISO-8859-1'),
							'middle_initial' => mb_convert_encoding((string) $middle_initial, 'UTF-8', 'ISO-8859-1'),
							'last_name' => mb_convert_encoding((string) $last_name, 'UTF-8', 'ISO-8859-1'),
							'address1' => $address1,
							'address2' => $address2,
							'address3' => $address3,
							'city' => $city,
							'state' => $state,
							'province' => $province,
							'postal_code' => $postal_code,
							'country_code' => $country_code,
							'gender' => $gender,
							'date_of_birth' => $date_of_birth,
							'alt_phone' => $alt_phone,
							'email' => $email,
							'security_phrase' => $security_phrase,
							'comments' => $comments,
							'entry_list_id' => $entry_list_id,
							'last_local_call_time' => '0000-00-00 00:00:00'
						];
						$rsltGoQueryInsDupList = $astDB->insert('vicidial_list', $insertData);
						$goLastInsertedLeadIDDUPLIST = $astDB->getInsertId();
						$alex["insertquery"] = $astDB->getLastQuery();
						# start set query for custom fields
						if(!empty($lead_mapping) && $hasMappedCustomFields){ // LEAD MAPPING CUSTOMIZATION
							$goCustomKeyData = [];
							$goCustomValuesData = [];
							$goCustomUpdateData = [];

							foreach($custom_array as $custom_key => $map_data){
								$custom_key = (string) $custom_key;
								if (!preg_match('/^[A-Za-z0-9_]+$/', $custom_key) || !is_numeric($map_data)) {
									continue;
								}
								$map_index = (int) $map_data;
								$goCustomValues = preg_replace($field_regx, "", (string) ($col[$map_index] ?? ''));
								//8626
                                                                if(is_null($goCustomValues) || $goCustomValues === "")
                                                                     $goCustomValues = "";
								else
                                                                     $goCustomValues = str_replace($default_delimiter, "", $goCustomValues);
								$goCustomValues = $astDB->escape((string) $goCustomValues);
								$goCustomKeyData[] = "`$custom_key`";
								$goCustomValuesData[] = "'$goCustomValues'";
								$goCustomUpdateData[] = "`$custom_key`='$goCustomValues'";

								//$goQueryCustomFields = "INSERT INTO `custom_$theList`(lead_id, $custom_key) VALUES('$goLastInsertedLeadIDNODUP', '$goCustomValues') ON DUPLICATE KEY UPDATE $custom_key='$goCustomValues'";
								//$rsltGoQueryCustomFields = $astDB->rawQuery($goQueryCustomFields);
							}

							$custom_keyValues = implode(",", $goCustomKeyData);
							$goCustomValues = implode(",", $goCustomValuesData);
							$goCustomUpdate = implode(", ",  $goCustomUpdateData);

							$goQueryCustomFields = "INSERT INTO `custom_$theList`(lead_id, $custom_keyValues) VALUES('$goLastInsertedLeadIDDUPLIST', $goCustomValues) ON DUPLICATE KEY UPDATE $goCustomUpdate";
							$rsltGoQueryCustomFields = $astDB->rawQuery($goQueryCustomFields);
						}elseif($goCountTheHeader > 21 && empty($lead_mapping)) {
							$goShowCustomFields = "DESC custom_$list_id;";
							$rsltgoShowCustomFields = $astDB->rawQuery($goShowCustomFields);
							$countResultrsltgoShowCustomFields = $astDB->getRowCount();

							if($countResultrsltgoShowCustomFields > 1) {
								$totalExplode = (is_countable($goGetLastHeader2) ? count($goGetLastHeader2) : 0);

								$goCustomValuesData = [];
	                                                        $goCustomUpdateData = [];

								for($ax=0; $ax < $totalExplode; $ax++) {
									$goHeaderOfCustomFields = (string) ($goGetLastCustomFiledsName2[$ax] ?? ''); #get the header name of the custom fields
									$header_index = $goGetLastHeader2[$ax] ?? null;
									if (!preg_match('/^[A-Za-z0-9_]+$/', $goHeaderOfCustomFields) || !is_numeric($header_index)) {
										continue;
									}
									$goCustomValues = preg_replace($field_regx, "", (string) ($col[(int) $header_index] ?? '')); #get the values of the custom fields
									//8626
                                                                        if(is_null($goCustomValues) || $goCustomValues === "")
                                                                             $goCustomValues = "";
									else
                                                                                $goCustomValues = str_replace($default_delimiter, "", $goCustomValues);
									$goCustomValues = $astDB->escape((string) $goCustomValues);
									#$goQueryCustomFields = "INSERT INTO `custom_$theList` (lead_id,".$goHeaderOfCustomFields.") VALUES ('$goLastInsertedLeadIDDUPLIST','".$goCustomValues."');";
									#$goQueryCustomFields = "INSERT INTO `custom_$theList`(lead_id, $goHeaderOfCustomFields) VALUES('$goLastInsertedLeadIDDUPLIST', '$goCustomValues') ON DUPLICATE KEY UPDATE $goHeaderOfCustomFields='$goCustomValues'";
									#$rsltGoQueryCustomFields = $astDB->rawQuery($goQueryCustomFields);

									#$apiresults = array("result" => "success", "message" => "$goCountInsertedLeads");
									$goCustomValuesData[] = "'$goCustomValues'";
                                                                        $goCustomUpdateData[] = "`$goHeaderOfCustomFields`='$goCustomValues'";

								}
								$goHeaderOfCustomFields = implode(",", array_map(static function ($fieldName) { return "`" . str_replace("`", "``", (string) $fieldName) . "`"; }, array_filter($goGetLastCustomFiledsName2, static function ($fieldName) { return preg_match('/^[A-Za-z0-9_]+$/', (string) $fieldName); })));
								$goCustomValues = implode(",", $goCustomValuesData);
								$goCustomUpdate = implode(", ",  $goCustomUpdateData);
								$goQueryCustomFields = "INSERT INTO `custom_$theList`(lead_id, $goHeaderOfCustomFields) VALUES('$goLastInsertedLeadIDDUPLIST', $goCustomValues) ON DUPLICATE KEY UPDATE $goCustomUpdate";

								$rsltGoQueryCustomFields = $astDB->rawQuery($goQueryCustomFields);
							}
						}
						$goCountInsertedLeads++;
                        $apiresults = ["result" => "success", "message" => "$goCountInsertedLeads"];
						# end set query for custom fields
					}//end if
					else{
						//fclose($handle);
						$duplicates++;
						//$apiresults = array("result" => "error" , "message" => "Error: Lead File Contains Duplicates in List");
					}
				}
			} else {
				#NO DUPLICATE CHECK
				if($goGetCheckcustomFieldNamesCorrect === "error" && empty($lead_mapping)) {
					fclose($handle);
				} else {
					$USarea = substr((string) $phone_number, 0, 3);
					if (empty($phone_code)) {
						$gmt_offset = $LOCAL_GMT_OFF_STD;
					} else {
						$gmt_offset = lookup_gmt($astDB, $phone_code,$USarea,$state,$LOCAL_GMT_OFF_STD,$Shour,$Smin,$Ssec,$Smon,$Smday,$Syear,$postalgmt,$postal_code);
					}

					//$test_query = "INSERT INTO vicidial_list (lead_id, entry_date, status, vendor_lead_code, list_id, gmt_offset_now, phone_code, phone_number, title, first_name, middle_initial, last_name, address1, address2, address3, city, state, province, postal_code, country_code, gender, date_of_birth, alt_phone, email, security_phrase, comments, entry_list_id, last_local_call_time) VALUES ('', '$entry_date', '$status', '$vendor_lead_code', '$list_id', '$gmt_offset', '$phone_code', '$phone_number', '$title',	'$first_name', '$middle_initial', '$last_name',	'$address1', '$address2', '$address3', '$city',	'$state', '$province', '$postal_code', '$country_code',	'$gender', '$date_of_birth', '$alt_phone', '$email', '$security_phrase', '$comments', '$entry_list_id', '0000-00-00 00:00:00');";
					$insertData = [
						'lead_id' => '',
						'entry_date' => $entry_date,
						'status' => $status,
						'vendor_lead_code' => $vendor_lead_code,
						'list_id' => $list_id,
						'gmt_offset_now' => $gmt_offset,
						'phone_code' => $phone_code,
						'phone_number' => $phone_number,
						'title' => $title,
						'first_name' => mb_convert_encoding((string) $first_name, 'UTF-8', 'ISO-8859-1'),
						'middle_initial' => mb_convert_encoding((string) $middle_initial, 'UTF-8', 'ISO-8859-1'),
						'last_name' => mb_convert_encoding((string) $last_name, 'UTF-8', 'ISO-8859-1'),
						'address1' => $address1,
						'address2' => $address2,
						'address3' => $address3,
						'city' => $city,
						'state' => $state,
						'province' => $province,
						'postal_code' => $postal_code,
						'country_code' => $country_code,
						'gender' => $gender,
						'date_of_birth' => $date_of_birth,
						'alt_phone' => $alt_phone,
						'email' => $email,
						'security_phrase' => $security_phrase,
						'comments' => $comments,
						'entry_list_id' => $entry_list_id,
						'last_local_call_time' => '0000-00-00 00:00:00'
					];
					$rsltGoQueryIns = $astDB->insert('vicidial_list', $insertData);
					$goLastInsertedLeadIDNODUP = $astDB->getInsertId();

					$alex["query_insert"] = $astDB->getLastQuery();
					$alex["error_insert"] = $astDB->getLastError();

					# start set query for custom fields
					if(!empty($lead_mapping) && $hasMappedCustomFields){ //LEAD MAPPING CUSTOMIZATION
						$goCustomKeyData = [];
						$goCustomValuesData = [];
						$goCustomUpdateData = [];

						foreach($custom_array as $custom_key => $map_data){
							$custom_key = (string) $custom_key;
							if (!preg_match('/^[A-Za-z0-9_]+$/', $custom_key) || !is_numeric($map_data)) {
								continue;
							}
							$map_index = (int) $map_data;
							$goCustomValues = preg_replace($field_regx, "", (string) ($col[$map_index] ?? ''));
							//8626
							if(is_null($goCustomValues) || $goCustomValues === "")
								$goCustomValues = "";
							else
								$goCustomValues = str_replace($default_delimiter, "", $goCustomValues);
							$goCustomValues = $astDB->escape((string) $goCustomValues);
							$goCustomKeyData[] = "`$custom_key`";
							$goCustomValuesData[] = "'$goCustomValues'";
							$goCustomUpdateData[] = "`$custom_key`='$goCustomValues'";

							//$goQueryCustomFields = "INSERT INTO `custom_$theList`(lead_id, $custom_key) VALUES('$goLastInsertedLeadIDNODUP', '$goCustomValues') ON DUPLICATE KEY UPDATE $custom_key='$goCustomValues'";
                            //$rsltGoQueryCustomFields = $astDB->rawQuery($goQueryCustomFields);
						}

						$custom_keyValues = implode(",", $goCustomKeyData);
						$goCustomValues = implode(",", $goCustomValuesData);
						$goCustomUpdate = implode(", ",  $goCustomUpdateData);

						$goQueryCustomFields = "INSERT INTO `custom_$theList`(lead_id, $custom_keyValues) VALUES('$goLastInsertedLeadIDNODUP', $goCustomValues) ON DUPLICATE KEY UPDATE $goCustomUpdate";
                        $rsltGoQueryCustomFields = $astDB->rawQuery($goQueryCustomFields);

					}elseif($goCountTheHeader > 21 && empty($lead_mapping)) {
						$goShowCustomFields = "DESC custom_$list_id;";
						$rsltgoShowCustomFields = $astDB->rawQuery($goShowCustomFields);
						$countResultrsltgoShowCustomFields = $astDB->getRowCount();

						if($countResultrsltgoShowCustomFields > 1) {
							$totalExplode = (is_countable($goGetLastHeader2) ? count($goGetLastHeader2) : 0);

							$goCustomValuesData = [];
							$goCustomUpdateData = [];

							for($ax=0; $ax < $totalExplode; $ax++) {
								$goHeaderOfCustomFields = (string) ($goGetLastCustomFiledsName2[$ax] ?? ''); #get the header name of the custom fields
								$header_index = $goGetLastHeader2[$ax] ?? null;
								if (!preg_match('/^[A-Za-z0-9_]+$/', $goHeaderOfCustomFields) || !is_numeric($header_index)) {
									continue;
								}
								$goCustomValues = preg_replace($field_regx, "", (string) ($col[(int) $header_index] ?? '')); #get the values of the custom fields
								//8626
	                                                                if(is_null($goCustomValues) || $goCustomValues === "")
	                                                                     $goCustomValues = "";
								else
	                                                                     $goCustomValues = str_replace($default_delimiter, "", $goCustomValues);
								$goCustomValues = $astDB->escape((string) $goCustomValues);
								#$rsltGoQueryCustomFields = mysqli_query($link, $goQueryCustomFields);

//								$goQueryCustomFields .= "INSERT INTO `custom_$theList`(lead_id, $goHeaderOfCustomFields) VALUES('$goLastInsertedLeadIDNODUP', '$goCustomValues') ON DUPLICATE KEY UPDATE $goHeaderOfCustomFields='$goCustomValues';";
								//$rsltGoQueryCustomFields = $astDB->rawQuery($goQueryCustomFields);

								#$apiresults = array("result" => "success", "message" => "$goCountInsertedLeads");

								$goCustomValuesData[] = "'$goCustomValues'";
								$goCustomUpdateData[] = "`$goHeaderOfCustomFields`='$goCustomValues'";

							}

							$goHeaderOfCustomFields = implode(",", array_map(static function ($fieldName) { return "`" . str_replace("`", "``", (string) $fieldName) . "`"; }, array_filter($goGetLastCustomFiledsName2, static function ($fieldName) { return preg_match('/^[A-Za-z0-9_]+$/', (string) $fieldName); })));
							$goCustomValues = implode(",", $goCustomValuesData);
							$goCustomUpdate = implode(", ",  $goCustomUpdateData);
							$goQueryCustomFields = "INSERT INTO `custom_$theList`(lead_id, $goHeaderOfCustomFields) VALUES('$goLastInsertedLeadIDNODUP', $goCustomValues) ON DUPLICATE KEY UPDATE $goCustomUpdate";

							$rsltGoQueryCustomFields = $astDB->rawQuery($goQueryCustomFields);
						}
					}

					$goCountInsertedLeads++;
					$apiresults = ["result" => "success", "message" => "$goCountInsertedLeads", "alex_data" => $alex];

				# end set query for custom fields
				}
			} #end No Duplicate check
			//fclose($handle);
			$counter++;
		} #end while

		fclose($handle);

		if($goCountInsertedLeads > 0 && $duplicates < 1) {
			$apiresults = ["result" => "success", "message" => "Total Uploaded Leads: $goCountInsertedLeads" , "alex_data" => $alex];
		}elseif($goCountInsertedLeads > 0 && $duplicates > 0){
			$apiresults = ["result" => "success", "message" => "Uploaded:$goCountInsertedLeads    \nDuplicates:$duplicates"];
		} elseif($goGetCheckcustomFieldNamesCorrect == "error"){
			$apiresults = ["result" => "error" , "message" => "Error: Lead File Not Compatible with List. \nIncompatible File Headers \n\nPlease use \"Lead Mapping\" function instead"];
		}elseif($duplicates > 0){
			$apiresults = ["result" => "error" , "message" => "Duplicates Found : $duplicates"];
		}else {
			$apiresults = ["result" => "error", "message" => "$goCountInsertedLeads", "duplicates" => $duplicates, "alex_data" => $alex];
		}

		$log_id = log_action($goDB, 'UPLOAD', $log_user, $log_ip, "Uploaded {$goCountInsertedLeads} leads on List ID $theList", $log_group);

	} // END IF handle

	function goGetCampaignList($link, $goCampaignID) {
		//$goCheckCamp = "SELECT list_id FROM vicidial_lists WHERE campaign_id='$goCampaignID';"
		$goDUPLists = '';
		$link->where('campaign_id', $goCampaignID);
		$rsltgoCheckCamp = $link->get('vicidial_lists', null, 'list_id');
		$link->getRowCount();

		foreach ((is_array($rsltgoCheckCamp) ? $rsltgoCheckCamp : []) as $fresultsDup) {
			if (($fresultsDup['list_id'] ?? '') !== '') {
				$goDUPLists .= $fresultsDup['list_id'].",";
			}
		}
		return $goDUPLists;
	}

	function goCheckCustomFieldsName($link, $goCClistID, $gocustomFieldsCSV) {
		$goCClistID = preg_replace('/\D+/', '', (string) $goCClistID);
		$requestedFields = array_values(array_filter(array_map('trim', explode(',', (string) $gocustomFieldsCSV)), static function ($fieldName) {
			return $fieldName !== '' && preg_match('/^[A-Za-z0-9_]+$/', $fieldName);
		}));

		if ($goCClistID === '' || count($requestedFields) === 0) {
			return "error";
		}

		$tableName = "custom_$goCClistID";
		$tableCheck = $link->rawQuery("SHOW TABLES LIKE '$tableName'");
		if (!is_array($tableCheck) || count($tableCheck) < 1) {
			return "error";
		}

		$columns = $link->rawQuery("SHOW COLUMNS FROM `$tableName`");
		$availableFields = [];
		foreach ((is_array($columns) ? $columns : []) as $column) {
			$fieldName = is_array($column) ? (string) ($column['Field'] ?? '') : '';
			if ($fieldName !== '') {
				$availableFields[$fieldName] = true;
			}
		}

		foreach ($requestedFields as $fieldName) {
			if (!isset($availableFields[$fieldName])) {
				return "error";
			}
		}

		return "success";

		/*$rsltSQLCHECK = $link->get("custom_$goCClistID", null, "$gocustomFieldsCSV");
		$query = $link->getLastQuery();

		if(!$rsltSQLCHECK){
			$goRetMessage = "error";
			$goRetMessage = "$query";
		} else {
			/*$goShowCustomFields = "DESC custom_$goCClistID;";
			$rsltgoShowCustomFields = $link->rawQuery($goShowCustomFields);
			$countResultrsltgoShowCustomFields = $link->getRowCount();

			if($countResultrsltgoShowCustomFields > 1) {
				foreach ($rsltgoShowCustomFields as $fresultsShow){
					$goCustomFields .= $fresultsShow['Field'].",";
				}

				$goRetMessage = preg_replace("/,$/",'',$goCustomFields);
			}
			$goRetMessage = "success";
		}

		return $goRetMessage;*/
	}

	// check 1st if fields are not less than 21
	// check 2nd if greater than 21 check the field name spelling from csv vs on the DB custom_LISTID
	// lookup_gmt extgetval
	// $field_regx = "/['\"`\\;]/";
	// $vendor_lead_code =             preg_match($field_regx, "", $vendor_lead_code);
	// $vendor_lead_code =             preg_replace($field_regx, "", $vendor_lead_code);

//echo "File data successfully imported to database!!";
?>
