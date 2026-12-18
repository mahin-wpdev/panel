{include file="sections/header.tpl"}
<div class="row"><div class="col-xs-12"><div class="box box-primary">
    <div class="box-header with-border"><h3 class="box-title"><i class="fa fa-shield"></i> Reseller Permissions</h3></div>
    <div class="box-body">
        <p class="text-muted">Global OFF always overrides a reseller's individual ON setting. When Global is ON, a reseller override may further restrict the feature. Inherit uses the global value.</p>
        <form method="post" action="{Text::url('settings/reseller-permissions')}">
            <input type="hidden" name="csrf_token" value="{$csrf_token}">
            <div class="table-responsive"><table class="table table-striped table-bordered">
                <thead><tr><th style="width:55px">#</th><th>Permission</th><th style="width:130px">Global</th><th style="width:100px">Default</th></tr></thead><tbody>
                {foreach $reseller_setting_keys as $i=>$setting}
                    <tr><td>{$i+1}</td><td><strong>{$setting['label']|escape}</strong>{if $setting['key']=='reseller_registration'}<br><small class="text-warning">No self-registration route exists yet. This toggle has no effect until one is built.</small>{/if}<br><small class="text-muted"><code>{$setting['key']|escape}</code></small></td><td><label class="checkbox-inline"><input type="checkbox" name="global[{$setting['key']}]" value="1" {if $reseller_global_values[$setting['key']]}checked{/if}> ON</label></td><td>{if $setting['default']}ON{else}OFF{/if}</td></tr>
                {/foreach}
                </tbody></table></div>
            <button class="btn btn-primary" type="submit"><i class="fa fa-save"></i> Save Global Permissions</button>
        </form>
    </div>
</div></div></div>
{include file="sections/footer.tpl"}
