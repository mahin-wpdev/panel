<?php

/**
 *  PHP Mikrotik Billing (https://github.com/hotspotbilling/phpnuxbill/)
 *  by the PHPNuxBill upstream contributors
 **/

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\SMTP;
use PEAR2\Net\RouterOS;

require $root_path . 'system/autoload/mail/Exception.php';
require $root_path . 'system/autoload/mail/PHPMailer.php';
require $root_path . 'system/autoload/mail/SMTP.php';

class Message
{

    public static function sendTelegram($txt, $chat_id = null, $topik = '')
    {
        global $config;
        run_hook('send_telegram', [$txt, $chat_id, $topik]); #HOOK
        if (!empty($config['telegram_bot'])) {
            if (empty($chat_id)) {
                $chat_id = $config['telegram_target_id'];
            }
            if (!empty($topik)) {
                $topik = "message_thread_id=$topik&";
            }
            return Http::getData('https://api.telegram.org/bot' . $config['telegram_bot'] . '/sendMessage?' . $topik . 'chat_id=' . $chat_id . '&text=' . urlencode($txt));
        }
    }


    public static function resolveReceivers(string $txt, array $context = []): string
    {
        if (!class_exists('ResellerNotificationTemplates')) require_once __DIR__ . '/ResellerNotificationTemplates.php';
        $resellerId = (($context['source_type'] ?? 'admin') === 'reseller' && !empty($context['reseller_id']))
            ? (int)$context['reseller_id'] : null;
        return ResellerNotificationTemplates::replaceReceiverPlaceholders($txt, $resellerId);
    }

    public static function customerOwnershipContext($customer): array
    {
        $resellerId = 0;
        if (is_array($customer) || $customer instanceof ArrayAccess) {
            $resellerId = (int)($customer['reseller_id'] ?? 0);
        } elseif (is_object($customer)) {
            $resellerId = (int)($customer->reseller_id ?? 0);
        }
        return $resellerId > 0
            ? ['source_type' => 'reseller', 'reseller_id' => $resellerId]
            : ['source_type' => 'admin'];
    }

    public static function findSmsGatewayDevice(string $sourceType = 'admin', ?int $resellerId = null)
    {
        if (!class_exists('ResellerSmsManagement')) require_once __DIR__ . '/ResellerSmsManagement.php';
        if (!ResellerSmsManagement::globalEnabled()) return null;
        $sourceType = $sourceType === 'reseller' ? 'reseller' : 'admin';
        if ($sourceType === 'admin') {
            return ORM::for_table('tbl_sms_gateway_devices')->where('is_enabled', 1)->where('owner_type', 'admin')->where_null('reseller_id')->order_by_desc('last_seen_at')->find_one();
        }
        if (!$resellerId || $resellerId < 1) return null;
        try {
            if (!class_exists('ResellerSettings')) require_once __DIR__ . '/ResellerSettings.php';
            ResellerSettings::assertAllowed($resellerId, 'sms_management');
            ResellerSettings::assertAllowed($resellerId, 'customer_notification');
        } catch (Throwable $e) { return null; }
        $permission=ResellerSmsManagement::config($resellerId);
        if (!empty($permission['allow_own_gateway'])) {
            $own=ORM::for_table('tbl_sms_gateway_devices')->where('is_enabled',1)->where('owner_type','reseller')->where('reseller_id',$resellerId)->order_by_desc('last_seen_at')->find_one();
            if($own)return $own;
        }
        if (!empty($permission['use_global_gateway']) && ResellerSmsManagement::globalResellerAccessEnabled()) {
            return ORM::for_table('tbl_sms_gateway_devices')->where('is_enabled',1)->where('owner_type','admin')->where_null('reseller_id')->order_by_desc('last_seen_at')->find_one();
        }
        return null;
    }

