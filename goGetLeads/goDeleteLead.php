<?php
 /**
 * @file 		goDeleteLead.php
 * @brief 		API for Deleting Leads
 * @copyright 	Copyright (C) GOautodial Inc.
 * @author     	Alexander Abenoja  <alex@goautodial.com>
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


    if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
        http_response_code(403);
        exit('Direct access denied');
    }
    require_once __DIR__ . '/leadAuthorization.php';
    $identity = authorizeLeadResource($astDB, $goUser ?? null, $goPass ?? null, $check_result ?? null, $system_settings ?? null, $_REQUEST['lead_id'] ?? null);
    if (!$identity) {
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


    // POST or GET Variables
    $lead_id 											= $astDB->escape(($_REQUEST['lead_id'] ?? ''));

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
	} else {
		$goapiaccess = 1;
		$userlevel = $identity['level'];

		if ($goapiaccess > 0 && $userlevel > 7) {
			// check lead_id if it exists
			$astDB->where("lead_id", $lead_id);
            $astDB->where('list_id', $identity['list_id']);
			$fresults 									= $astDB->getOne("vicidial_list", "lead_id");

			if ($fresults) {
                $astDB->where('lead_id', $lead_id);
                $astDB->where('list_id', $identity['list_id']);
                if (!$astDB->delete('vicidial_list')) {
                    $apiresults = ['result' => 'Error: Could not delete lead.'];
                    return;
                }
                $deleteQuery = $astDB->getLastQuery();
                // delete() does not populate the builder's affected-row count.
                $deleted = $astDB->rawQuery('SELECT ROW_COUNT() AS affected_rows');
                if (!is_array($deleted) || (int) ($deleted[0]['affected_rows'] ?? 0) !== 1) {
                    $apiresults = ['result' => 'Error: Lead no longer available.'];
                    return;
                }
                $log_id = log_action($goDB, 'DELETE', $log_user, $log_ip, "Deleted Lead ID: $lead_id", $log_group, $deleteQuery);

				// check if customer
				$goDB->where("lead_id", $lead_id);
				$fresultsgo 							= $goDB->getOne("go_customers", "lead_id");

				if ($fresultsgo) {
					$goDB->where("lead_id", $lead_id);
					$goDB->delete('go_customers');

					$log_id 							= log_action($goDB, 'DELETE', $log_user, $log_ip, "Deleted Lead ID: $lead_id", $log_group, $goDB->getLastQuery());
				}


				$apiresults								= [
					"result" 								=> "success"
				];
			} else {
				$err_msg 								= error_handle("10010");
				$apiresults 							= [
					"code" 									=> "10010",
					"result" 								=> $err_msg
				];
				//$apiresults = array("result" => "Error: Lead ID does not exist.");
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
