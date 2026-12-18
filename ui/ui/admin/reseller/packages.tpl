{include file="sections/header.tpl"}
<div class="box box-primary">
 <div class="box-header with-border"><h3 class="box-title"><i class="fa fa-cubes"></i> Reseller Package &amp; Pricing Controls</h3></div>
 <div class="box-body">
  <p class="text-muted">Admin controls package access, reseller customer price, package switching and expiry policy. Resellers cannot edit these values or commission rules. Unassigning a package disables future use but keeps its assignment history and existing customer subscriptions.</p>
  <form method="get" action="{Text::url('')}">
   <input type="hidden" name="_route" value="reseller/packages">
   <div class="row"><div class="col-md-5"><label>Select reseller</label><select class="form-control" name="reseller_id" required><option value="">Choose reseller</option>{foreach $package_resellers as $r}<option value="{$r['id']}" {if $package_selected_reseller_id==$r['id']}selected{/if}>{$r['name']|escape} ({$r['reseller_code']|escape}) — {$r['status']|escape}</option>{/foreach}</select></div><div class="col-md-2"><label>&nbsp;</label><button class="btn btn-primary btn-block" type="submit">Load Packages</button></div></div>
  </form>
 </div>
</div>
{if $package_selected_reseller}
<div class="box box-info">
 <div class="box-header with-border"><h3 class="box-title">{$package_selected_reseller['name']|escape} — Package assignments</h3></div>
 <form method="post" action="{Text::url('reseller/packages')}">
  <input type="hidden" name="csrf_token" value="{$csrf_token}"><input type="hidden" name="reseller_id" value="{$package_selected_reseller_id}">
  <div class="box-body table-responsive">
   <table class="table table-bordered table-striped">
    <thead><tr><th>Package</th><th>ISP base price</th><th>Reseller customer price (Admin)</th><th>Access</th><th>Package change</th><th>Customer expiry policy</th></tr></thead>
    <tbody>
    {foreach $package_rows as $p}
     <tr>
      <td><strong>{$p['name_plan']|escape}</strong><br><small>{$p['type']|escape} · {$p['validity']} {$p['validity_unit']|escape}{if !$p['enabled']} · <span class="text-danger">Globally disabled</span>{/if}</small></td>
      <td>{Lang::moneyFormat($p['price'])}</td>
      <td><input class="form-control input-sm" type="number" min="0" max="100000000" step="0.01" name="package_settings[{$p['id']}][customer_price]" value="{if $p['assignment_id']}{$p['customer_price']|escape}{else}{$p['price']|escape}{/if}" required></td>
      <td><input type="hidden" name="package_settings[{$p['id']}][assigned]" value="0"><label><input type="checkbox" name="package_settings[{$p['id']}][assigned]" value="1" {if $p['assignment_id'] && $p['assignment_status']}checked{/if} {if !$p['enabled']}disabled{/if}> Assigned</label>{if !$p['enabled']}<small class="text-danger">Enable package in Services first</small>{/if}</td>
      <td><input type="hidden" name="package_settings[{$p['id']}][allow_package_change]" value="0"><label><input type="checkbox" name="package_settings[{$p['id']}][allow_package_change]" value="1" {if !$p['assignment_id'] || $p['allow_package_change']}checked{/if}> Allow switch</label></td>
      <td><select class="form-control input-sm" name="package_settings[{$p['id']}][expiry_policy]"><option value="standard" {if !$p['assignment_id'] || $p['expiry_policy']=='standard'}selected{/if}>Standard system expiry</option><option value="block_early_change" {if $p['expiry_policy']=='block_early_change'}selected{/if}>Block switch until current expiry</option><option value="carry_forward" {if $p['expiry_policy']=='carry_forward'}selected{/if}>Carry remaining expiry forward</option></select></td>
     </tr>
    {foreachelse}<tr><td colspan="6" class="text-center text-muted">No packages are configured in the system.</td></tr>{/foreach}
    </tbody>
   </table>
  </div>
  <div class="box-footer"><button class="btn btn-success" type="submit"><i class="fa fa-save"></i> Save Admin Package Controls</button> <a class="btn btn-default" href="{Text::url('reseller/packages')}&amp;reseller_id={$package_selected_reseller_id}">Refresh</a></div>
 </form>
</div>
<div class="box box-default">
 <div class="box-header"><h3 class="box-title">Policy explanation</h3></div>
 <div class="box-body">
  <ul>
   <li><b>Standard:</b> existing PHPNuxBill expiry calculation remains unchanged.</li>
   <li><b>Block switch:</b> a reseller cannot change to a different package while the current package has remaining validity.</li>
   <li><b>Carry forward:</b> a different package starts after the current expiry, then adds the new package validity.</li>
   <li><b>Allow switch:</b> when disabled, only renewal of the same package is permitted; changing to another package is blocked.</li>
  </ul>
  <p class="text-muted">Admin-defined customer price is applied server-side. Commission/profit fields are neutralized and cannot be set by reseller requests.</p>
 </div>
</div>
{/if}
{include file="sections/footer.tpl"}
