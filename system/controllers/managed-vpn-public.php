<?php
// Public Managed VPN catalogue. Authentication is required only when purchasing.
$vpnPublicPlans = ORM::for_table('tbl_managed_vpn_plans')
    ->where('enabled', 1)
    ->where_gt('price', 0)
    ->order_by_asc('price')
    ->find_array();

$ui->assign('_title', 'JM Managed VPN');
$ui->assign('vpn_public_plans', $vpnPublicPlans);
$ui->display('customer/managed-vpn-public.tpl');
