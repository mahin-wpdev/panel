<?php
/**
 *  PHP Mikrotik Billing (https://github.com/mahin-wpdev/panel/)
 *  by the PHPNuxBill upstream contributors
 **/

_admin();
$ui->assign('_title', 'Community');
$ui->assign('_system_menu', 'community');

$action = $routes['1'];
$ui->assign('_admin', $admin);
$ui->assign('csrf_token', Csrf::generateAndStoreToken());

switch ($action) {
    case 'rollback':
        $ui->assign('_title', 'Rollback Update');
        $masters = json_decode(Http::getData("https://api.github.com/repos/mahin-wpdev/panel/commits?per_page=100",['User-Agent: Mozilla/5.0 (Macintosh; Intel Mac OS X 10.15; rv:125.0) Gecko/20100101 Firefox/125.0']), true);
        $devs = json_decode(Http::getData("https://api.github.com/repos/mahin-wpdev/panel/commits?sha=Development&per_page=100",['User-Agent: Mozilla/5.0 (Macintosh; Intel Mac OS X 10.15; rv:125.0) Gecko/20100101 Firefox/125.0']), true);

        $ui->assign('masters', $masters);
        $ui->assign('devs', $devs);
        $ui->display('admin/rollback.tpl');
        break;
    default:
        $ui->display('admin/community.tpl');
}