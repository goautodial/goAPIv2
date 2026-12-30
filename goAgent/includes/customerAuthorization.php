<?php
// Issue #10028, reported by Muhammad: https://goautodial.org/issues/10028
function go_agent_customer_scope($db, $user, $leadId)
{
    if (!is_string($user) || $user === '' || !is_scalar($leadId) || !preg_match('/^[1-9][0-9]*$/D', (string) $leadId)) return false;
    $db->where('user', $user);
    $agent = $db->getOne('vicidial_users', 'user,user_group');
    if (!is_array($agent) || ($agent['user'] ?? null) !== $user || empty($agent['user_group'])) return false;
    $group = $agent['user_group'];
    $db->where('user_group', $group);
    $permissions = $db->getOne('vicidial_user_groups', 'allowed_campaigns');
    if (!is_array($permissions) || !is_string($permissions['allowed_campaigns'] ?? null)) return false;
    $allowed = preg_split('/[\s,]+/', trim($permissions['allowed_campaigns']), -1, PREG_SPLIT_NO_EMPTY);
    // A user with multiple live sessions has no unambiguous server-side campaign.
    $db->where('user', $user);
    $sessions = $db->get('vicidial_live_agents', 2, 'campaign_id');
    if (!is_array($sessions) || count($sessions) !== 1 || !is_string($sessions[0]['campaign_id'] ?? null) || $sessions[0]['campaign_id'] === '') return false;
    $activeCampaign = $sessions[0]['campaign_id'];
    $db->where('lead_id', (string) $leadId);
    $lead = $db->getOne('vicidial_list', 'lead_id,list_id');
    if (!is_array($lead) || !preg_match('/^[1-9][0-9]*$/D', (string) ($lead['list_id'] ?? ''))) return false;
    $db->where('list_id', $lead['list_id']);
    $db->where('user_group', $group);
    $db->where('campaign_id', $activeCampaign);
    $list = $db->getOne('vicidial_lists', 'list_id,campaign_id');
    $campaign = is_array($list) ? ($list['campaign_id'] ?? '') : '';
    if (!is_string($campaign) || $campaign !== $activeCampaign || (!in_array('ALL-CAMPAIGNS', $allowed, true) && !in_array($campaign, $allowed, true))) return false;
    return ['lead_id' => (string) $leadId, 'list_id' => (string) $lead['list_id'], 'user_group' => $group];
}
