<?php

/**
 *  PHP Mikrotik Billing (https://github.com/hotspotbilling/phpnuxbill/)
 *  by the PHPNuxBill upstream contributors
 **/

_admin();
$ui->assign('_title', 'PHPNuxBill Logs');
$ui->assign('_system_menu', 'logs');

$action = $routes['1'];
$ui->assign('_admin', $admin);

if (!in_array($admin['user_type'], ['SuperAdmin', 'Admin'])) {
    _alert(Lang::T('You do not have permission to access this page'), 'danger', "dashboard");
}


switch ($action) {
    case 'list-csv':
        $logs = ORM::for_table('tbl_logs')
            ->select('id')
            ->select('date')
            ->select('type')
            ->select('description')
            ->select('userid')
            ->select('ip')
            ->order_by_asc('id')->find_array();
        $h = false;
        set_time_limit(-1);
        header('Pragma: public');
        header('Expires: 0');
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
        header("Content-type: text/csv");
        header('Content-Disposition: attachment;filename="activity-logs_' . date('Y-m-d_H_i') . '.csv"');
        header('Content-Transfer-Encoding: binary');
        foreach ($logs as $log) {
            $ks = [];
            $vs = [];
            foreach ($log as $k => $v) {
                $ks[] = $k;
                $vs[] = $v;
            }
            if (!$h) {
                echo '"' . implode('";"', $ks) . "\"\n";
                $h = true;
            }
            echo '"' . implode('";"', $vs) . "\"\n";
        }
        break;
    case 'radius-csv':
        $logs = ORM::for_table('radpostauth')
            ->select('id')
            ->select('username')
            ->select('pass')
            ->select('reply')
            ->select('authdate')
            ->order_by_asc('id')->find_array();
        $h = false;
        set_time_limit(-1);
        header('Pragma: public');
        header('Expires: 0');
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
        header("Content-type: text/csv");
        header('Content-Disposition: attachment;filename="radius-logs_' . date('Y-m-d_H_i') . '.csv"');
        header('Content-Transfer-Encoding: binary');
        foreach ($logs as $log) {
            $ks = [];
            $vs = [];
            foreach ($log as $k => $v) {
                $ks[] = $k;
                $vs[] = $v;
            }
            if (!$h) {
                echo '"' . implode('";"', $ks) . "\"\n";
                $h = true;
            }
            echo '"' . implode('";"', $vs) . "\"\n";
        }
        break;

    case 'message-csv':
        $logs = ORM::for_table('tbl_message_logs')
            ->select('id')
            ->select('message_type')
            ->select('recipient')
            ->select('message_content')
            ->select('status')
            ->select('error_message')
            ->select('sent_at')
            ->select('source_type')
            ->select('reseller_id')
            ->order_by_asc('id')->find_array();
        $h = false;
        set_time_limit(-1);
        header('Pragma: public');
        header('Expires: 0');
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
        header("Content-type: text/csv");
        header('Content-Disposition: attachment;filename="message-logs_' . date('Y-m-d_H_i') . '.csv"');
        header('Content-Transfer-Encoding: binary');
        foreach ($logs as $log) {
            $ks = [];
            $vs = [];
            foreach ($log as $k => $v) {
                $ks[] = $k;
                $vs[] = $v;
            }
            if (!$h) {
                echo '"' . implode('";"', $ks) . "\"\n";
                $h = true;
            }
            echo '"' . implode('";"', $vs) . "\"\n";
        }
        break;

    case 'list':
        $q = (_post('q') ? _post('q') : _get('q'));
        $keep = _post('keep');
        if (!empty($keep)) {
            ORM::raw_execute("DELETE FROM tbl_logs WHERE UNIX_TIMESTAMP(date) < UNIX_TIMESTAMP(DATE_SUB(NOW(), INTERVAL $keep DAY))");
            r2(getUrl('logs/list/'), 's', "Delete logs older than $keep days");
        }
        if ($q != '') {
            $query = ORM::for_table('tbl_logs')->where_like('description', '%' . $q . '%')->order_by_desc('id');
            $d = Paginator::findMany($query, ['q' => $q]);
        } else {
            $query = ORM::for_table('tbl_logs')->order_by_desc('id');
            $d = Paginator::findMany($query);
        }

        $ui->assign('d', $d);
        $ui->assign('q', $q);
        $ui->display('admin/logs/system.tpl');
        break;
    case 'radius':
        $q = (_post('q') ? _post('q') : _get('q'));
        $keep = _post('keep');
        if (!empty($keep)) {
            ORM::raw_execute("DELETE FROM radpostauth WHERE UNIX_TIMESTAMP(authdate) < UNIX_TIMESTAMP(DATE_SUB(NOW(), INTERVAL $keep DAY))", [], 'radius');
            r2(getUrl('logs/radius/'), 's', "Delete logs older than $keep days");
        }
        if ($q != '') {
            $query = ORM::for_table('radpostauth', 'radius')->where_like('username', '%' . $q . '%')->order_by_desc('id');
            $d = Paginator::findMany($query, ['q' => $q]);
        } else {
            $query = ORM::for_table('radpostauth', 'radius')->order_by_desc('id');
            $d = Paginator::findMany($query);
        }

        $ui->assign('d', $d);
        $ui->assign('q', $q);
        $ui->display('admin/logs/radius.tpl');
        break;

    case 'sms-audit':
        $rows=ORM::get_db()->query("SELECT a.*,r.name AS reseller_name FROM tbl_sms_audit_logs a LEFT JOIN tbl_resellers r ON r.id=a.reseller_id ORDER BY a.id DESC LIMIT 500")->fetchAll(PDO::FETCH_ASSOC);
        $ui->assign('sms_audit_rows',$rows);
        $ui->display('admin/logs/sms-audit.tpl');
        break;

    case 'sms-center':
        $q=trim((string)(_get('q')??''));$owner=(string)_get('owner','all');if(!in_array($owner,['all','admin','reseller'],true))$owner='all';
        $direction=(string)_get('direction','all');if(!in_array($direction,['all','incoming','outgoing'],true))$direction='all';
        $page=max(1,(int)_get('page',1));$perPage=50;$offset=($page-1)*$perPage;$where=[];$params=[];
        if($owner!=='all'){$where[]='source_type=?';$params[]=$owner;}if($direction!=='all'){$where[]='direction=?';$params[]=$direction;}
        if($q!==''){$where[]='(contact LIKE ? OR body LIKE ? OR status LIKE ? OR reseller_name LIKE ? OR device_label LIKE ? OR device_id LIKE ?)';for($i=0;$i<6;$i++)$params[]='%'.$q.'%';}
        $whereSql=$where?' WHERE '.implode(' AND ',$where):'';
        $union="SELECT CONVERT('incoming' USING utf8mb4) COLLATE utf8mb4_unicode_ci direction,i.id source_id,CONVERT(i.sender USING utf8mb4) COLLATE utf8mb4_unicode_ci contact,CONVERT(i.message_content USING utf8mb4) COLLATE utf8mb4_unicode_ci body,FROM_UNIXTIME(i.received_at_ms/1000) message_at,CONVERT(d.owner_type USING utf8mb4) COLLATE utf8mb4_unicode_ci source_type,d.reseller_id,CONVERT(r.name USING utf8mb4) COLLATE utf8mb4_unicode_ci reseller_name,CONVERT(d.label USING utf8mb4) COLLATE utf8mb4_unicode_ci device_label,CONVERT(d.device_id USING utf8mb4) COLLATE utf8mb4_unicode_ci device_id,CONVERT(i.payment_status USING utf8mb4) COLLATE utf8mb4_unicode_ci status,CONVERT(COALESCE(i.payment_method,'SMS') USING utf8mb4) COLLATE utf8mb4_unicode_ci detail,CONVERT(COALESCE(i.transaction_id,'') USING utf8mb4) COLLATE utf8mb4_unicode_ci reference_code FROM tbl_sms_gateway_inbox i JOIN tbl_sms_gateway_devices d ON d.device_id=i.device_id LEFT JOIN tbl_resellers r ON r.id=d.reseller_id UNION ALL SELECT CONVERT('outgoing' USING utf8mb4) COLLATE utf8mb4_unicode_ci direction,o.id source_id,CONVERT(o.recipient USING utf8mb4) COLLATE utf8mb4_unicode_ci contact,CONVERT(o.message_content USING utf8mb4) COLLATE utf8mb4_unicode_ci body,COALESCE(o.sent_at,o.updated_at,o.created_at) message_at,CONVERT(o.source_type USING utf8mb4) COLLATE utf8mb4_unicode_ci source_type,o.reseller_id,CONVERT(r.name USING utf8mb4) COLLATE utf8mb4_unicode_ci reseller_name,CONVERT(d.label USING utf8mb4) COLLATE utf8mb4_unicode_ci device_label,CONVERT(d.device_id USING utf8mb4) COLLATE utf8mb4_unicode_ci device_id,CONVERT(o.status USING utf8mb4) COLLATE utf8mb4_unicode_ci status,CONVERT('SMS' USING utf8mb4) COLLATE utf8mb4_unicode_ci detail,CONVERT('' USING utf8mb4) COLLATE utf8mb4_unicode_ci reference_code FROM tbl_sms_gateway_outbox o LEFT JOIN tbl_sms_gateway_devices d ON d.device_id=o.device_id LEFT JOIN tbl_resellers r ON r.id=o.reseller_id UNION ALL SELECT CONVERT('outgoing' USING utf8mb4) COLLATE utf8mb4_unicode_ci direction,m.id source_id,CONVERT(m.recipient USING utf8mb4) COLLATE utf8mb4_unicode_ci contact,CONVERT(m.message_content USING utf8mb4) COLLATE utf8mb4_unicode_ci body,m.sent_at message_at,CONVERT(m.source_type USING utf8mb4) COLLATE utf8mb4_unicode_ci source_type,m.reseller_id,CONVERT(r.name USING utf8mb4) COLLATE utf8mb4_unicode_ci reseller_name,CONVERT('' USING utf8mb4) COLLATE utf8mb4_unicode_ci device_label,CONVERT('' USING utf8mb4) COLLATE utf8mb4_unicode_ci device_id,CONVERT(m.status USING utf8mb4) COLLATE utf8mb4_unicode_ci status,CONVERT(m.message_type USING utf8mb4) COLLATE utf8mb4_unicode_ci detail,CONVERT(COALESCE(m.error_message,'') USING utf8mb4) COLLATE utf8mb4_unicode_ci reference_code FROM tbl_message_logs m LEFT JOIN tbl_resellers r ON r.id=m.reseller_id WHERE LOWER(m.message_type) LIKE '%sms%' AND NOT EXISTS (SELECT 1 FROM tbl_sms_gateway_outbox o WHERE o.message_log_id=m.id)";
        $db=ORM::get_db();$count=$db->prepare('SELECT COUNT(*) FROM ('.$union.') all_messages'.$whereSql);$count->execute($params);$total=(int)$count->fetchColumn();
        $query=$db->prepare('SELECT * FROM ('.$union.') all_messages'.$whereSql.' ORDER BY message_at DESC,source_id DESC LIMIT '.$perPage.' OFFSET '.$offset);$query->execute($params);$rows=$query->fetchAll(PDO::FETCH_ASSOC);
        $summary=$db->query("SELECT (SELECT COUNT(*) FROM tbl_sms_gateway_inbox) incoming,(SELECT COUNT(*) FROM tbl_sms_gateway_outbox) outgoing,(SELECT COUNT(*) FROM tbl_sms_gateway_outbox WHERE status='failed') failed")->fetch(PDO::FETCH_ASSOC)?:[];
        $ui->assign('sms_center_rows',$rows);$ui->assign('sms_center_q',$q);$ui->assign('sms_center_owner',$owner);$ui->assign('sms_center_direction',$direction);$ui->assign('sms_center_total',$total);$ui->assign('sms_center_page',$page);$ui->assign('sms_center_pages',max(1,(int)ceil($total/$perPage)));$ui->assign('sms_center_summary',$summary);
        $ui->display('admin/logs/sms-center.tpl');break;

    case 'message':
        $q = _post('q') ?: _get('q');
        $keep = (int) _post('keep');
        if (!empty($keep)) {
            ORM::raw_execute("DELETE FROM tbl_message_logs WHERE UNIX_TIMESTAMP(sent_at) < UNIX_TIMESTAMP(DATE_SUB(NOW(), INTERVAL $keep DAY))");
            r2(getUrl('logs/message/'), 's', "Deleted logs older than $keep days");
        }

        $ownerFilter = _get('owner') ?: _post('owner');
        if (!in_array($ownerFilter, ['all', 'admin', 'reseller'], true)) $ownerFilter = 'all';
        $query = ORM::for_table('tbl_message_logs');
        if ($ownerFilter !== 'all') $query->where('source_type', $ownerFilter);
        if ($q !== null && $q !== '') {
            $query->whereRaw("message_type LIKE ? OR recipient LIKE ? OR message_content LIKE ? OR status LIKE ? OR error_message LIKE ?",
                ["%$q%", "%$q%", "%$q%", "%$q%", "%$q%"]);
        }
        $query->order_by_desc('sent_at');
        $d = Paginator::findMany($query, ['q' => $q, 'owner' => $ownerFilter]);
        $ui->assign('owner_filter', $ownerFilter);

        if ($d) {
            $ui->assign('d', $d);
        } else {
            $ui->assign('d', []);
        }

        $ui->assign('q', $q);
        $ui->display('admin/logs/message.tpl');
        break;

    default:
        r2(getUrl('logs/list/'), 's', '');
}
