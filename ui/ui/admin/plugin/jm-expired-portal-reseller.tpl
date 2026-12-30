{include file="sections/header.tpl"}
<style>
{literal}
.ep-reseller{max-width:960px;margin:0 auto}.ep-reseller .box{border-radius:12px;overflow:hidden;box-shadow:0 5px 22px rgba(22,42,72,.06);border-top-width:3px}.ep-reseller .box-header{padding:16px 19px}.ep-reseller .box-body{padding:20px}.ep-reseller .intro{border:1px solid #dce8f7;background:linear-gradient(120deg,#f4f8ff,#fff);border-radius:12px;padding:17px 19px;margin-bottom:18px}.ep-reseller .intro h4{margin:0 0 6px;font-weight:800;color:#1d3557}.ep-reseller .intro p{margin:0;color:#687b95;line-height:1.6}.ep-reseller .form-group{margin-bottom:17px}.ep-reseller .help-block{font-size:12px;color:#7b899c}.ep-reseller textarea{resize:vertical;min-height:86px}.ep-reseller .savebar{display:flex;justify-content:flex-end;padding-top:16px;border-top:1px solid #edf1f6}.ep-reseller .hint{background:#f6f8fb;border-radius:10px;padding:13px 15px;color:#66768d;font-size:12px;line-height:1.6}@media(max-width:767px){.ep-reseller .box-body{padding:14px}.ep-reseller .savebar .btn{width:100%}}
{/literal}
</style>
<div class="ep-reseller">
 <div class="intro"><h4><i class="fa fa-life-ring"></i> Your customer expired-page settings</h4><p>These details are shown only to customers assigned to your reseller account. Your customers will never see Admin or another reseller's payment numbers or support contacts.</p><a class="btn btn-default btn-sm" href="{$portal_preview_url|escape}" target="_blank" rel="noopener"><i class="fa fa-eye"></i> Preview my customer page</a></div>
 <div class="row">
  <div class="col-md-7">
   <div class="box box-primary"><div class="box-header with-border"><h3 class="box-title"><i class="fa fa-address-card"></i> Your support information</h3></div><div class="box-body">
    <form method="post" action="{Text::url('plugin/jm_expired_portal_reseller')}">
     <input type="hidden" name="csrf_token" value="{$portal_csrf_token|escape}">
     <div class="form-group"><label>Support display name</label><input class="form-control" name="support_name" maxlength="80" value="{$portal_reseller_settings.support_name|escape}" placeholder="e.g. Your reseller name"><p class="help-block">Leave blank to show your reseller account name.</p></div>
     <div class="form-group"><label>Call support number</label><input class="form-control" name="support_phone" maxlength="30" value="{$portal_reseller_settings.support_phone|escape}" placeholder="+8801XXXXXXXXX"><p class="help-block">Leave blank to hide the call button.</p></div>
     <div class="form-group"><label>WhatsApp number</label><input class="form-control" name="whatsapp" maxlength="30" value="{$portal_reseller_settings.whatsapp|escape}" placeholder="8801XXXXXXXXX"><p class="help-block">Use international format. Leave blank to hide the call button.</p></div>
     <div class="form-group"><label>Support hours</label><input class="form-control" name="support_hours" maxlength="100" value="{$portal_reseller_settings.support_hours|escape}" placeholder="Enter your actual support hours"></div>
     <div class="form-group"><label>Payment instructions for your customers</label><textarea class="form-control" name="payment_note" maxlength="700" rows="5" placeholder="Your bKash/Nagad number, payment steps and transaction reference instructions">{$portal_reseller_settings.payment_note|escape}</textarea><p class="help-block">Only enter instructions for your own customers. Leave blank to hide this extra instruction.</p></div>
     <div class="form-group"><label>Your payment tutorial</label><textarea class="form-control" name="payment_tutorial" maxlength="1200" rows="6">{$portal_reseller_settings.payment_tutorial|escape}</textarea><p class="help-block">Shown only to your customers. No Admin fallback.</p></div>
     <div class="savebar"><button type="submit" class="btn btn-primary btn-lg"><i class="fa fa-save"></i> Save My Details</button></div>
    </form>
   </div></div>
  </div>
  <div class="col-md-5">
   <div class="box box-info"><div class="box-header with-border"><h3 class="box-title"><i class="fa fa-info-circle"></i> Portal rules</h3></div><div class="box-body">
    <div class="hint"><strong>Reseller:</strong> {$portal_reseller_name|escape}<br><br><strong>Global portal:</strong> {if $portal_global_settings.enabled eq '1'}<span class="text-success">Enabled</span>{else}<span class="text-danger">Disabled</span>{/if}<br><br>Admin controls the page heading, customer message, theme colour, data visibility and whether reseller overrides are allowed. You can only manage your own support and payment information.</div>
   </div></div>
   <div class="box box-default"><div class="box-header with-border"><h3 class="box-title">How overrides work</h3></div><div class="box-body"><p class="text-muted">Blank reseller fields remain blank (except the support display name, which uses your reseller account name). Admin contact details and other resellers' details are never used as a fallback. Your payment gateway numbers are read only from your own reseller gateway configuration.</p></div></div>
  </div>
 </div>
</div>
{include file="sections/footer.tpl"}
