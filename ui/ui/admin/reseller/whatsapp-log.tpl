{include file="sections/header.tpl"}
<div class="row">
    <div class="col-xs-12">
        <div class="box box-success">
            <div class="box-header with-border">
                <h3 class="box-title"><i class="fa fa-whatsapp"></i> WhatsApp Log</h3>
            </div>
            <div class="box-body table-responsive">
                {if $wa_logs}
                <table class="table table-bordered table-striped">
                    <thead><tr><th>Time</th><th>Recipient</th><th>Type</th><th>Status</th><th>Message</th><th>Error</th></tr></thead>
                    <tbody>
                    {foreach $wa_logs as $log}
                        <tr>
                            <td>{$log['sent_at']|default:$log['created_at']|default:'-'|escape}</td>
                            <td>{$log['recipient']|escape}</td>
                            <td>{$log['message_type']|escape}</td>
                            <td>{$log['status']|escape}</td>
                            <td><small>{$log['message_content']|escape}</small></td>
                            <td><small>{$log['error_message']|default:''|escape}</small></td>
                        </tr>
                    {/foreach}
                    </tbody>
                </table>
                {else}
                    <div class="alert alert-info">No WhatsApp messages for your customers yet.</div>
                {/if}
            </div>
        </div>
    </div>
</div>
{include file="sections/footer.tpl"}
