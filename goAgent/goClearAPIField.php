<?php
 /**
 * @file 		goClearAPIField.php
 * @brief 		API for Agent UI
 * @copyright 	Copyright (C) GOautodial Inc.
 * @author     	Chris Lomuntad <chris@goautodial.com>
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

// Issue #10076, reported by Muhammad Subhan: https://goautodial.org/issues/10076
$allowedFields = [ 'external_transferconf' => 'external_transferconf' ];
$requestedField = $_GET['goComments'] ?? $_POST['goComments'] ?? null;

if (($auth ?? 0) !== 1 || !isset($goUser) || !is_string($goUser) || $goUser === '') {
    $APIResult = [ "result" => "error", "message" => "Authentication required" ];
} else if (!is_string($requestedField) || !isset($allowedFields[$requestedField])) {
    $APIResult = [ "result" => "error", "message" => "Invalid API field" ];
} else if (!check_agent_login($astDB, $goUser)) {
    $APIResult = [ "result" => "error", "message" => "Agent '$goUser' is currently NOT logged in" ];
} else {
    $field = $allowedFields[$requestedField];
    $astDB->where('user', $goUser);
    $rslt = $astDB->update('vicidial_live_agents', [ $field => '' ]);
    $APIResult = $rslt
        ? [ "result" => "success", "message" => "DONE: $field" ]
        : [ "result" => "error", "message" => "Unable to clear API field" ];
}
?>
