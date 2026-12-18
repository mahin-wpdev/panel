{include file="sections/header.tpl"}
<div class="box box-primary">
 <div class="box-header with-border"><h3 class="box-title"><i class="fa fa-history"></i> Settings Audit — {$audit_reseller['name']|escape}</h3><div class="box-tools"><a class="btn btn-default btn-xs" href="{Text::url('reseller/resellers/')}{$audit_reseller['user_id']}">Back to Reseller</a></div></div>
 <div class="box-body table-responsive"><p class="text-muted">Sensitive passwords, tokens and full receiver credentials are not recorded here.</p>
  <table class="table table-striped table-bordered"><thead><tr><th>Date</th><th>Section</th><th>Action</th><th>Actor</th><th>Before</th><th>After</th><th>IP</th></tr></thead><tbody>
  {foreach $settings_audit_admin as $log}<tr><td>{$log['created_at']|escape}</td><td>{$log['section_key']|escape}</td><td>{$log['action']|escape}</td><td>{$log['actor_username']|default:$log['actor_role']|escape}</td><td><small>{$log['before_data']|escape}</small></td><td><small>{$log['after_data']|escape}</small></td><td>{$log['ip_address']|escape}</td></tr>{foreachelse}<tr><td colspan="7" class="text-center text-muted">No Settings changes have been recorded.</td></tr>{/foreach}
  </tbody></table>
 </div>
</div>
{include file="sections/footer.tpl"}