    public static function sendSMS($phone, $txt, array $context = [])
    {
        global $config;
        $sourceType = (($context['source_type'] ?? 'admin') === 'reseller') ? 'reseller' : 'admin';
        $resellerId = $sourceType === 'reseller' && !empty($context['reseller_id']) ? (int)$context['reseller_id'] : null;
        if (!class_exists('ResellerSmsManagement')) require_once __DIR__ . '/ResellerSmsManagement.php';
        if (!ResellerSmsManagement::globalEnabled()) {
            self::logMessage('SMS', (string)$phone, (string)$txt, 'Blocked', 'SMS gateway is globally disabled by Admin.', $sourceType, $resellerId);
            ResellerSmsManagement::audit('sms.send.blocked_global',$sourceType,$resellerId??0,$resellerId,['recipient'=>(string)$phone]);
            return false;
        }
        if ($resellerId) {
            try { if (!class_exists('ResellerSettings')) require_once __DIR__ . '/ResellerSettings.php'; ResellerSettings::assertAllowed($resellerId, 'customer_notification'); }
            catch (Throwable $e) { self::logMessage('SMS', (string)$phone, (string)$txt, 'Blocked', 'Reseller notification disabled: ' . $e->getMessage(), 'reseller', $resellerId); return ''; }
        }
        if($resellerId && strtolower(trim((string)($config['sms_url']??'')))!=='android-sim'){
            $smsPermission=ResellerSmsManagement::config($resellerId);
            if(empty($smsPermission['use_global_gateway']) || !ResellerSmsManagement::globalResellerAccessEnabled()){
                self::logMessage('SMS',(string)$phone,(string)$txt,'Blocked','Admin has not allowed this reseller to use the global SMS gateway.','reseller',$resellerId);
                ResellerSmsManagement::audit('sms.send.blocked_gateway_permission','reseller',$resellerId,$resellerId,['recipient'=>(string)$phone]);
                return false;
            }
        }
        if (empty($txt)) return "";
        $smsIdempotencyKey=trim((string)($context['idempotency_key']??''));
        if($smsIdempotencyKey!=='' && !empty($config['sms_url']) && strtolower(trim((string)($config['sms_url']??'')))!=='android-sim'){
            if(!preg_match('/^[A-Za-z0-9._:-]{8,128}$/D',$smsIdempotencyKey))throw new InvalidArgumentException('Invalid SMS idempotency key.');
            if(!ResellerSmsManagement::claimIdempotency($smsIdempotencyKey,Lang::phoneFormat($phone),(string)$txt)){
                ResellerSmsManagement::audit('sms.send.duplicate_suppressed',$sourceType,$resellerId??0,$resellerId,['recipient'=>(string)$phone]);
                return false;
            }
        }
        if (function_exists('jmapp_replace_placeholder')) $txt = jmapp_replace_placeholder($txt);
        if (!class_exists('ResellerNotificationTemplates')) require_once __DIR__ . '/ResellerNotificationTemplates.php';
        $txt = ResellerNotificationTemplates::replaceReceiverPlaceholders((string)$txt,$resellerId);
        run_hook('send_sms', [$phone, $txt]); #HOOK

        if (strtolower(trim((string) ($config['sms_url'] ?? ''))) === 'android-sim') {
            try {
                $idempotencyKey=trim((string)($context['idempotency_key']??''));
                if($idempotencyKey!==''){
                    if(!preg_match('/^[A-Za-z0-9._:-]{8,128}$/D',$idempotencyKey))throw new InvalidArgumentException('Invalid SMS idempotency key.');
                    $existing=ORM::for_table('tbl_sms_gateway_outbox')->where('idempotency_key',hash('sha256',$idempotencyKey))->find_one();
                    if($existing){
                        if((string)$existing['recipient']!==Lang::phoneFormat($phone)||(string)$existing['message_content']!==(string)$txt)throw new RuntimeException('SMS idempotency key was already used for a different message.');
                        return (string)$existing['id'];
                    }
                }
                $device = self::findSmsGatewayDevice($sourceType, $resellerId);
                if (!$device) throw new RuntimeException('No enabled SMS gateway device is available under the Admin permissions for this owner');

                $now=date('Y-m-d H:i:s');
                $outbox = ORM::for_table('tbl_sms_gateway_outbox')->create();
                // Outbox IDs are VARCHAR(64), not AUTO_INCREMENT. Assign an ID before saving.
                $outbox->id = bin2hex(random_bytes(16));
                $outbox->device_id = (string) $device['device_id'];
                $outbox->recipient = Lang::phoneFormat($phone);
                $outbox->message_content = $txt;
                $outbox->status = 'queued';
                $outbox->attempts = 0;
                $outbox->lease_until = null;
                $outbox->error_message = null;
                $outbox->created_at = $now;
                $outbox->updated_at = $now;
                $outbox->sent_at = null;
                $outbox->source_type = $sourceType;
                $outbox->reseller_id = $resellerId;
                $outbox->idempotency_key = $idempotencyKey!=='' ? hash('sha256',$idempotencyKey) : null;
                $outbox->save();
                $messageId=(string)$outbox->id;
                try {
                    $logId=self::logMessage('Android SIM SMS', $phone, $txt, 'Queued', 'Outbox ID: ' . $messageId, $sourceType, $resellerId);
                    if($logId){$link=ORM::for_table('tbl_sms_gateway_outbox')->where('id',$messageId)->find_one();if($link){$link->message_log_id=(int)$logId;$link->save();}}
                }
                catch (Throwable $logError) { error_log('[JM SMS Gateway] Queue log failed: ' . $logError->getMessage()); }
                ResellerSmsManagement::audit('sms.outbox.queued',$sourceType,$resellerId??0,$resellerId,['outbox_id'=>$messageId,'recipient'=>(string)$phone,'device_owner'=>(string)$device['owner_type']]);
                return $messageId;
            } catch (Throwable $e) {
                try { self::logMessage('Android SIM SMS', $phone, $txt, 'Error', $sourceType==='reseller'?'Gateway submission failed. Ask Admin to review the SMS audit log.':$e->getMessage(), $sourceType, $resellerId); }
                catch (Throwable $logError) { error_log('[JM SMS Gateway] Error log failed: ' . $logError->getMessage()); }
                ResellerSmsManagement::audit('sms.outbox.failed',$sourceType,$resellerId??0,$resellerId,['recipient'=>(string)$phone,'error'=>$e->getMessage()]);
                return false;
            }
        }

        if (!empty($config['sms_url'])) {
            if (strlen($config['sms_url']) > 4 && substr($config['sms_url'], 0, 4) != "http") {
                $isGsm=preg_match('/^[\x00-\x7F]*$/D',(string)$txt)===1;
                $singleLimit=$isGsm?160:70;$partLimit=$isGsm?153:67;
                if (mb_strlen($txt,'UTF-8') > $singleLimit) {
                    $parts=[];$length=mb_strlen($txt,'UTF-8');
                    for($offset=0;$offset<$length;$offset+=$partLimit)$parts[]=mb_substr($txt,$offset,$partLimit,'UTF-8');
                    $sendContext=$context;unset($sendContext['idempotency_key']);$allSent=true;
                    foreach ($parts as $part) {
                        try{$partResult=self::sendSMS($phone,$part,$sendContext);if($partResult===false)$allSent=false;self::logMessage('SMS',$phone,$part,$partResult===false?'Error':'Success',null,$sourceType,$resellerId);}
                        catch(Throwable $e){$allSent=false;self::logMessage('SMS',$phone,$part,'Error',$e->getMessage(),$sourceType,$resellerId);}
                    }
                    if($smsIdempotencyKey!=='')ResellerSmsManagement::finishIdempotency($smsIdempotencyKey,$allSent?'sent':'failed');
                    ResellerSmsManagement::audit($allSent?'sms.send.sent':'sms.send.failed',$sourceType,$resellerId??0,$resellerId,['recipient'=>(string)$phone,'gateway'=>'mikrotik','segments'=>count($parts)]);
                    return $allSent;
                } else {
                    try {
                        self::MikrotikSendSMS($config['sms_url'], $phone, $txt);
                        self::logMessage('MikroTikSMS', $phone, $txt, 'Success', null, $sourceType, $resellerId);
                        if($smsIdempotencyKey!=='')ResellerSmsManagement::finishIdempotency($smsIdempotencyKey,'sent');
                        ResellerSmsManagement::audit('sms.send.sent',$sourceType,$resellerId??0,$resellerId,['recipient'=>(string)$phone,'gateway'=>'mikrotik']);
                    } catch (Throwable $e) {
                        self::logMessage('MikroTikSMS', $phone, $txt, 'Error', $sourceType==='reseller'?'Gateway request failed. Ask Admin to review the SMS audit log.':$e->getMessage(), $sourceType, $resellerId);
                        if($smsIdempotencyKey!=='')ResellerSmsManagement::finishIdempotency($smsIdempotencyKey,'failed');
                        ResellerSmsManagement::audit('sms.send.failed',$sourceType,$resellerId??0,$resellerId,['recipient'=>(string)$phone,'gateway'=>'mikrotik','error'=>$e->getMessage()]);
                    }
                }
            } else {
                $smsurl = str_replace('[number]', urlencode($phone), $config['sms_url']);
                $smsurl = str_replace('[text]', urlencode($txt), $smsurl);
                try {
                    $response = Http::getData($smsurl);
                    self::logMessage('SMS HTTP Response', $phone, $txt, 'Success', $response, $sourceType, $resellerId);
                    if($smsIdempotencyKey!=='')ResellerSmsManagement::finishIdempotency($smsIdempotencyKey,'sent');
                    ResellerSmsManagement::audit('sms.send.sent',$sourceType,$resellerId??0,$resellerId,['recipient'=>(string)$phone,'gateway'=>'http']);
                    return $response;
                } catch (Throwable $e) {
                    self::logMessage('SMS HTTP Request', $phone, $txt, 'Error', $sourceType==='reseller'?'Gateway request failed. Ask Admin to review the SMS audit log.':$e->getMessage(), $sourceType, $resellerId);
                    if($smsIdempotencyKey!=='')ResellerSmsManagement::finishIdempotency($smsIdempotencyKey,'failed');
                    ResellerSmsManagement::audit('sms.send.failed',$sourceType,$resellerId??0,$resellerId,['recipient'=>(string)$phone,'gateway'=>'http','error'=>$e->getMessage()]);
                }
            }
        }
        return false;
    }
    public static function MikrotikSendSMS($router_name, $to, $message)
    {
        global $_app_stage, $client_m, $config;
        if ($_app_stage == 'demo') {
            return null;
        }
        if (!isset($client_m)) {
            $mikrotik = ORM::for_table('tbl_routers')->where('name', $router_name)->find_one();
            $iport = explode(":", $mikrotik['ip_address']);
            $client_m = new RouterOS\Client($iport[0], $mikrotik['username'], $mikrotik['password'], ($iport[1]) ? $iport[1] : null);
        }
        if (empty($config['mikrotik_sms_command'])) {
            $config['mikrotik_sms_command'] = "/tool sms send";
        }
        $smsRequest = new RouterOS\Request($config['mikrotik_sms_command']);
        $smsRequest
            ->setArgument('phone-number', $to)
            ->setArgument('message', $message);
        $client_m->sendSync($smsRequest);
    }

