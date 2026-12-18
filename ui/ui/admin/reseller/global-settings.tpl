{include file="sections/header.tpl"}
<div class="box box-primary">
 <div class="box-header with-border"><h3 class="box-title"><i class="fa fa-sliders"></i> Global Reseller Defaults &amp; Permissions</h3></div>
 <div class="box-body">
  <p class="text-muted">These are the default access rules for every reseller. An individual reseller can inherit these defaults or receive an explicit override from the Reseller Management list.</p>
  <form method="post" action="{Text::url('reseller/global-settings')}">
   <input type="hidden" name="csrf_token" value="{$csrf_token}">
   <div class="table-responsive"><table class="table table-bordered table-striped">
    <thead><tr><th>Reseller section</th><th>Global default access</th><th>Meaning</th></tr></thead><tbody>
    {foreach $settings_sections as $key=>$label}
     <tr><td><b>{$label|escape}</b><br><small class="text-muted">{$key|escape}</small></td><td style="max-width:240px"><select class="form-control" name="global_policies[{$key|escape}]"><option value="enabled" {if $global_settings_policies[$key] eq 'enabled'}selected{/if}>Enabled — view and edit</option><option value="read_only" {if $global_settings_policies[$key] eq 'read_only'}selected{/if}>Read only — view only</option><option value="disabled" {if $global_settings_policies[$key] eq 'disabled'}selected{/if}>Disabled — hidden and blocked</option></select></td><td>{if $global_settings_policies[$key] eq 'enabled'}Resellers can view and change this section unless overridden.{elseif $global_settings_policies[$key] eq 'read_only'}Resellers can view but cannot save changes unless overridden.{else}Resellers cannot view or access this section unless explicitly overridden.{/if}</td></tr>
    {/foreach}
    </tbody></table></div>
   <button class="btn btn-primary" type="submit"><i class="fa fa-save"></i> Save Global Defaults</button>
  </form>
 </div>
</div>
{include file="sections/footer.tpl"}
