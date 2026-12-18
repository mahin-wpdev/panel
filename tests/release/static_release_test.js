/* Release invariants; read-only and safe to run against a checkout. */
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../..');
const read = (relative) => fs.readFileSync(path.join(root, relative), 'utf8');
const files = execFileSync('git', ['ls-files', '-z'], { cwd: root })
  .toString('utf8').split('\0').filter(Boolean);
const installer = ['index.php', 'step2.php', 'step3.php',
  'step4.php', 'step5.php', 'update.php'];
for (const name of installer) {
  const source = read('install/' + name);
  assert.match(source.slice(0, 150), /require_once __DIR__ .*_release_guard\.php/,
    name + ' must have the first-line installer guard');
}
const guard = read('install/_release_guard.php');
assert.match(guard, /dirname\(__DIR__\)/);
assert.match(guard, /dirname\(__DIR__, 2\)/);
assert.match(guard, /is_file\(/);
assert.match(guard, /http_response_code\(404\)/);
assert.match(read('install/step4.php'), /file_get_contents\('radius\.sql'\)/,
  'legacy destructive installer must remain guarded until redesigned');
assert(!files.some(f => /(?:^|\/)autorecharge\/.*\.log$/i.test(f)),
  'payment/SMS logs must not be tracked');
assert(!files.includes('radius_backup.php'),
  'unprotected legacy RADIUS endpoint must not ship');
assert(!files.includes('system/plugin/jm_cache_status.php'),
  'deprecated JM Cache Status plugin must not ship');
assert(!files.includes('system/plugin/ui/jm_cache_status.tpl'),
  'deprecated JM Cache Status template must not ship');
assert(!files.some(f => /(?:lancache|jm-cache-status)/i.test(f)),
  'deprecated LanCache/JM cache infrastructure files must not ship');
assert.doesNotMatch(read('docker-compose.yml'), /lancache|jm-cache-status/i,
  'release compose stack must not reintroduce the removed cache service');
assert.match(read('.gitignore'), /autorecharge\/\*\.log/);
const nginx = read('deploy/security/nginx-panel-deny.conf');
assert.match(nginx, /\/panel\/install\//);
assert.match(nginx, /\blocation\b[\s\S]*log\|sql/);
assert.match(read('system/autoload/OltManager.php'), /Press any key to continue/);
assert.match(read('system/autoload/OltOnuRemoval.php'), /Press any key to continue/);
for (const relative of [
  'system/autoload/OltManager.php',
  'system/controllers/onus.php',
  'system/mobile/admin-onus.php',
  'system/olt_sync_cron.php',
]) {
  assert.doesNotMatch(read(relative), /\/www\/wwwroot\/27\.147\.201\.165/,
    relative + ' must resolve OLT paths from the active installation');
}
const oltMigration = read('database/migrations/2026092701_olt_onu.sql');
for (const table of ['tbl_olts','tbl_olt_pon_ports','tbl_onus','tbl_olt_sync_logs',
  'tbl_onu_status_logs','tbl_onu_power_logs']) {
  assert.match(oltMigration, new RegExp('CREATE TABLE IF NOT EXISTS\\s+' + table, 'i'),
    table + ' must be created on a clean install');
}
assert.match(read('database/migrations/manifest.txt'),
  /2026092701\|database\/migrations\/2026092701_olt_onu\.sql/);
assert.match(read('database/migrations/manifest.txt'),
  /2026092702\|database\/migrations\/2026092702_customer_approval_status\.sql/);
assert.match(read('database/migrations/manifest.txt'),
  /2026101301\|database\/migrations\/2026101301_profit_events\.sql/);
assert.match(read('database/migrations/manifest.txt'),
  /2026101401\|database\/migrations\/2026101401_password_hashes\.sql/);
assert.match(read('database/migrations/manifest.txt'),
  /2026101402\|database\/migrations\/2026101402_transaction_tax\.sql/);
assert.match(read('database/migrations/manifest.txt'),
  /2026101403\|database\/migrations\/2026101403_transaction_reseller_owner\.sql/);
assert.match(read('database/migrations/manifest.txt'),
  /2026101404\|database\/migrations\/2026101404_recharge_provisioning_outbox\.sql/);
assert.match(read('database/migrations/2026101403_transaction_reseller_owner.sql'), /owner_snapshot_saved=1/,
  'legacy ownership migration must be repeat-safe, including customers with no reseller snapshot');
const installSql = read('install/phpnuxbill.sql');
const transactionSchema = installSql.match(/CREATE TABLE `tbl_transactions` \(([\s\S]*?)\n\) ENGINE=/)?.[1] || '';
const gatewaySchema = installSql.match(/CREATE TABLE `tbl_payment_gateway` \(([\s\S]*?)\n\) ENGINE=/)?.[1] || '';
assert.match(transactionSchema, /`owner_reseller_id` int unsigned NOT NULL DEFAULT '0'/,
  'fresh installs must include the transaction-time reseller owner');
assert.match(transactionSchema, /`owner_snapshot_saved` tinyint\(1\) NOT NULL DEFAULT '0'/,
  'fresh installs must include the ownership snapshot marker');
assert.match(transactionSchema, /`recharge_operation_key` char\(32\)/,
  'fresh installs must preserve recharge outbox idempotency keys');
assert.match(installSql, /CREATE TABLE `tbl_recharge_provisioning_outbox`/,
  'fresh installs must include the durable recharge provisioning outbox');
assert.doesNotMatch(gatewaySchema, /owner_reseller_id|owner_snapshot_saved/,
  'transaction ownership fields must not be added to payment-gateway rows');
assert.match(read('system/autoload/ResellerAccounting.php'), /owner_reseller_id/,
  'reseller sales history must use the transaction-time ownership snapshot');
assert.match(read('system/autoload/ResellerAccounting.php'), /t\.type IN \('Hotspot','PPPOE'\)/,
  'wallet balance loads must not count as package sales');
assert.match(read('system/autoload/ProfitSummary.php'), /t\.owner_reseller_id=0/,
  'legacy direct profit must use the transaction-time owner snapshot');
assert.match(read('system/mobile/panel-app.php'), /t\.owner_reseller_id=\?/,
  'mobile reseller sales must retain transaction-time customer ownership');
assert.match(read('system/controllers/reseller.php'), /where\('owner_reseller_id',\$profile\['id'\]\)->order_by_desc\('id'\)->limit\(20\)/,
  'reseller customer history must not expose transactions owned by another reseller');
assert.match(read('system/autoload/Balance.php'), /SELECT GET_LOCK\(\?, 0\)/,
  'wallet debits must serialize per customer');
assert.match(read('system/autoload/Balance.php'), /balance>=\?/,
  'wallet debits must be conditional on sufficient balance');
assert.match(read('system/autoload/Package.php'), /existingExpiry > time\(\)/,
  'an expired plan must not extend from an old expiry date');
assert.match(read('system/autoload/Package.php'), /GET_LOCK\(\?, 0\)/,
  'all recharge channels must share the same customer lock');
assert.match(read('system/cron.php'), /\$u->status = 'off';[\s\S]{1,240}Message::sendPackageNotification/,
  'expiration state must persist before optional notice delivery');
assert.match(read('system/autoload/Package.php'), /tax_amount = round\(max\(0, \(float\)\$taxAmount\), 2\)/,
  'tax must be stored separately from reseller revenue');
assert.match(read('system/autoload/Package.php'), /Lang::moneyFormat\(\(float\)\$in\['price'\] \+ \$taxAmount\)/,
  'printed recharge receipts must show tax in the billed total');
assert.match(read('system/controllers/home.php'), /REQUEST_METHOD.*POST[\s\S]{0,120}Csrf::check/,
  'auto-renewal preference changes must be POST-only and CSRF-protected');
const approvalMigration = read('database/migrations/2026092702_customer_approval_status.sql');
assert.match(approvalMigration, /LOWER\(TRIM\(approval_status\)\)/);
assert.match(approvalMigration, /ENUM\('pending','approved','rejected'\)/);
assert.match(read('system/controllers/onus.php'),
  /TRIM\(c\.approval_status\).*approved/,
  'ONU customer assignment must tolerate legacy approval-status whitespace');
const notificationsDefault = read('system/uploads/notifications.default.json');
assert.doesNotThrow(() => JSON.parse(notificationsDefault),
  'default notification template must be valid JSON');
assert.match(read('Dockerfile'),
  /COPY system\/uploads\/notifications\.default\.json \/usr\/local\/share\/jm-panel\/notifications\.default\.json/);
assert.match(read('infrastructure/panel/entrypoint.sh'),
  /notifications_default=\/var\/www\/html\/system\/uploads\/notifications\.default\.json/);
assert.match(read('docker-compose.yml'), /notifications\.default\.json/);
assert.match(read('init.php'), /http_response_code\(500\)[\s\S]*exit\(1\)/,
  'missing notification defaults must fail health checks and CLI cron');
const cronSource = read('system/cron.php');
assert.match(cronSource, /No active routers found[\s\S]*cron_last_run\.txt/,
  'fresh installs without a router must still update the cron health marker');
assert.match(cronSource, /file_put_contents\(\$timestampFile, time\(\)\) === false/,
  'cron marker writes must fail closed');
const cronWorker = read('infrastructure/cron/worker.sh');
assert.match(cronWorker, /cd "\$dir"/,
  'cron tasks must run from their own directory for relative includes');
assert.match(cronWorker, /Critical cron task failed: system\/cron\.php/);
assert.match(cronWorker, /rm -f \/tmp\/jm-cron-heartbeat/);
assert.match(read('docker-compose.yml'), /cron_last_run\.txt/,
  'cron health must require a real application cron marker');
const panelEntrypoint = read('infrastructure/panel/entrypoint.sh');
assert.match(panelEntrypoint, /olt-encryption\.key/);
assert.match(panelEntrypoint, /head -c 32 \/dev\/urandom/);
assert.match(panelEntrypoint, /refusing to replace an existing key/);
const autorecharge = read('autorecharge/autorecharge.php');
assert.doesNotMatch(autorecharge, /\$_GET\s*\[\s*['"]secret['"]\s*\]|\$data\s*\[\s*['"]secret['"]\s*\]/,
  'webhook secrets must not be accepted in URLs or request bodies');
assert.match(autorecharge, /5\s*\*\s*1024\s*\*\s*1024/,
  'auto-recharge logs must rotate at a bounded size');
assert.match(autorecharge, /function autorecharge_response_code/);
const planCandidateBlock = autorecharge.slice(
  autorecharge.indexOf('function autorecharge_find_plan_candidates'),
  autorecharge.indexOf('function autorecharge_router')
);
assert.match(planCandidateBlock, /if \(!empty\(\$customer->reseller_id\)\)[\s\S]*return \$plans;[\s\S]*\$query = ORM::for_table\('tbl_plans'\)/,
  'reseller payments must never fall through to a mismatched global plan price');
const packageSource = read('system/autoload/Package.php');
assert.match(packageSource, /private static function provisionCustomer[\s\S]*throw new RuntimeException\('Package provisioning failed:/,
  'a failed device provisioning operation must stop the recharge before recording it');
assert.equal((packageSource.match(/self::provisionCustomer\(\$c, \$p, \$router_name, \$_app_stage, \$date_exp \. ' ' \. \$time\)/g) || []).length, 2,
  'both new and renewal recharge paths must provision with the calculated expiry');
const resellerController = read('system/controllers/reseller.php');
assert.match(resellerController, /\$isNewProfile=!\$record/);
assert.match(resellerController, /if\(\$isNewProfile\)\{[\s\S]*tbl_reseller_packages/,
  'editing a reseller profile must preserve existing package-level pricing and profit rules');
assert.match(autorecharge, /LOWER\(pppoe_username\)/,
  'auto-recharge references must match PPPoE usernames too');
assert.match(autorecharge, /SAFE_RETRY:/,
  'only marked preflight failures may be retried with the same TrxID');
assert.match(autorecharge, /jtex_payment_reserve\(\$trxid, 'panel'\)/,
  'Panel bKash recharge must preserve the shared JTEX payment claim');
for (const webhook of ['bkash.php', 'bkash_merchant.php', 'nogod.php']) {
  if (files.includes('autorecharge/' + webhook)) {
    assert.match(read('autorecharge/' + webhook), /autorecharge_require_webhook_secret\(/,
      webhook + ' must fail closed behind the configured webhook secret');
  }
}
assert(!files.includes('autorecharge/nogod.php'),
  'the retired legacy Nagad webhook must remain absent; Nagad payments use the authenticated app API');
const receiptMigration = read('autorecharge/migration.sql');
assert.match(receiptMigration, /CREATE TABLE IF NOT EXISTS\s+`tbl_autorecharge_receipts`/i);
assert.match(receiptMigration, /UNIQUE KEY[\s\S]*gateway[\s\S]*trxid/i,
  'receipt ledger must enforce gateway + transaction id idempotency');
const peakCollector = read('system/mobile/collect-radius-peaks.php');
assert.match(peakCollector, /PHP_SAPI\s*!==\s*'cli'/);
assert.match(peakCollector, /GET_LOCK\('jm_radius_speed_peaks'/);
assert.match(peakCollector, /\$_SERVER\['SERVER_PORT'\]\s*\?\?=/);
assert.match(read('mobile-api.php'), /\['server_peak'\]/);
assert.match(read('mobile-api.php'), /jm_live_snapshot_cached\(\$db,\$session\)/,
  'live traffic must retain the production per-customer rate-limit cache');
assert.match(read('system/mobile/live-traffic.php'), /function jm_live_snapshot_cached\(/);
assert.match(read('system/mobile/live-traffic.php'), /flock\(\$file, LOCK_EX \| LOCK_NB\)/);
assert.match(read('system/mobile/customer-dashboard.php'), /'traffic_peak'\s*=>/);
assert.match(read('system/mobile/panel-app.php'), /'traffic_peak'\s*=>/);
assert.match(read('system/mobile/traffic-peaks-migration.sql'), /CREATE TABLE IF NOT EXISTS tbl_mobile_radius_speed_peaks/);
for (const entrypoint of ['index.php', 'update.php']) {
  const source = read(entrypoint);
  const start = source.indexOf('session_start();');
  const cookie = source.indexOf('session_set_cookie_params([');
  assert(cookie >= 0 && cookie < start, entrypoint + ' must harden PHP session cookies before session_start');
  assert.match(source, /'httponly'\s*=>\s*true/);
  assert.match(source, /'samesite'\s*=>\s*'Lax'/);
  assert.match(source, /ini_set\('session\.use_strict_mode',\s*'1'\)/);
  assert.match(source, /ini_set\('session\.use_only_cookies',\s*'1'\)/);
}
const setup = read('system/controllers/setup.php');
assert.match(setup, /in_array\(\$publicScheme, \['http', 'https'\], true\)/);
assert.match(setup, /ctype_digit\(\$publicPort\)/);
assert.match(setup, /FILTER_VALIDATE_IP/);
assert.match(setup, /JSON_THROW_ON_ERROR/);
assert.match(setup, /\.tmp\.['"]?\s*\.\s*bin2hex\(random_bytes\(4\)\)/);
const whatsappController = read('system/controllers/whatsapp.php');
assert.match(whatsappController, /\(\(\$result\['json'\]\['success'\] \?\? false\) === true\)/);
assert.match(packageSource, /\$priceOverride = null, \?string \$operationKey = null/);
assert.ok(packageSource.includes("$p['price'] = $priceOverride"));
assert.ok(packageSource.includes("$t->price = $priceOverride + $add_cost"));
assert.match(autorecharge, /'SmsForwarder',[\s\S]*\(float\)\$found\['package_price'\]/,
  'auto-recharge must store and account using the matched reseller selling price');
assert.ok(read('system/mobile/admin-recharge.php').includes("t.note LIKE CONCAT('%JM_APP_REQUEST_KEY=',?,'%')"),
  'mobile retry recovery must find only its own recharge request marker');
assert.match(read('system/autoload/Message.php'), /\$trx\['tax_amount'\]/,
  'invoice notifications must use the transaction tax snapshot');
assert.match(read('system/controllers/plan.php'), /getAttribute\("Invoice", \$id_customer\)/,
  'admin balance recharge must charge the same postpaid invoice amount that Package records');
assert.match(read('system/controllers/order.php'), /getAttribute\("Invoice", \$id_customer\)/,
  'customer wallet recharge must charge the same postpaid invoice amount that Package records');
assert.match(resellerController, /in_array\(\$operation,\['assign','unassign'\],true\)/,
  'bulk ownership must reject unknown operations instead of assigning arbitrary reseller IDs');
const smsApi = read('sms-gateway-api.php');
assert.match(smsApi, /HTTP_X_INSTALLATION_ID/);
assert.match(smsApi, /DEVICE_MISMATCH/);
assert.match(smsApi, /device_owner_label/);
assert.match(smsApi, /owner_type/);
const messageSource = read('system/autoload/Message.php');
assert.ok(messageSource.includes("if ($sourceType === 'admin')") && messageSource.includes("where('owner_type', 'admin')->where_null('reseller_id')"),
  'Admin SMS delivery must select only Admin-owned gateway devices');
assert.ok(messageSource.includes("where('owner_type','reseller')->where('reseller_id',$resellerId)"),
  'reseller SMS delivery must select only that reseller’s own gateway devices');
assert.ok(messageSource.includes('globalResellerAccessEnabled()') && messageSource.includes("where('owner_type','admin')->where_null('reseller_id')"),
  'reseller global-gateway fallback must be explicitly Admin-owned and permission-gated');
assert.match(messageSource, /customerOwnershipContext/);
assert.match(messageSource, /No enabled SMS gateway device is available under the Admin permissions for this owner/);
const smsIngest = read('system/mobile/sms-payment-ingest.php');
assert.match(smsIngest, /creditTopupByResellerReference\(\$method, \$walletPayment, \$message, \$resellerId\)/);
assert.match(smsIngest, /processCustomerPayment\(\$reseller, \$method, \$walletPayment, \$message\)/);
assert.match(read('system/controllers/settings.php'), /save_sms_device_owners/);
assert.match(read('ui/ui/admin/settings/sms-gateway.tpl'), /sms_device_owner/);
assert.match(read('ui/ui/admin/settings/sms-gateway.tpl'), /rotate_sms_device_credential/);
assert.doesNotMatch(read('ui/ui/admin/settings/app.tpl'), /Android SMS Gateway Device Credentials|sms_device_owner/);
assert.match(read('ui/ui/admin/reseller/settings.tpl'), /My SMS Gateway Devices &amp; Credentials/);
assert.match(read('system/updates.json'), /installation_id CHAR\(36\)/);
assert.match(read('database/migrations/20261217_sms_gateway_tables.sql'), /owner_type ENUM\('admin','reseller'\)/);
assert.match(read('system/autoload/OltManager.php'), /cdataConnect/);
assert.match(read('database/migrations/20261218_mobile_payment_receipts.sql'), /UNIQUE KEY uq_mobile_payment_receipt_method_trxid/);
assert.match(read('system/updates.json'), /tbl_mobile_payment_receipts/);
assert.match(read('database/migrations/20261218_sms_gateway_payment_audit.sql'), /CREATE TABLE IF NOT EXISTS tbl_sms_gateway_payment_audit/);
assert.match(read('system/updates.json'), /payment_status ENUM/);
const profitSource = read('system/autoload/ResellerProfit.php');
assert.match(profitSource, /if \(\$resellerId > 0\)[\s\S]*?reseller_income,status,effective_on[\s\S]*?\$amount, 0, 'direct', 0, 0, 0, 0/,
  'reseller package recharge events must have zero reseller commission');
assert.match(read('system/autoload/ResellerWallet.php'), /Admin-set reseller customer price is authoritative/);
assert.match(read('system/autoload/ResellerExpiryExtension.php'), /tbl_reseller_expiry_extension_operations/);
assert.match(read('system/autoload/ResellerExpiryExtension.php'), /Customer Wallet/);
assert.match(read('system/autoload/ResellerCustomerWallet.php'), /GET_LOCK/);
assert.match(read('system/autoload/ResellerNotificationTemplates.php'), /replaceReceiverPlaceholders/);
assert.match(read('sms-gateway-api.php'), /status='manual_review'/);
assert.doesNotMatch(read('sms-gateway-api.php'), /attempts<5/);
assert.match(read('system/mobile/sms-payment-ingest.php'), /jm_sms_process_pending_inbox/);
assert.match(read('system/updates.json'), /tbl_reseller_expiry_extension_operations/);
assert.match(read('system/updates.json'), /ENUM\('pending','unverified','credited','failed','duplicate'\)/);
assert.ok(!fs.existsSync(path.join(root, 'autorecharge/admin-wallet.php')));
assert.ok(!fs.existsSync(path.join(root, 'autorecharge/reseller-wallet.php')));
assert.ok(!fs.existsSync(path.join(root, 'autorecharge/bkash.php')));
assert.ok(!fs.existsSync(path.join(root, 'autorecharge/bkash_merchant.php')));
assert.doesNotMatch(read('ui/ui/admin/reseller/wallet.tpl'), /SMS Forwarder webhook/);
assert.doesNotMatch(read('ui/ui/admin/reseller/wallets.tpl'), /Separate Admin Wallet Webhook Tokens/);
assert.doesNotMatch(read('autorecharge/autorecharge.php'), /autorecharge_require_webhook_secret|HTTP_X_WEBHOOK_SECRET/);
assert.match(read('system/autoload/ResellerWallet.php'), /tbl_reseller_wallet_payment_events/);
console.log('PASS: reseller top-up-only bonus, Admin package pricing, prorata expiry, balanced wallets, owner templates, Android pending/retry queue, disabled legacy webhook endpoints, payments, security and existing mobile invariants');
