{include file="sections/header.tpl"}
<div class="box box-primary">
 <div class="box-header with-border"><h3 class="box-title"><i class="fa fa-sliders"></i> Settings Permissions — {$target_reseller['name']|escape}</h3><div class="box-tools"><a class="btn btn-default btn-xs" href="{Text::url('reseller/resellers')}">Back to Resellers</a></div></div>
 <div class="box-body">
  <p class="text-muted">Choose whether each section follows the global default or has a reseller-specific rule. Global defaults are managed in Settings → Reseller Defaults &amp; Permissions.</p>
  <form method="post" action="{Text::url('reseller/settings-policy/')}{$target_reseller['id']}">
   <input type="hidden" name="csrf_token" value="{$csrf_token}">
   <div class="table-responsive"><table class="table table-bordered table-striped">
    <thead><tr><th>Section</th><th>Global default</th><th>This reseller</th><th>Effective access</th></tr></thead><tbody>
    {foreach $settings_sections as $key=>$label}
     <tr><td><b>{$label|escape}</b></td><td>{if $global_settings_policies[$key] eq 'enabled'}Enabled{elseif $global_settings_policies[$key] eq 'read_only'}Read only{else}Disabled{/if}</td><td style="max-width:250px"><select class="form-control" name="settings_policy[{$key|escape}]"><option value="inherit" {if $settings_overrides[$key] eq 'inherit'}selected{/if}>Use global default</option><option value="enabled" {if $settings_overrides[$key] eq 'enabled'}selected{/if}>Enabled — view and edit</option><option value="read_only" {if $settings_overrides[$key] eq 'read_only'}selected{/if}>Read only — view only</option><option value="disabled" {if $settings_overrides[$key] eq 'disabled'}selected{/if}>Disabled — hidden and blocked</option></select></td><td>{if $settings_policies[$key] eq 'enabled'}<span class="label label-success">Enabled</span>{elseif $settings_policies[$key] eq 'read_only'}<span class="label label-warning">Read only</span>{else}<span class="label label-default">Disabled</span>{/if}</td></tr>
    {/foreach}
    </tbody></table></div>
   <button class="btn btn-primary" type="submit"><i class="fa fa-save"></i> Save Reseller Permissions</button>
  </form>
 </div>
</div>
{include file="sections/footer.tpl"}
