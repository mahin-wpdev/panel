{include file="sections/header.tpl"}
<div class="box box-primary">
 <div class="box-header with-border"><h3 class="box-title">Two-Factor Policy — {$target_reseller['name']|escape}</h3></div>
 <div class="box-body">
  <p>Authenticator status: {if $two_factor_enabled}<span class="label label-success">Configured</span>{else}<span class="label label-default">Not configured</span>{/if}</p>
  <p>Current policy: <b>{$two_factor_policy|escape}</b></p>
  <form method="post" action="{Text::url('reseller/two-factor/')}{$target_reseller['id']}">
   <input type="hidden" name="csrf_token" value="{$csrf_token}">
   <div class="form-group"><label>Admin Policy</label><select class="form-control" name="policy_mode">
    <option value="optional" {if $two_factor_policy eq 'optional'}selected{/if}>Optional — reseller controls own 2FA</option>
    <option value="required" {if $two_factor_policy eq 'required'}selected{/if} {if !$two_factor_enabled}disabled{/if}>Required — force 2FA at login (must be configured first)</option>
    <option value="disabled" {if $two_factor_policy eq 'disabled'}selected{/if}>Disabled — force 2FA off and remove authenticator</option>
   </select></div>
   <button class="btn btn-primary">Save Policy</button>
   <a class="btn btn-default" href="{Text::url('reseller/resellers')}">Back</a>
  </form>
 </div>
</div>
{include file="sections/footer.tpl"}
