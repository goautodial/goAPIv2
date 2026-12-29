<?php
// Security issue reported by Muhammad: no trusted osTicket identity or scope mapping exists.
if (isset($_SERVER["SCRIPT_FILENAME"]) && realpath($_SERVER["SCRIPT_FILENAME"]) === __FILE__) {
    http_response_code(403);
    exit("Direct access denied");
}
$apiresults = ["result" => "error", "message" => "osTicket read access denied."];
return;
 /**
 * @file 		goGetHelpdeskDepartmentInfo.php
 * @brief 		API for Getting Helpdesk Department Info - OS Ticket
 * @copyright 	Copyright (C) GOautodial Inc.
 * @author		Demian Lizandro Biscocho  <demian@goautodial.com>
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

    $deptid = $ostDB->escape(($_REQUEST['deptid'] ?? ''));
    ### Check user_id if its null or empty
    if($deptid == null && $deptid == 0) { 
        $apiresults = ["result" => "Error: Set a value for Department ID."]; 
    } else {         
        $groupId = go_get_groupid($goUser, $astDB);

        if (!checkIfTenant($groupId, $goDB)) {
            $ul='';
        } else { 
            $ul = "AND p.user_group='$groupId'";  
        }

        //$query = "SELECT id, name from ost_department WHERE id='$deptid'";
        $ostDB->where('id', $deptid);
        $rsltv = $ostDB->get('ost_department', null, 'id,name');
        //var_dump($rsltv);
        $countResult = $ostDB->getRowCount();
        
        if($countResult > 0) {
            $data = [];
            foreach ($rsltv as $fresults){
                $data[] = urlencode_array($fresults);
            }
            $apiresults = ["result" => "success", "data" => $data];
        } else {
            $apiresults = ["result" => "Error: No data to show."];
        }
    }
    
    function urlencode_array($array) {
        $out_array = [];
        foreach($array as $key => $value) {
            $out_array[rawurlencode((string) $key)] = rawurlencode((string) $value);
        }
        return $out_array;
    }
?>