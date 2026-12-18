{include file="sections/header.tpl"}
<div class="row">
    <div class="col-xs-12">
        <div class="box box-primary">
            <div class="box-header with-border">
                <h3 class="box-title"><i class="fa fa-money"></i> Payment Dashboard
                    {if $payment_filter}&middot; {$payment_gateways[$payment_filter]|default:$payment_filter|escape}{/if}</h3>
                <div class="pull-right">
                    <a class="btn btn-default btn-sm" href="{Text::url('reseller/payment-overview')}"><i class="fa fa-dashboard"></i> Overview</a>
                    <a class="btn btn-default btn-sm" href="{Text::url('reseller/payment-all')}"><i class="fa fa-list"></i> All Transactions</a>
                </div>
            </div>
            <div class="box-body">
                <div class="row">
                    {foreach $payment_overview as $gw => $s}
                        <div class="col-md-3 col-sm-6">
                            <div class="small-box bg-aqua">
                                <div class="inner">
                                    <h3>{if $gw eq 'bkash_personal' || $gw eq 'bkash_merchant'}<img src="{$app_url}/ui/ui/images/gateway/bkash.svg" alt="bKash" style="height:26px;max-width:80px;vertical-align:middle">{elseif $gw eq 'nagad'}<img src="{$app_url}/ui/ui/images/gateway/nagad.svg" alt="Nagad" style="height:26px;max-width:80px;vertical-align:middle">{elseif $gw eq 'rocket'}<img src="{$app_url}/ui/ui/images/gateway/rocket.svg" alt="Rocket" style="height:26px;max-width:80px;vertical-align:middle">{/if} {$s['credited']|default:0}</h3>
                                    <p>{$payment_gateways[$gw]|default:$gw|escape} credited</p>
                                    <small>Received: {$s['received']|default:0}
                                        &nbsp; Unverified: {$s['unverified']|default:0}
                                        &nbsp; Failed: {$s['failed']|default:0}
                                        &nbsp; Duplicate: {$s['duplicate']|default:0}</small>
                                    <br><small>Last SMS: {$s['last_received_at']|default:'-'|escape}</small>
                                </div>
                                <div class="icon"><i class="fa fa-mobile"></i></div>
                                <a href="{Text::url('reseller/payment-all')}?gateway={$gw|escape:'url'}" class="small-box-footer">View history <i class="fa fa-arrow-circle-right"></i></a>
                            </div>
                        </div>
                    {/foreach}
                </div>
            </div>
        </div>
    </div>
</div>
<div class="row">
    <div class="col-xs-12">
        <div class="box box-info">
            <div class="box-header with-border">
                <h3 class="box-title"><i class="fa fa-list"></i> Transactions</h3>
                <div class="pull-right">
                    <a class="btn btn-sm {if !$payment_filter}btn-primary{else}btn-default{/if}" href="{Text::url('reseller/payment-all')}">All</a>
                    {foreach $payment_gateways as $gk => $gl}
                        <a class="btn btn-sm {if $payment_filter eq $gk}btn-primary{else}btn-default{/if}" href="{Text::url('reseller/payment-all')}?gateway={$gk|escape:'url'}">{$gl|escape}</a>
                    {/foreach}
                </div>
            </div>
            <div class="box-body table-responsive">
                {if $payment_rows}
                <table class="table table-bordered table-striped">
                    <thead>
                        <tr><th>Time</th><th>Gateway</th><th>Transaction ID</th><th>Sender</th><th>Owner</th><th>Status</th><th>SMS</th></tr>
                    </thead>
                    <tbody>
                    {foreach $payment_rows as $row}
                        <tr>
                            <td>{$row['created_at']|escape}</td>
                            <td>{$payment_gateways[$row['gateway']]|default:$row['gateway']|escape}</td>
                            <td>{$row['transaction_id']|default:'-'|escape}</td>
                            <td>{$row['sender']|escape}</td>
                            <td>{if $row['owner_type'] eq 'reseller'}{$row['reseller_name']|default:'Reseller'|escape}{else}Admin{/if}</td>
                            <td>{$row['payment_status']|escape}</td>
                            <td><small>{$row['message_content']|escape}</small></td>
                        </tr>
                    {/foreach}
                    </tbody>
                </table>
                {else}
                    <div class="alert alert-info">No payment SMS found for this view.</div>
                {/if}
            </div>
        </div>
    </div>
</div>
{include file="sections/footer.tpl"}
