<?php
 /**
 * @file 		goEditLeads.php
 * @brief 		API for Editing Leads
 * @copyright 	Copyright (C) 2018 GOautodial Inc.
 * @author     	Alexander Abenoja
 * @author     	Chris Lomuntad
 * @author		Demian Lizandro A. Biscocho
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
    require_once __DIR__ . '/leadAuthorization.php';
    $identity = authorizeLeadResource($astDB, $goUser ?? null, $goPass ?? null, $check_result ?? null, $system_settings ?? null, $_REQUEST['lead_id'] ?? null);
    if (!$identity || (isset($_REQUEST['list_id']) && (!is_scalar($_REQUEST['list_id']) || ((string) $_REQUEST['list_id'] !== '' && (string) $_REQUEST['list_id'] !== (string) $identity['list_id'])))) {
        $apiresults = ['code' => '10001', 'result' => error_handle('10001')];
        return;
    }
    $log_user = $identity['user'];
    $log_group = $identity['group'];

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


	$list_id = $identity['list_id'];
	$lead_id 											= $astDB->escape(($_REQUEST["lead_id"] ?? ''));
	$first_name 										= $astDB->escape(($_REQUEST["first_name"] ?? ''));
	$middle_initial 									= $astDB->escape(($_REQUEST["middle_initial"] ?? ''));
	$last_name 											= $astDB->escape(($_REQUEST["last_name"] ?? ''));
	$gender 											= $astDB->escape(($_REQUEST["gender"] ?? ''));
	$email 												= $astDB->escape(($_REQUEST["email"] ?? ''));
	$phone_number 										= $astDB->escape(($_REQUEST["phone_number"] ?? ''));
	$alt_phone 											= $astDB->escape(($_REQUEST["alt_phone"] ?? ''));
	$address1 											= $astDB->escape(($_REQUEST["address1"] ?? ''));
	$address2 											= $astDB->escape(($_REQUEST["address2"] ?? ''));
	$address3 											= $astDB->escape(($_REQUEST["address3"] ?? ''));
	$city 												= $astDB->escape(($_REQUEST["city"] ?? ''));
	$state 												= $astDB->escape(($_REQUEST["state"] ?? ''));
	$province 											= $astDB->escape(($_REQUEST["province"] ?? ''));
	$postal_code 										= $astDB->escape(($_REQUEST["postal_code"] ?? ''));
	$country_code 										= $astDB->escape(($_REQUEST["country_code"] ?? ''));
	$date_of_birth 										= $astDB->escape(($_REQUEST["date_of_birth"] ?? ''));
	$title 												= $astDB->escape(($_REQUEST["title"] ?? ''));
	$status 											= $astDB->escape(($_REQUEST["status"] ?? ''));
	$comments											= $astDB->escape(($_REQUEST["comments"] ?? ''));
	$is_customer 										= $astDB->escape(($_REQUEST["is_customer"] ?? ''));
	$user_id 											= $astDB->escape(($_REQUEST["user_id"] ?? ''));
	$user 												= $astDB->escape(($_REQUEST["user"] ?? ''));
	$avatar 											= $astDB->escape(($_REQUEST["avatar"] ?? '')); //base64 encoded
	$web_form_address 								= $astDB->escape(($_REQUEST["web_form_address"] ?? ''));
	$defGender 											= ["M", "F", "U"];
	    $custom_fields                                      = ($_REQUEST["custom_fields"] ?? []);
		$custom_fields 									= is_array($custom_fields) ? $custom_fields : [];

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
	} elseif (empty($lead_id) || is_null($lead_id)) {
		$err_msg 										= error_handle("40001");
		$apiresults 									= [
			"code" 											=> "40001",
			"result" 										=> $err_msg
		];
	} elseif (preg_match("/[\"^£$%&*()}{@#~?><>,|=_+¬]/", (string) $first_name) && !empty($first_name)) {
		$err_msg 										= error_handle("41004", "first_name");
		$apiresults 									= [
			"code" 											=> "41004",
			"result" 										=> $err_msg
		];
	} elseif (preg_match("/[\"^£$%&*()}{@#~?><>,|=_+¬]/", (string) $middle_initial) && !empty($middle_initial)) {
		$err_msg 										= error_handle("41004", "middle_initial");
		$apiresults 									= [
			"code" 											=> "41004",
			"result" 										=> $err_msg
		];
	} elseif (preg_match("/[\"^£$%&*()}{@#~?><>,|=_+¬]/", (string) $last_name) && !empty($last_name)) {
		$err_msg 										= error_handle("41004", "last_name");
		$apiresults 									= [
			"code" 											=> "41004",
			"result" 										=> $err_msg
		];
	} elseif (preg_match("/[\"^£$%&*()}{@#~?><>,|=_+¬]/", (string) $phone_number) && !empty($phone_number)) {
		$err_msg 										= error_handle("41004", "phone_number");
		$apiresults 									= [
			"code" 											=> "41004",
			"result" 										=> $err_msg
		];
	} elseif (!in_array($gender, (is_array($defGender) ? $defGender : [])) && $gender != null) {
		$err_msg 										= error_handle("41006", "gender");
		$apiresults 									= [
			"code" 											=> "41006",
			"result" 										=> $err_msg
		];
	} elseif(preg_match("/[\"^£$%&*()}{@#~?><>,|=_+¬]/", (string) $web_form_address)) {
		$err_msg 										= error_handle("41004", "web_form_address");
		$apiresults 									= [
			"code" 											=> "41004",
			"result" 										=> $err_msg
		];
	} else {
		$goapiaccess = 1;
		$userlevel = $identity['level'];

		if ($goapiaccess > 0 && $userlevel > 7) {
			// check lead_id if it exists
			$astDB->where("lead_id", $lead_id);
            $astDB->where('list_id', $identity['list_id']);
			$fresultsv 									= $astDB->get("vicidial_list");

			if ($astDB->count > 0) {
				foreach ($fresultsv as $fresults) {
					$data_first_name 					= $fresults["first_name"];
					$data_middle_initial 				= $fresults["middle_initial"];
					$data_last_name 					= $fresults["last_name"];
					$data_gender 						= $fresults["gender"];
					$data_email 						= $fresults["email"];
					$data_phone_number 					= $fresults["phone_number"];
					$data_alt_phone 					= $fresults["alt_phone"];
					$data_address1 						= $fresults["address1"];
					$data_address2 						= $fresults["address2"];
					$data_address3 						= $fresults["address3"];
					$data_city 							= $fresults["city"];
					$data_state							= $fresults["state"];
					$data_province						= $fresults["province"];
					$data_postal_code 					= $fresults["postal_code"];
					$data_country_code 					= $fresults["country_code"];
					$data_date_of_birth 				= $fresults["date_of_birth"];
					$data_title 						= $fresults["title"];
					$data_status 						= $fresults["status"];
				}

				if (empty($first_name))
					$first_name 						= $data_first_name;
				if  (empty($middle_initial))
					$middle_initial 					= $data_middle_initial;
				if (empty($last_name))
					$last_name 							= $data_last_name;
				if (empty($gender))
					$gender 							= $data_gender;
				if (empty($email))
					$email 								= $data_email;
				if (empty($phone_number))
					$phone_number     					= $data_phone_number;
				if (empty($alt_phone))
					$alt_phone 							= $data_alt_phone;
				if (empty($address1))
					$address1							= $data_address1;
				if (empty($address2))
					$address2							= $data_address2;
				if (empty($address3))
					$address3							= $data_address3;
				if (empty($city))
					$city								= $data_city;
				if (empty($state))
					$state								= $data_state;
				if (empty($province))
					$province							= $data_province;
				if (empty($postal_code))
					$postal_code						= $data_postal_code;
				if (empty($country_code))
					$country_code						= $data_country_code;
				if (empty($date_of_birth))
					$date_of_birth						= $data_date_of_birth;
				if (empty($title))
					$title								= $data_title;
				if (empty($status))
					$status								= $data_status;

				$data									= [
					"first_name"							=> $first_name,
					"middle_initial"						=> $middle_initial,
					"last_name"								=> $last_name,
					"gender"								=> $gender,
					"email"									=> $email,
					"phone_number"							=> $phone_number,
					"alt_phone"								=> $alt_phone,
					"address1"								=> $address1,
					"address2"								=> $address2,
					"address3"								=> $address3,
					"city"									=> $city,
					"state"									=> $state,
					"province"								=> $province,
					"postal_code"							=> $postal_code,
					"country_code"							=> $country_code,
					"date_of_birth"							=> $date_of_birth,
					"title"									=> $title,
					"status"								=> $status,
					"comments"								=> $comments,
				];

				$astDB->where("lead_id", $lead_id);
                $astDB->where('list_id', $identity['list_id']);
				$updated = $astDB->update("vicidial_list", $data);
                if (!$updated) {
                    $apiresults = ['result' => 'Error: Could not update lead.'];
                    return;
                }
                // MySQL reports changed rows, so an unchanged match needs a scoped recheck.
                if ($astDB->getRowCount() === 0) {
                    $astDB->where('lead_id', $lead_id);
                    $astDB->where('list_id', $identity['list_id']);
                    if (!$astDB->getOne('vicidial_list', 'lead_id')) {
                        $apiresults = ['result' => 'Error: Lead no longer available.'];
                        return;
                    }
                }

                if (!empty($custom_fields)) {
                    $cf_data = [];
                    $astDB->where('list_id', $list_id);
                    $astDB->where('field_type', ['SCRIPT', 'DISPLAY'], 'not in');
                    $field_rows = $astDB->get('vicidial_lists_fields', null, 'field_label');
                    $allowed_fields = [];
                    foreach (is_array($field_rows) ? $field_rows : [] as $row) {
                        $label = (string) ($row['field_label'] ?? '');
                        if ($label !== '' && preg_match('/^[A-Za-z0-9_]+$/', $label) && strcasecmp($label, 'lead_id') !== 0) {
                            $allowed_fields[$label] = true;
                        }
                    }
                    foreach ($custom_fields as $field => $value) {
                        $field = (string) $field;
                        if (isset($allowed_fields[$field]) && is_scalar($value)) {
                            $cf_data[$field] = $astDB->escape((string) $value);
                        }
                    }

                    $customTable = "custom_" . preg_replace('/\D+/', '', (string) $list_id);
                    $customTableExists = ($customTable !== 'custom_') ? $astDB->rawQuery("SHOW TABLES LIKE '$customTable'") : [];

                    if (!empty($cf_data) && is_array($customTableExists) && count($customTableExists) > 0) {
                        $astDB->where("lead_id", $lead_id);
                        $rslt = $astDB->get($customTable);

                        if ($astDB->count > 0) {
                            $astDB->where("lead_id", $lead_id);
                            $astDB->update($customTable, $cf_data);
                        } else {
                            $cf_data["lead_id"] = $lead_id;
                            $astDB->insert($customTable, $cf_data);
                        }
                    }
                }

				$log_id 								= log_action($goDB, "MODIFY", $log_user, $log_ip, "Modified the Lead ID: $lead_id", $log_group, $astDB->getLastQuery());

				// check if existing customer
				$goDB->where("lead_id", $lead_id);
				$goDB->getOne("go_customers", "lead_id");

				if ($goDB->count < 1) {
					if ($is_customer > 0) {
						$datago                                         = [
							"lead_id"                                       => $lead_id,
							"group_list_id"                         		=> $log_group,
							"avatar"                                        => $avatar
						];

						$exec_go                                        = $goDB
							->insert("go_customers", $datago);

						$log_id                                         = log_action($goDB, "MODIFY", $log_user, $log_ip, "Modified the Lead ID: $lead_id", $log_group, $goDB->getLastQuery());
					}
				} else {
					if($is_customer == 0){
						$exec_go                                        = $goDB
							->where("lead_id", $lead_id)
							->delete("go_customers");
						$log_id                                         = log_action($goDB, "MODIFY", $log_user, $log_ip, "Modified the Lead ID: $lead_id", $log_group, $goDB->getLastQuery());
					}
				}

			$apiresults                                             = [
				"result"                                                        => "success",
			];

			} else {
				$err_msg 								= error_handle("41004", "lead_id. Doesn't exist");
				$apiresults 							= [
					"code" 									=> "41004",
					"result" 								=> $err_msg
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
