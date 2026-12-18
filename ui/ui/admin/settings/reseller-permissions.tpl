{include file="sections/header.tpl"}
<div class="row"><div class="col-xs-12">
    <div class="box box-primary">
        <div class="box-header with-border"><h3 class="box-title"><i class="fa fa-sliders"></i> Global Reseller Settings</h3></div>
        <div class="box-body">
            <div class="alert alert-info"><strong>Global policy has highest priority.</strong> Global OFF always blocks a feature, even if an individual reseller override is ON. When Global is ON, a reseller may still be restricted by setting their override to OFF. Inherit follows the global policy.</div>
            <p class="text-muted">These controls are checked by server-side reseller actions. Hiding a button is not treated as access control. Changes are saved together and recorded in the reseller activity audit log. Features marked Reserved do not yet have a reseller action to enable; switching them ON does not create the missing feature.</p>
            <form method="post" action="{Text::url('settings/reseller-permissions')}" autocomplete="off">
                <input type="hidden" name="csrf_token" value="{$csrf_token}">
                {foreach $reseller_setting_groups as $group}
                <div class="panel panel-default">
                    <div class="panel-heading"><strong>{$group['name']|escape}</strong></div>
                    <div class="panel-body table-responsive">
                        <table class="table table-striped table-hover">
                            <thead><tr><th>Feature</th><th>Description</th><th style="width:130px">Global Access</th><th style="width:100px">Default</th><th style="width:110px">Availability</th></tr></thead>
                            <tbody>
                            {foreach $group['settings'] as $setting}
                            <tr>
                                <td><strong>{$setting['label']|escape}</strong><br><small class="text-muted"><code>{$setting['key']|escape}</code></small></td>
                                <td>{$setting['description']|escape}{if $setting['key']=='reseller_registration'}<br><small class="text-warning">No self-registration route exists yet. This toggle has no effect until one is built.</small>{/if}</td>
                                <td><label class="checkbox-inline"><input type="checkbox" name="global[{$setting['key']}]" value="1" {if $reseller_global_values[$setting['key']]}checked{/if}> ON</label></td>
                                <td>{if $setting['default']}ON{else}OFF{/if}</td>
                                <td>{if $setting['availability']=='active'}<span class="label label-success">Implemented</span>{else}<span class="label label-default">Reserved</span>{/if}</td>
                            </tr>
                            {/foreach}
                            </tbody>
                        </table>
                    </div>
                </div>
                {/foreach}
                <button class="btn btn-primary" type="submit"><i class="fa fa-save"></i> Save Global Reseller Settings</button>
            </form>
        </div>
    </div>
</div></div>
{include file="sections/footer.tpl"}
