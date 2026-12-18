{include file="sections/header.tpl"}
<div class="box box-primary">
 <div class="box-header with-border"><h3 class="box-title">Reseller Settings Access — {$target_reseller['name']|escape}</h3></div>
 <form method="post" action="{Text::url('reseller/settings-policy/')}{$target_reseller['id']}">
  <input type="hidden" name="csrf_token" value="{$csrf_token}">
  <div class="box-body">
   <p class="text-muted">Admin can allow editing, make a section read-only, or hide it from this reseller. Every policy change is written to the Settings Audit Log.</p>
   <div class="table-responsive"><table class="table table-bordered"><thead><tr><th>Settings Section</th><th>Access</th></tr></thead><tbody>
   {foreach $settings_sections as $key=>$label}<tr><td>{$label|escape}</td><td><select class="form-control" name="settings_policy[{$key}]"><option value="enabled" {if $settings_policies[$key] eq 'enabled'}selected{/if}>Enabled — view and edit</option><option value="read_only" {if $settings_policies[$key] eq 'read_only'}selected{/if}>Read only</option><option value="disabled" {if $settings_policies[$key] eq 'disabled'}selected{/if}>Disabled — hidden</option></select></td></tr>{/foreach}
   </tbody></table></div>
  </div>
  <div class="box-footer"><button class="btn btn-primary">Save Settings Access</button> <a class="btn btn-default" href="{Text::url('reseller/resellers')}">Back</a> <a class="btn btn-info" href="{Text::url('reseller/settings-audit/')}{$target_reseller['id']}">View Audit Log</a></div>
 </form>
</div>
{include file="sections/footer.tpl"}