    public static function sendWhatsapp($phone, $txt, array $context = [])
    {
        global $config;
        $sourceType = (($context['source_type'] ?? 'admin') === 'reseller') ? 'reseller' : 'admin';
        $resellerId = $sourceType === 'reseller' && !empty($context['reseller_id']) ? (int)$context['reseller_id'] : null;
        if ($resellerId) {
            try { if (!class_exists('ResellerSettings')) require_once __DIR__ . '/ResellerSettings.php'; ResellerSettings::assertAllowed($resellerId, 'customer_notification'); }
            catch (Throwable $e) { self::logMessage('WhatsApp', (string)$phone, (string)$txt, 'Blocked', 'Reseller notification disabled: ' . $e->getMessage(), 'reseller', $resellerId); return ''; }
        }
        if (empty($txt)) return "";
        if (function_exists('jmapp_replace_placeholder')) $txt = jmapp_replace_placeholder($txt);
        if (!class_exists('ResellerNotificationTemplates')) require_once __DIR__ . '/ResellerNotificationTemplates.php';
        $txt = ResellerNotificationTemplates::replaceReceiverPlaceholders((string)$txt,$resellerId);
        run_hook('send_whatsapp', [$phone, $txt]); // HOOK

        $panelRoot = dirname(__DIR__, 2);
        $internalUrl = rtrim((string) getenv('WHATSAPP_INTERNAL_URL'), '/');
        $urlFile = $panelRoot . DIRECTORY_SEPARATOR . '.phpnuxbill-whatsapp-url';
        if ($internalUrl === '' && is_readable($urlFile)) $internalUrl = rtrim(trim((string) file_get_contents($urlFile)), '/');
        $secureDir = trim((string) getenv('JM_OLT_SECURE_DIR'));
        if ($secureDir === '') $secureDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'secure';
        $keyFile = rtrim($secureDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'whatsapp-api-key';
        $apiKey = is_readable($keyFile) ? trim((string) file_get_contents($keyFile)) : '';

        if ($internalUrl !== '' && $apiKey !== '' && function_exists('curl_init')) {
            $ch = curl_init($internalUrl . '/api/send-message');
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', 'X-API-Key: ' . $apiKey],
                CURLOPT_POSTFIELDS => json_encode(['to' => Lang::phoneFormat($phone), 'message' => $txt, 'source_type'=>$sourceType, 'reseller_id'=>$resellerId], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT => 20,
            ]);
            $response = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $error = curl_error($ch);
            curl_close($ch);
            $decoded = is_string($response) ? json_decode($response, true) : null;
            if ($error === '' && $status >= 200 && $status < 300 && is_array($decoded) && !empty($decoded['success'])) {
                self::logMessage('Bundled WhatsApp API', $phone, $txt, 'Success', (string) $response, $sourceType, $resellerId);
                return $response;
            }
            $reason = $error !== '' ? $error : (string) ($decoded['error'] ?? ('WhatsApp API HTTP ' . $status));
            self::logMessage('Bundled WhatsApp API', $phone, $txt, 'Error', $reason, $sourceType, $resellerId);
        }

        if (!empty($config['wa_url'])) {
            $waurl = trim((string) $config['wa_url']);
            $urlParts = parse_url($waurl);
            if ($apiKey === '' || !is_array($urlParts)
                || strtolower((string) ($urlParts['scheme'] ?? '')) !== 'https'
                || empty($urlParts['host']) || isset($urlParts['user']) || isset($urlParts['pass'])
                || isset($urlParts['query']) || isset($urlParts['fragment'])) {
                self::logMessage('WhatsApp HTTP Request', $phone, $txt, 'Error', 'Legacy WhatsApp endpoint must be HTTPS, have no query string, and use the configured admin API key.', $sourceType, $resellerId);
            } elseif (function_exists('curl_init')) {
                try {
                    $ch = curl_init($waurl);
                    curl_setopt_array($ch, [
                        CURLOPT_POST => true,
                        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', 'X-API-Key: ' . $apiKey],
                        CURLOPT_POSTFIELDS => json_encode(['to' => Lang::phoneFormat($phone), 'message' => $txt, 'source_type'=>$sourceType, 'reseller_id'=>$resellerId], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                        CURLOPT_RETURNTRANSFER => true,
                        CURLOPT_CONNECTTIMEOUT => 3,
                        CURLOPT_TIMEOUT => 20,
                    ]);
                    $response = curl_exec($ch);
                    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
                    $error = curl_error($ch);
                    curl_close($ch);
                    $body = trim((string) $response);
                    $decoded = json_decode($body, true);
                    $failedJson = is_array($decoded) && array_key_exists('success', $decoded) && empty($decoded['success']);
                    $failedText = $body === '' || str_contains(strtolower($body), 'service unavailable') || str_contains(strtolower($body), 'request failed');
                    if ($error !== '' || $status < 200 || $status >= 300 || $failedJson || $failedText) {
                        throw new RuntimeException($error !== '' ? $error : (string) ($decoded['error'] ?? ($body !== '' ? $body : 'WhatsApp gateway rejected the message')));
                    }
                    self::logMessage('WhatsApp HTTP Response', $phone, $txt, 'Success', $body, $sourceType, $resellerId);
                    return $body;
                } catch (Throwable $e) {
                    self::logMessage('WhatsApp HTTP Request', $phone, $txt, 'Error', $e->getMessage(), $sourceType, $resellerId);
                }
            }
        }
        return false;
    }

    public static function sendEmail($to, $subject, $body, $attachmentPath = null, array $context = [])
    {
        global $config, $PAGES_PATH, $debug_mail;
        if (($context['source_type'] ?? 'admin') === 'reseller' && !empty($context['reseller_id'])) {
            try {
                if (!class_exists('ResellerSettings')) require_once __DIR__ . '/ResellerSettings.php';
                ResellerSettings::assertAllowed((int)$context['reseller_id'], 'customer_notification');
            } catch (Throwable $e) {
                self::logMessage('Email', (string)$to, (string)$body, 'Blocked', 'Reseller notification disabled: ' . $e->getMessage(), 'reseller', (int)$context['reseller_id']);
                return '';
            }
        }
        if (empty($body)) {
            return "";
        }
        if (empty($to)) {
            return "";
        }
        run_hook('send_email', [$to, $subject, $body]); #HOOK
        if (empty($config['smtp_host'])) {
            $attr = "";
            if (!empty($config['mail_from'])) {
                $attr .= "From: " . $config['mail_from'] . "\r\n";
            }
            if (!empty($config['mail_reply_to'])) {
                $attr .= "Reply-To: " . $config['mail_reply_to'] . "\r\n";
            }
            mail($to, $subject, $body, $attr);
            self::logMessage('Email', $to, $body, 'Success');
        } else {
            $mail = new PHPMailer();
            $mail->isSMTP();
            if (isset($debug_mail) && $debug_mail == 'Dev') {
                $mail->SMTPDebug = SMTP::DEBUG_SERVER;
            }
            $mail->Host = $config['smtp_host'];
            $mail->SMTPAuth = true;
            $mail->Username = $config['smtp_user'];
            $mail->Password = $config['smtp_pass'];
            $mail->SMTPSecure = $config['smtp_ssltls'];
            $mail->Port = $config['smtp_port'];
            if (!empty($config['mail_from'])) {
                $mail->setFrom($config['mail_from']);
            }
            if (!empty($config['mail_reply_to'])) {
                $mail->addReplyTo($config['mail_reply_to']);
            }

            $mail->addAddress($to);
            $mail->Subject = $subject;
            // Attachments
            if (!empty($attachmentPath)) {
                $mail->addAttachment($attachmentPath);
            }

            if (!file_exists($PAGES_PATH . DIRECTORY_SEPARATOR . 'Email.html')) {
                if (!copy($PAGES_PATH . '_template' . DIRECTORY_SEPARATOR . 'Email.html', $PAGES_PATH . DIRECTORY_SEPARATOR . 'Email.html')) {
                    file_put_contents($PAGES_PATH . DIRECTORY_SEPARATOR . 'Email.html', Http::getData('https://raw.githubusercontent.com/hotspotbilling/phpnuxbill/master/pages_template/Email.html'));
                }
            }

            if (file_exists($PAGES_PATH . DIRECTORY_SEPARATOR . 'Email.html')) {
                $html = file_get_contents($PAGES_PATH . DIRECTORY_SEPARATOR . 'Email.html');
                $html = str_replace('[[Subject]]', $subject, $html);
                $html = str_replace('[[Company_Address]]', nl2br($config['address']), $html);
                $html = str_replace('[[Company_Name]]', nl2br($config['CompanyName']), $html);
                $html = str_replace('[[Body]]', nl2br($body), $html);
                $mail->isHTML(true);
                $mail->Body = $html;
                $mail->Body = $html;
            } else {
                $mail->isHTML(false);
                $mail->Body = $body;
            }
            if (!$mail->send()) {
                $errorMessage = Lang::T("Email not sent, Mailer Error: ") . $mail->ErrorInfo;
                self::logMessage('Email', $to, $body, 'Error', $errorMessage);
            } else {
                self::logMessage('Email', $to, $body, 'Success');
            }

            //<p style="font-family: Helvetica, sans-serif; font-size: 16px; font-weight: normal; margin: 0; margin-bottom: 16px;">
        }
    }

    public static function sendPackageNotification($customer, $package, $price, $message, $via)
    {
        global $ds, $config;
        if (empty($message)) {
            return "";
        }
        $msg = str_replace('[[name]]', $customer['fullname'], $message);
        $msg = str_replace('[[username]]', $customer['username'], $msg);
        $msg = str_replace('[[plan]]', $package, $msg);
        $msg = str_replace('[[package]]', $package, $msg);
        $msg = str_replace('[[price]]', Lang::moneyFormat($price), $msg);
        $msg = str_replace('[[reference]]', (string)($customer['username'] ?? ''), $msg);
        $msg = str_replace('[[balance]]', Lang::moneyFormat((float)($customer['balance'] ?? 0)), $msg);
        // Calculate bills and additional costs
        list($bills, $add_cost) = User::getBills($customer['id']);

        // Initialize note and total variables
        $note = "";
        $total = $price;

        // Add bills to the note if there are any additional costs
        if ($add_cost != 0) {
            foreach ($bills as $k => $v) {
                $note .= $k . " : " . Lang::moneyFormat($v) . "\n";
            }
            $total += $add_cost;
        }

        // Calculate tax
        $tax = 0;
        $tax_enable = isset($config['enable_tax']) ? $config['enable_tax'] : 'no';
        if ($tax_enable === 'yes') {
            $tax_rate_setting = isset($config['tax_rate']) ? $config['tax_rate'] : null;
            $custom_tax_rate = isset($config['custom_tax_rate']) ? (float) $config['custom_tax_rate'] : null;

            $tax_rate = ($tax_rate_setting === 'custom') ? $custom_tax_rate : $tax_rate_setting;
            $tax = Package::tax($price, $tax_rate);

            if ($tax != 0) {
                $note .= "Tax : " . Lang::moneyFormat($tax) . "\n";
                $total += $tax;
            }
        }

        // Add total to the note
        $note .= "Total : " . Lang::moneyFormat($total) . "\n";

        // Replace placeholders in the message
        $msg = str_replace('[[bills]]', $note, $msg);

        if ($ds) {
            $msg = str_replace('[[expired_date]]', Lang::dateAndTimeFormat($ds['expiration'], $ds['time']), $msg);
        } else {
            $msg = str_replace('[[expired_date]]', "", $msg);
        }

        if (strpos($msg, '[[payment_link]]') !== false) {
            // token only valid for 1 day, for security reason
            $token = User::generateToken($customer['id'], 1);
            if (!empty($token['token'])) {
                $tur = ORM::for_table('tbl_user_recharges')
                    ->where('customer_id', $customer['id'])
                    ->where('namebp', $package)
                    ->find_one();
                if ($tur) {
                    $url = '?_route=home&recharge=' . $tur['id'] . '&uid=' . urlencode($token['token']);
                    $msg = str_replace('[[payment_link]]', $url, $msg);
                }
            } else {
                $msg = str_replace('[[payment_link]]', '', $msg);
            }
        }


        if (!class_exists('ResellerNotificationTemplates')) require_once __DIR__ . '/ResellerNotificationTemplates.php';
        $ownerId = (int)($customer['reseller_id'] ?? 0);
        $msg = ResellerNotificationTemplates::replaceReceiverPlaceholders($msg, $ownerId > 0 ? $ownerId : null);

        if (
            !empty($customer['phonenumber']) && strlen($customer['phonenumber']) > 5
            && !empty($message) && in_array($via, ['sms', 'wa'])
        ) {
            if ($via == 'sms') {
                Message::sendSMS($customer['phonenumber'], $msg, self::customerOwnershipContext($customer));
            } else if ($via == 'email') {
                self::sendEmail($customer['email'], '[' . $config['CompanyName'] . '] ' . Lang::T("Internet Plan Reminder"), self::resolveReceivers($msg, self::customerOwnershipContext($customer)), null, self::customerOwnershipContext($customer));
            } else if ($via == 'wa') {
                Message::sendWhatsapp($customer['phonenumber'], $msg, self::customerOwnershipContext($customer));
            }
        }
        return "$via: $msg";
    }

    public static function sendBalanceNotification($cust, $target, $balance, $balance_now, $message, $via)
    {
        global $config;
        $msg = str_replace('[[name]]', $target['fullname'] . ' (' . $target['username'] . ')', $message);
        $msg = str_replace('[[current_balance]]', Lang::moneyFormat($balance_now), $msg);
        $msg = str_replace('[[balance]]', Lang::moneyFormat($balance), $msg);
        $phone = $cust['phonenumber'];
        if (
            !empty($phone) && strlen($phone) > 5
            && !empty($message) && in_array($via, ['sms', 'wa', 'email'])
        ) {
            if ($via == 'sms') {
                Message::sendSMS($phone, $msg, self::customerOwnershipContext($cust));
            } else if ($via == 'email') {
                self::sendEmail($cust['email'], '[' . $config['CompanyName'] . '] ' . Lang::T("Balance Notification"), self::resolveReceivers($msg, self::customerOwnershipContext($cust)), null, self::customerOwnershipContext($cust));
            } else if ($via == 'wa') {
                Message::sendWhatsapp($phone, $msg, self::customerOwnershipContext($cust));
            }
            self::addToInbox($cust['id'], Lang::T('Balance Notification'), self::resolveReceivers($msg, self::customerOwnershipContext($cust)));
        }
        return "$via: $msg";
    }

    public static function sendInvoice($cust, $trx)
    {
        global $config, $db_pass;
        $invoiceChannel = ResellerNotificationTemplates::preferredChannel((int)($cust['reseller_id']??0), 'invoice_paid');
        $textInvoice = $invoiceChannel ? Lang::getNotifText('invoice_paid',(int)($cust['reseller_id']??0),$invoiceChannel) : '';
        $textInvoice = str_replace('[[company_name]]', $config['CompanyName'], $textInvoice);
        $textInvoice = str_replace('[[address]]', $config['address'], $textInvoice);
        $textInvoice = str_replace('[[phone]]', $config['phone'], $textInvoice);
        $textInvoice = str_replace('[[invoice]]', $trx['invoice'], $textInvoice);
        $textInvoice = str_replace('[[date]]', Lang::dateAndTimeFormat($trx['recharged_on'], $trx['recharged_time']), $textInvoice);
        $textInvoice = str_replace('[[trx_date]]', Lang::dateAndTimeFormat($trx['recharged_on'], $trx['recharged_time']), $textInvoice);
        if (!empty($trx['note'])) {
            $textInvoice = str_replace('[[note]]', $trx['note'], $textInvoice);
        }
        $gc = explode("-", $trx['method']);
        $textInvoice = str_replace('[[payment_gateway]]', trim($gc[0]), $textInvoice);
        $textInvoice = str_replace('[[payment_channel]]', trim($gc[1]), $textInvoice);
        $textInvoice = str_replace('[[type]]', $trx['type'], $textInvoice);
        $textInvoice = str_replace('[[plan_name]]', $trx['plan_name'], $textInvoice);
        $textInvoice = str_replace('[[plan_price]]', Lang::moneyFormat($trx['price']), $textInvoice);
        $textInvoice = str_replace('[[name]]', $cust['fullname'], $textInvoice);
        $textInvoice = str_replace('[[note]]', $cust['note'], $textInvoice);
        $textInvoice = str_replace('[[user_name]]', $trx['username'], $textInvoice);
        $textInvoice = str_replace('[[user_password]]', $cust['password'], $textInvoice);
        $textInvoice = str_replace('[[username]]', $trx['username'], $textInvoice);
        $textInvoice = str_replace('[[password]]', $cust['password'], $textInvoice);
        $textInvoice = str_replace('[[expired_date]]', Lang::dateAndTimeFormat($trx['expiration'], $trx['time']), $textInvoice);
        $textInvoice = str_replace('[[footer]]', $config['note'], $textInvoice);

        $inv_url = "?_route=voucher/invoice/$trx[id]/" . md5($trx['id'] . $db_pass);
        $textInvoice = str_replace('[[invoice_link]]', $inv_url, $textInvoice);

        // Reuse the amounts captured on this transaction. Re-reading pending
        // bills or today's tax configuration would make an old invoice drift.
        $note = "";
        $total = (float)$trx['price'];
        $tax = round((float)($trx['tax_amount'] ?? 0), 2);
        if ($tax > 0) {
            $note .= "Tax : " . Lang::moneyFormat($tax) . "\n";
            $total += $tax;
        }

        // Add total to the note
        $note .= "Total : " . Lang::moneyFormat($total) . "\n";

        // Replace placeholders in the message
        $textInvoice = str_replace('[[bills]]', $note, $textInvoice);

        if ($invoiceChannel === 'sms' && $textInvoice !== '') {
            Message::sendSMS($cust['phonenumber'], $textInvoice, self::customerOwnershipContext($cust));
        } else if ($invoiceChannel === 'whatsapp' && $textInvoice !== '') {
            Message::sendWhatsapp($cust['phonenumber'], $textInvoice, self::customerOwnershipContext($cust));
        }
    }


    public static function addToInbox($to_customer_id, $subject, $body, $from = 'System')
    {
        $user = User::find($to_customer_id);
        try {
            $v = ORM::for_table('tbl_customers_inbox')->create();
            $v->from = $from;
            $v->customer_id = $to_customer_id;
            $v->subject = $subject;
            $v->date_created = date('Y-m-d H:i:s');
            $v->body = nl2br($body);
            $v->save();
            self::logMessage("Inbox", $user->username, $body, "Success");
        } catch (Throwable $e) {
            $errorMessage = Lang::T("Error adding message to inbox: " . $e->getMessage());
            self::logMessage('Inbox', $user->username, $body, 'Error', $errorMessage);
        }
    }

    public static function getMessageType($type, $message)
    {
        if (strpos($message, "<divider>") === false) {
            return $message;
        }
        $msgs = explode("<divider>", $message);
        if ($type == "PPPOE") {
            return $msgs[1];
        } else {
            return $msgs[0];
        }
    }

    public static function logMessage($messageType, $recipient, $messageContent, $status, $errorMessage = null, $sourceType = 'admin', $resellerId = null)
    {
        $log = ORM::for_table('tbl_message_logs')->create();
        $log->message_type = $messageType;
        $log->recipient = $recipient;
        $log->message_content = $messageContent;
        $log->status = $status;
        $log->error_message = $errorMessage;
        $log->source_type = $sourceType === 'reseller' ? 'reseller' : 'admin';
        $log->reseller_id = $sourceType === 'reseller' && $resellerId ? (int)$resellerId : null;
        $log->save();
        return (int)$log->id;
    }
}
