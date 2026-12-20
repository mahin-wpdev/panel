<?php
/** JM Broadband public expired PPPoE captive portal. */
function jm_expired_portal_escape($value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8"); }

function jm_expired_portal_render(int $status, array $details = []): void {
    global $config;
    http_response_code($status);
    foreach ([
        "Content-Type: text/html; charset=UTF-8",
        "Cache-Control: no-store, no-cache, must-revalidate, max-age=0",
        "Pragma: no-cache", "X-Content-Type-Options: nosniff",
        "X-Frame-Options: DENY", "Referrer-Policy: no-referrer",
        "Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src data:"
    ] as $header) header($header);
    $company = jm_expired_portal_escape($config['CompanyName'] ?? 'JM Broadband');
    $name = jm_expired_portal_escape($details['name'] ?? 'Customer');
    $username = jm_expired_portal_escape($details['username'] ?? '');
    $package = jm_expired_portal_escape($details['package'] ?? 'Internet Package');
    $expiry = jm_expired_portal_escape($details['expiry'] ?? '');
    $amount = jm_expired_portal_escape($details['amount'] ?? '');
    $identified = !empty($details['identified']);
    $message = $identified
        ? 'Your internet package validity has ended. Please recharge through your usual JM Broadband payment channel or contact your reseller.'
        : 'Your internet access is restricted because the package has expired. Please contact JM Broadband support or your reseller.';
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="robots" content="noindex,nofollow"><title>Package Expired | '.$company.'</title><style>
    *{box-sizing:border-box}html,body{margin:0;min-height:100%;font-family:Inter,system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;color:#172033;background:#f3f6fb}body{display:flex;align-items:center;justify-content:center;padding:22px}.wrap{width:100%;max-width:470px}.brand{display:flex;align-items:center;gap:10px;margin:0 0 18px 4px;font-weight:800;color:#172033}.mark{width:38px;height:38px;border-radius:12px;background:#102b55;color:#fff;display:grid;place-items:center;font-size:18px}.card{background:#fff;border:1px solid #e5eaf2;border-radius:22px;padding:28px;box-shadow:0 18px 55px rgba(26,45,79,.09)}.alert{width:54px;height:54px;border-radius:17px;background:#fff1e9;color:#c45a1a;display:grid;place-items:center;font-size:27px;margin-bottom:18px}.eyebrow{font-size:11px;letter-spacing:1.4px;text-transform:uppercase;color:#b45b25;font-weight:800}.title{font-size:27px;line-height:1.16;margin:8px 0 10px;font-weight:850;letter-spacing:-.7px}.desc{font-size:14px;line-height:1.65;color:#667085;margin:0 0 22px}.details{border:1px solid #e9edf4;border-radius:14px;overflow:hidden;margin:0 0 20px}.item{display:flex;justify-content:space-between;gap:16px;padding:12px 14px;border-bottom:1px solid #edf0f5;font-size:13px}.item:last-child{border:0}.label{color:#7b8495}.value{font-weight:700;text-align:right;overflow-wrap:anywhere}.amount{color:#b45309}.note{background:#f7f9fc;border-radius:12px;padding:13px 14px;font-size:12px;line-height:1.6;color:#667085}.foot{text-align:center;color:#8992a2;font-size:11px;margin:16px 0 0}.pill{display:inline-block;background:#fff1e9;color:#a94d18;border-radius:999px;padding:6px 10px;font-size:11px;font-weight:800;margin-bottom:12px}@media(max-width:380px){.card{padding:22px}.title{font-size:24px}}
    </style></head><body><main class="wrap"><div class="brand"><span class="mark">JM</span><span>'.$company.'</span></div><section class="card"><div class="alert">!</div><div class="eyebrow">Internet service notice</div><h1 class="title">Your package has expired</h1><p class="desc">'.jm_expired_portal_escape($message).'</p>';
    if ($identified) {
        echo '<div class="pill">CONNECTION RESTRICTED</div><div class="details">';
        echo '<div class="item"><span class="label">Customer</span><span class="value">'.$name.'</span></div>';
        echo '<div class="item"><span class="label">Username</span><span class="value">'.$username.'</span></div>';
        echo '<div class="item"><span class="label">Package</span><span class="value">'.$package.'</span></div>';
        if ($expiry !== '') echo '<div class="item"><span class="label">Expired on</span><span class="value">'.$expiry.'</span></div>';
        if ($amount !== '') echo '<div class="item"><span class="label">Package price</span><span class="value amount">৳'.$amount.'</span></div>';
        echo '</div>';
    }
    echo '<div class="note">After your recharge is confirmed in the billing system, your normal internet service will be restored automatically. If you have already paid, please contact your reseller.</div></section><p class="foot">'.$company.' · Customer service portal</p></main></body></html>';
    exit;
}

function jm_expired_portal(): void {
    $remoteIp = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $ipLong = ip2long($remoteIp);
    $poolStart = ip2long('10.250.69.0');
    if ($ipLong === false || $poolStart === false || (($ipLong & 0xFFFFFF00) !== $poolStart)) jm_expired_portal_render(403);
    try {
        $router = ORM::for_table('tbl_routers')->where('name', 'Archer-C80')->where('enabled', '1')->find_one();
        if (!$router) jm_expired_portal_render(503);
        $client = Mikrotik::getClient($router['ip_address'], $router['username'], $router['password']);
        $request = new \PEAR2\Net\RouterOS\Request('/ppp/active/print');
        $request->setArgument('.proplist', 'name,service,address');
        $request->setQuery(\PEAR2\Net\RouterOS\Query::where('address', $remoteIp));
        $records = $client->sendSync($request)->getAllOfType(\PEAR2\Net\RouterOS\Response::TYPE_DATA);
        $pppoeName = '';
        foreach ($records as $record) {
            if ((string)$record->getProperty('address') === $remoteIp && (string)$record->getProperty('service') === 'pppoe') {
                $pppoeName = (string)$record->getProperty('name'); break;
            }
        }
        if ($pppoeName === '') jm_expired_portal_render(200);
        $customer = ORM::for_table('tbl_customers')->where('pppoe_username', $pppoeName)->find_one();
        if (!$customer) $customer = ORM::for_table('tbl_customers')->where('username', $pppoeName)->find_one();
        if (!$customer) jm_expired_portal_render(200);
        $recharge = ORM::for_table('tbl_user_recharges')->where('customer_id', $customer['id'])->where('status', 'off')->where_lte('expiration', date('Y-m-d'))->order_by_desc('expiration')->order_by_desc('id')->find_one();
        $package = $recharge ? (string)$recharge['namebp'] : 'Internet Package';
        $expiry = $recharge ? date('d M Y', strtotime((string)$recharge['expiration'])) : '';
        $amount = '';
        if ($recharge) {
            $plan = ORM::for_table('tbl_plans')->find_one((int)$recharge['plan_id']);
            if ($plan) $amount = number_format((float)$plan['price'], 2);
        }
        jm_expired_portal_render(200, [
            'identified'=>true, 'name'=>(string)$customer['fullname'],
            'username'=>(string)$customer['username'], 'package'=>$package,
            'expiry'=>$expiry, 'amount'=>$amount
        ]);
    } catch (Throwable $error) {
        error_log('JM expired portal: RouterOS/customer lookup failed ('.get_class($error).')');
        jm_expired_portal_render(200);
    }
}
