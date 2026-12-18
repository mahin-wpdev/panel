{include file="sections/header.tpl"}
<div class="row">
    <div class="col-xs-12">
        <div class="box box-warning">
            <div class="box-header with-border"><h3 class="box-title"><i class="fa fa-tasks"></i> Pending Task Monitor (read-only)</h3></div>
            <div class="box-body">
                <p class="text-muted">Counts by status across the panel's durable queues. Nothing here is changed from this page.</p>
                <div class="row">
                    <div class="col-md-3"><h4>Recharge provisioning</h4><table class="table table-condensed"><tbody>
                        {foreach $qm_recharge as $k => $v}<tr><td>{$k|escape}</td><td>{$v}</td></tr>{foreachelse}<tr><td colspan="2">Empty</td></tr>{/foreach}
                    </tbody></table></div>
                    <div class="col-md-3"><h4>SMS outbox</h4><table class="table table-condensed"><tbody>
                        {foreach $qm_sms as $k => $v}<tr><td>{$k|escape}</td><td>{$v}</td></tr>{foreachelse}<tr><td colspan="2">Empty</td></tr>{/foreach}
                    </tbody></table></div>
                    <div class="col-md-3"><h4>Incoming SMS (payments)</h4><table class="table table-condensed"><tbody>
                        {foreach $qm_inbox as $k => $v}<tr><td>{$k|escape}</td><td>{$v}</td></tr>{foreachelse}<tr><td colspan="2">Empty</td></tr>{/foreach}
                    </tbody></table></div>
                    <div class="col-md-3"><h4>Expiry extensions</h4><table class="table table-condensed"><tbody>
                        {foreach $qm_expiry as $k => $v}<tr><td>{$k|escape}</td><td>{$v}</td></tr>{foreachelse}<tr><td colspan="2">Empty</td></tr>{/foreach}
                    </tbody></table></div>
                </div>
            </div>
        </div>
        <div class="box box-danger">
            <div class="box-header with-border"><h3 class="box-title">Needs attention (recharge operations)</h3></div>
            <div class="box-body table-responsive">
                {if $qm_review}
                <table class="table table-bordered table-striped">
                    <thead><tr><th>Updated</th><th>Operation</th><th>Customer ID</th><th>Status</th><th>Last error</th></tr></thead>
                    <tbody>
                    {foreach $qm_review as $row}
                        <tr><td>{$row['updated_at']|escape}</td><td><code>{$row['operation_key']|escape}</code></td><td>{$row['customer_id']|escape}</td><td>{$row['status']|escape}</td><td><small>{$row['last_error']|default:''|escape}</small></td></tr>
                    {/foreach}
                    </tbody>
                </table>
                {else}
                    <div class="alert alert-success">Nothing waiting for attention.</div>
                {/if}
            </div>
        </div>
    </div>
</div>
{include file="sections/footer.tpl"}
