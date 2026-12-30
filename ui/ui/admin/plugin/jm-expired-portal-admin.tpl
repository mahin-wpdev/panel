{include file="sections/header.tpl"}
<style>
{literal}
.ep-settings{max-width:1120px;margin:0 auto}.ep-settings .box{border-radius:12px;overflow:hidden;box-shadow:0 5px 22px rgba(22,42,72,.06);border-top-width:3px}.ep-settings .box-header{padding:16px 19px}.ep-settings .box-body{padding:20px}.ep-settings .intro{border:1px solid #dce8f7;background:linear-gradient(120deg,#f4f8ff,#fff);border-radius:12px;padding:17px 19px;margin-bottom:18px}.ep-settings .intro h4{margin:0 0 6px;font-weight:800;color:#1d3557}.ep-settings .intro p{margin:0;color:#687b95;line-height:1.6}.ep-settings .form-group{margin-bottom:17px}.ep-settings .control-label{color:#40536b}.ep-settings .help-block{font-size:12px;color:#7b899c}.ep-settings .toggle-row{display:flex;align-items:center;gap:10px;padding:10px 0;border-bottom:1px solid #edf1f6}.ep-settings .toggle-row:last-child{border:0}.ep-settings .toggle-row input{width:17px;height:17px}.ep-settings .toggle-row label{margin:0;font-weight:600}.ep-settings textarea{resize:vertical;min-height:86px}.ep-settings .savebar{display:flex;justify-content:flex-end;gap:10px;padding-top:16px;border-top:1px solid #edf1f6}.ep-settings .hint{background:#f6f8fb;border-radius:10px;padding:13px 15px;color:#66768d;font-size:12px;line-height:1.6}@media(max-width:767px){.ep-settings .box-body{padding:14px}.ep-settings .savebar .btn{width:100%}}
{/literal}
</style>
<div class="ep-settings">
 <div class="intro"><h4><i class="fa fa-hourglass-end"></i> JM Broadband Customer Recharge Portal</h4><p>Manage the expired page shown to Admin-owned customers. Reseller-owned customers see only their own reseller payment gateways and support details—Admin payment numbers are never used as a fallback.</p><a class="btn btn-default btn-sm" href="{$portal_preview_url|escape}" target="_blank" rel="noopener"><i class="fa fa-eye"></i> Preview customer page</a></div>
 <form method="post" action="{Text::url('plugin/jm_expired_portal_admin')}">
  <input type="hidden" name="csrf_token" value="{$portal_csrf_token|escape}">
  <div class="row">
   <div class="col-md-7">
    <div class="box box-primary"><div class="box-header with-border"><h3 class="box-title"><i class="fa fa-sliders"></i> Page content &amp; appearance</h3></div><div class="box-body">
     <div class="form-group"><label>Page heading</label><input class="form-control" name="title" maxlength="90" required value="{$portal_admin_settings.title|escape}"><p class="help-block">Short headline shown to the customer.</p></div>
     <div class="form-group"><label>Customer message</label><textarea class="form-control" name="message" maxlength="500" rows="3" required>{$portal_admin_settings.message|escape}</textarea><p class="help-block">Explain why the service is restricted and what the customer should do.</p></div>
     <div class="form-group"><label>Customer network (CIDR allowlist)</label><input class="form-control" name="allowed_cidr" maxlength="50" value="{$portal_admin_settings.allowed_cidr|escape}" required><p class="help-block">Only clients from this network can open the live customer portal. Keep the current customer network restriction; use the Admin-only preview to check the design from your laptop.</p></div>
     <div class="form-group"><label>Accent colour</label><input type="color" class="form-control" name="accent" value="{$portal_admin_settings.accent|escape}" style="max-width:100px;height:42px;padding:4px"></div>
     <div class="toggle-row"><input type="checkbox" id="ep-enabled" name="enabled" value="1" {if $portal_admin_settings.enabled eq '1'}checked{/if}><label for="ep-enabled">Enable expired portal</label></div>
    </div></div>
    <div class="box box-info"><div class="box-header with-border"><h3 class="box-title"><i class="fa fa-eye"></i> Customer information visibility</h3></div><div class="box-body">
     <div class="toggle-row"><input type="checkbox" id="ep-customer" name="show_customer" value="1" {if $portal_admin_settings.show_customer eq '1'}checked{/if}><label for="ep-customer">Show customer name and account username</label></div>
     <div class="toggle-row"><input type="checkbox" id="ep-package" name="show_package" value="1" {if $portal_admin_settings.show_package eq '1'}checked{/if}><label for="ep-package">Show internet package name</label></div>
     <div class="toggle-row"><input type="checkbox" id="ep-expiry" name="show_expiry" value="1" {if $portal_admin_settings.show_expiry eq '1'}checked{/if}><label for="ep-expiry">Show expiry date</label></div>
     <div class="toggle-row"><input type="checkbox" id="ep-amount" name="show_amount" value="1" {if $portal_admin_settings.show_amount eq '1'}checked{/if}><label for="ep-amount">Show package price</label></div>
    </div></div>
   </div>
   <div class="col-md-5">
    <div class="box box-success"><div class="box-header with-border"><h3 class="box-title"><i class="fa fa-headphones"></i> Admin customer support details</h3></div><div class="box-body">
     <div class="form-group"><label>Support display name</label><input class="form-control" name="support_name" maxlength="80" value="{$portal_admin_settings.support_name|escape}" placeholder="JM Broadband Support"></div>
     <div class="form-group"><label>Support phone</label><input class="form-control" name="support_phone" maxlength="30" value="{$portal_admin_settings.support_phone|escape}" placeholder="+8801XXXXXXXXX"></div>
     <div class="form-group"><label>WhatsApp number</label><input class="form-control" name="whatsapp" maxlength="30" value="{$portal_admin_settings.whatsapp|escape}" placeholder="8801XXXXXXXXX"><p class="help-block">Use international format, e.g. 8801XXXXXXXXX.</p></div>
     <div class="form-group"><label>Support hours</label><input class="form-control" name="support_hours" maxlength="100" value="{$portal_admin_settings.support_hours|escape}" placeholder="Enter your actual support hours"></div>
     <div class="form-group"><label>Payment instructions</label><textarea class="form-control" name="payment_note" maxlength="700" rows="5">{$portal_admin_settings.payment_note|escape}</textarea></div>
     <div class="form-group"><label>Admin payment tutorial</label><textarea class="form-control" name="payment_tutorial" maxlength="1200" rows="6">{$portal_admin_settings.payment_tutorial|escape}</textarea><p class="help-block">Shown only to customers without a reseller assignment. Reseller customers never see this tutorial.</p></div>
    </div></div>
    <div class="box box-warning"><div class="box-header with-border"><h3 class="box-title"><i class="fa fa-users"></i> Reseller control</h3></div><div class="box-body">
     <div class="toggle-row"><input type="checkbox" id="ep-reseller" name="allow_reseller_overrides" value="1" {if $portal_admin_settings.allow_reseller_overrides eq '1'}checked{/if}><label for="ep-reseller">Allow reseller-owned support details</label></div>
     <p class="help-block">When enabled, each reseller can manage their own support name, phone, WhatsApp, hours and tutorial. Payment receiver numbers are managed in that reseller's gateway settings. Blank reseller fields stay blank; Admin values are never substituted.</p>
    </div></div>
   </div>
  </div>
  <div class="savebar"><button type="submit" class="btn btn-primary btn-lg"><i class="fa fa-save"></i> Save Portal Settings</button></div>
 </form>
</div>
{include file="sections/footer.tpl"}
