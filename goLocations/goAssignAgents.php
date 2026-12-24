<?php
 /**
 * @file 		goAssignAgents.php
 * @brief 		API for Assigning Agents to Locations
 * @copyright 	Copyright (C) GOautodial Inc.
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

// Security issue #10049 reported by Muhammad Subhan: https://goautodial.org/issues/10049
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(403);
    exit;
}

$APIResult = $apiresults = ['result' => 'error', 'message' => 'Assignment denied'];
if (($check_result ?? 0) !== 1 || !is_string($goUser ?? null) || $goUser === '') {
    return;
}

try {
    $actor = $astDB->where('user', $goUser)->getOne('vicidial_users', 'user,user_group,user_level,active');
    if (!is_array($actor) || ($actor['user'] ?? null) !== $goUser ||
        (string) ($actor['user_level'] ?? '') !== '9' || ($actor['active'] ?? null) !== 'Y' ||
        !is_string($actor['user_group'] ?? null) || $actor['user_group'] === '') {
        return;
    }
    $group = $actor['user_group'];
    $access = $goDB->where('user_group', $group)->getOne('user_access_group', 'permissions');
    $permissions = json_decode((string) ($access['permissions'] ?? ''), true);
    if (($permissions['user']['user_update'] ?? null) !== 'U') {
        return;
    }

    $agents = $_GET['agents'] ?? $_POST['agents'] ?? null;
    $campaigns = $_GET['campaigns'] ?? $_POST['campaigns'] ?? null;
    $location = $_GET['location'] ?? $_POST['location'] ?? null;
    if (!is_array($agents) || !$agents || !is_array($campaigns) || !$campaigns ||
        !is_string($location) || trim($location) === '') {
        $APIResult = $apiresults = ['result' => 'error', 'message' => 'Invalid assignment parameters'];
        return;
    }
    foreach ($agents as $id) {
        if ((!is_string($id) && !is_int($id)) || !ctype_digit((string) $id) || (int) $id < 1) {
            $APIResult = $apiresults = ['result' => 'error', 'message' => 'Invalid agent'];
            return;
        }
    }
    foreach ($campaigns as $campaign) {
        if (!is_string($campaign) || trim($campaign) === '') {
            $APIResult = $apiresults = ['result' => 'error', 'message' => 'Invalid campaign'];
            return;
        }
    }
    $agents = array_unique($agents);
    $campaigns = array_unique($campaigns);

    // Names are not necessarily unique; do not guess which location was intended.
    $locations = $goDB->where('name', $location)->get('locations', 2, 'id,name,user_group');
    if (!is_array($locations) || count($locations) !== 1 ||
        (string) ($locations[0]['name'] ?? '') !== $location || empty($locations[0]['id']) ||
        !is_string($locations[0]['user_group'] ?? null)) {
        return;
    }
    $owners = array_map('trim', explode(',', $locations[0]['user_group']));
    if (!$owners || count(array_unique($owners)) !== 1 || $owners[0] !== $group) {
        return;
    }
    $locationId = $locations[0]['id'];
    $validatedAgents = [];
    foreach ($agents as $id) {
        $target = $astDB->where('user_id', $id)->getOne('vicidial_users', 'user_id,user,user_group,full_name');
        if (!is_array($target) || (string) ($target['user_id'] ?? '') !== (string) $id ||
            !is_string($target['user'] ?? null) || $target['user'] === '' ||
            $target['user'] === $actor['user'] || ($target['user_group'] ?? null) !== $group) {
            return;
        }
        $profile = $goDB->where('userid', $id)->getOne('users', 'userid,name,user_group');
        if (!is_array($profile) || (string) ($profile['userid'] ?? '') !== (string) $id ||
            ($profile['name'] ?? null) !== $target['user'] || ($profile['user_group'] ?? null) !== $group) {
            return;
        }
        $validatedAgents[] = $target;
    }
    $validatedCampaigns = [];
    foreach ($campaigns as $campaign) {
        $row = $astDB->where('campaign_id', $campaign)->getOne('vicidial_campaigns', 'campaign_id,campaign_name,user_group');
        if (!is_array($row) || ($row['campaign_id'] ?? null) !== $campaign || ($row['user_group'] ?? null) !== $group) {
            return;
        }
        $validatedCampaigns[] = $row;
    }

    $newAssignments = [];
    foreach ($validatedAgents as $target) {
        foreach ($validatedCampaigns as $campaign) {
            $existing = $astDB->where('user', $target['user'])->where('campaign_id', $campaign['campaign_id'])
                ->get('vicidial_campaign_agents', 1, 'id');
            if (!is_array($existing)) {
                throw new RuntimeException('Could not check campaign assignment');
            }
            if (!$existing) {
                $insertId = $astDB->insert('vicidial_campaign_agents', [
                    'user' => $target['user'], 'campaign_id' => $campaign['campaign_id'],
                    'campaign_rank' => 0, 'campaign_weight' => 0, 'calls_today' => 0,
                    'group_web_vars' => '', 'campaign_grade' => 1
                ]);
                if (!$insertId) {
                    throw new RuntimeException('Could not create campaign assignment');
                }
                $newAssignments[] = [
                    'campaign_agent' => $insertId, 'user_id' => $target['user_id'],
                    'user' => $target['user'], 'full_name' => $target['full_name'],
                    'campaign_name' => html_entity_decode($campaign['campaign_name']),
                    'campaign_id' => $campaign['campaign_id']
                ];
            }
        }
        if (!$goDB->where('userid', $target['user_id'])->update('users', ['location_id' => $locationId])) {
            throw new RuntimeException('Could not update agent location');
        }
    }
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!log_action($goDB, 'MODIFY', $actor['user'], $ip,
        'Assigned agents ' . implode(',', array_column($validatedAgents, 'user')) .
        ' to location ' . $location . ' and campaigns ' . implode(',', $campaigns), $group)) {
        throw new RuntimeException('Could not record assignment audit');
    }
    $APIResult = $apiresults = ['result' => 'success', 'data' => $newAssignments];
} catch (Throwable $e) {
    // Writes span separate database connections and may already have succeeded.
    $APIResult = $apiresults = ['result' => 'error', 'message' => 'Assignment failed; changes may be partial'];
}
?>
