<?php
 /**
 * @file 		goGetAgentsOnCall.php
 * @brief 		API for Barging
 * @copyright 	Copyright (C) GOautodial Inc.
 * @author     	Jericho James Milo <james@goautodial.com>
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


    // Security issue #10022 reported by Muhammad Subhan: https://goautodial.org/issues/10022
    if (empty($_SERVER['SCRIPT_FILENAME'])
        || realpath($_SERVER['SCRIPT_FILENAME']) !== realpath(__DIR__ . '/goAPI.php')
        || ($check_result ?? null) !== 1 || ($goAction ?? '') !== 'goGetAgentsOnCall'
        || !isset($astDB, $goUser) || !is_string($goUser) || $goUser === '') {
        $apiresults = ["result" => "error", "message" => "Permission denied"];
        return;
    }
    $astDB->where('user', $goUser);
    $actor = $astDB->getOne('vicidial_users', 'active,user_level,vdc_agent_api_access,api_allowed_functions,user_group');
    $allowed = is_string($actor['api_allowed_functions'] ?? null)
        ? preg_split('/\s+/', trim($actor['api_allowed_functions'])) : [];
    if (!is_array($actor) || ($actor['active'] ?? '') !== 'Y'
        || !isset($actor['user_level']) || !is_numeric($actor['user_level']) || (int) $actor['user_level'] <= 6
        || (string) ($actor['vdc_agent_api_access'] ?? '') !== '1'
        || !in_array('blind_monitor', $allowed, true)
        || !isset($actor['user_group']) || !is_string($actor['user_group']) || trim($actor['user_group']) === '') {
        $apiresults = ["result" => "error", "message" => "Permission denied"];
        return;
    }

	$query = "SELECT extension as 'station',vicidial_live_agents.user as 'user',vicidial_users.user_group as 'tenant_id',conf_exten as 'sessionid',status,comments,server_ip,call_server_ip,UNIX_TIMESTAMP(last_call_time) as 'last_call_time',UNIX_TIMESTAMP(last_call_finish) as last_call_finish,campaign_id as 'campaign',UNIX_TIMESTAMP(last_state_change) as 'last_state_change',lead_id,agent_log_id,vicidial_live_agents.callerid as 'callerid' FROM vicidial_live_agents,vicidial_users WHERE vicidial_live_agents.user=vicidial_users.user AND vicidial_live_agents.user_level != 4 AND vicidial_users.user_group = ? ORDER BY status,last_call_time LIMIT 2000;";
    $rsltv = $astDB->rawQuery($query, [$actor['user_group']]);
    $countResult = $astDB->getRowCount();
    //var_dump($query);
    if($countResult > 0) {

        foreach ($rsltv as $fresults) {

            $dataStation[]           = $fresults['station'];
            $dataUser[]              = $fresults['user'];
            $dataTenant_id[]         = $fresults['tenant_id'];
            $dataSession_id[]        = $fresults['sessionid'];
            $dataStatus[]            = $fresults['status'];
            $dataComments[]	         = $fresults['comments'];
            $dataServer_ip[]	     = $fresults['server_ip'];
            $dataCall_server_ip[]	 = $fresults['call_server_ip'];
            $dataLast_call_time[]	 = $fresults['last_call_time'];
            $dataLast_call_finish[]	 = $fresults['last_call_finish'];
            $dataCampaign[]	         = $fresults['campaign'];
            $dataLast_state_change[] = $fresults['last_state_change'];
            $dataLead_id[]           = $fresults['lead_id'];
            $dataAgent_log_id[]	     = $fresults['agent_log_id'];
            $dataCallerid[]	         = $fresults['callerid'];

            $apiresults = ["result" => "success", "station" => $dataStation, "user" => $dataUser, "tenant_id" => $dataTenant_id, "session_id" => $dataSession_id, "status" => $dataStatus, "comments" => $dataComments, "server_ip" => $dataServer_ip, "call_server_ip" => $dataCall_server_ip, "last_call_time" => $dataLast_call_time, "last_call_finish" => $dataLast_call_finish, "campaign" => $dataCampaign, "last_state_change" => $dataLast_state_change, "lead_id" => $dataLead_id, "agent_log_id" => $dataAgent_log_id, "caller_id" => $dataCallerid];

        }

    } else {

            $apiresults = ["result" => "Error: No data to show."];

    }

?>
