{include file="sections/header.tpl"}
<div class="row">
    <div class="col-xs-12">
        <div class="box box-primary">
            <div class="box-header with-border">
                <h3 class="box-title"><i class="fa fa-credit-card"></i> {$gateway_title|escape}</h3>
                <div class="pull-right"><a class="btn btn-default btn-sm" href="{if $is_reseller_view}{Text::url('reseller/wallet')}{else}{Text::url('reseller/wallets')}{/if}"><i class="fa fa-list"></i> All Transactions</a></div>
            </div>
            <div class="box-body">
                <div class="row">
                    {foreach $gateway_keys as $gw}
                        <div class="col-md-4 col-sm-6">
                            <div class="small-box bg-aqua">
                                <div class="inner">
                                    <h3>{Lang::moneyFormat($gateway_stats[$gw]['success_amount']|default:0)}</h3>
                                    <p>{if $gw eq 'bkash_personal' || $gw eq 'bkash_merchant'}<img src="{$app_url}/ui/ui/images/gateway/bkash.svg" alt="bKash" style="height:24px;max-width:76px;vertical-align:middle">{elseif $gw eq 'nagad'}<img src="{$app_url}/ui/ui/images/gateway/nagad.svg" alt="Nagad" style="height:24px;max-width:76px;vertical-align:middle">{elseif $gw eq 'rocket'}<img src="{$app_url}/ui/ui/images/gateway/rocket.svg" alt="Rocket" style="height:24px;max-width:76px;vertical-align:middle">{/if} {$gateway_labels[$gw]|escape} Successful Collection</p>
                                    <small>Successful: {$gateway_stats[$gw]['success_count']|default:0} &nbsp; Pending: {$gateway_stats[$gw]['pending_count']|default:0}</small>
                                </div>
                                <div class="icon"><i class="fa fa-credit-card"></i></div>
                            </div>
                        </div>
                    {/foreach}
                </div>
            </div>
        </div>
    </div>
</div>
<div class="row">
    <div class="col-md-5">
        <div class="box box-info">
            <div class="box-header with-border"><h3 class="box-title"><i class="fa fa-mobile"></i> Receiver Accounts</h3></div>
            <div class="box-body">
                {if $gateway_receivers}
                    <table class="table table-striped"><thead><tr><th>Gateway</th><th>Receiver Number</th><th>Status</th></tr></thead><tbody>
                    {foreach $gateway_receivers as $receiver}
                        <tr><td>{if isset($receiver['display_name'])}{$receiver['display_name']|escape}{else}{$gateway_labels[$receiver['gateway']]|default:$receiver['gateway']|escape}{/if}</td><td>{if $receiver['receiver_number'] neq ''}{$receiver['receiver_number']|escape}{else}<span class="text-muted">Not configured</span>{/if}</td><td>{if $receiver['is_enabled']}<span class="label label-success">Enabled</span>{else}<span class="label label-default">Disabled</span>{/if}</td></tr>
                    {/foreach}
                    </tbody></table>
                {else}
                    <div class="alert alert-warning">No receiver account has been configured yet.</div>
                {/if}
                {if $is_reseller_view}<a class="btn btn-info btn-block" href="{Text::url('reseller/settings')}">Manage My Receiver Numbers</a>{/if}
            </div>
        </div>
    </div>
    <div class="col-md-7">
        <div class="box box-success">
            <div class="box-header with-border"><h3 class="box-title"><i class="fa fa-bar-chart"></i> Collection Summary</h3></div>
            <div class="box-body table-responsive">
                <table class="table table-bordered table-hover"><thead><tr><th>Gateway</th><th>Transactions</th><th>Successful</th><th>Pending / Review</th><th>Successful Amount</th></tr></thead><tbody>
                {foreach $gateway_keys as $gw}
                    <tr><td><b>{$gateway_labels[$gw]|escape}</b></td><td>{$gateway_stats[$gw]['total_count']|default:0}</td><td>{$gateway_stats[$gw]['success_count']|default:0}</td><td>{$gateway_stats[$gw]['pending_count']|default:0}</td><td>{Lang::moneyFormat($gateway_stats[$gw]['success_amount']|default:0)}</td></tr>
                {/foreach}
                </tbody></table>
            </div>
        </div>
    </div>
</div>
<div class="box box-primary">
    <div class="box-header with-border"><h3 class="box-title"><i class="fa fa-exchange"></i> Customer Payments</h3></div>
    <div class="box-body table-responsive">
        <table class="table table-bordered table-hover">
            <thead><tr><th>Date</th>{if !$is_reseller_view}<th>Reseller</th>{/if}<th>Gateway</th><th>Customer</th><th>Amount</th><th>Reference</th><th>Status</th><th>Invoice</th></tr></thead>
            <tbody>
            {foreach $gateway_payments as $payment}
                <tr><td>{$payment['created_at']|escape}</td>{if !$is_reseller_view}<td>{$payment['reseller_name']|escape} ({$payment['username']|escape})</td>{/if}<td>{$gateway_labels[$payment['gateway']]|default:$payment['gateway']|escape}</td><td>{if $is_reseller_view}{$payment['customer_id']}{else}{$payment['customer_username']|escape}{/if}</td><td>{if $payment['paid_amount'] neq null}{$payment['paid_amount']}{else}{$payment['expected_amount']}{/if}</td><td>{$payment['ref_code']|escape}</td><td><span class="label label-default">{$payment['status']|escape}</span></td><td>{$payment['invoice']|default:'—'|escape}</td></tr>
            {foreachelse}<tr><td colspan="8" class="text-center text-muted">No customer payments found for this gateway.</td></tr>{/foreach}
            </tbody>
        </table>
    </div>
</div>
<div class="box box-info">
    <div class="box-header with-border"><h3 class="box-title"><i class="fa fa-wallet"></i> Reseller Wallet Top-ups</h3></div>
    <div class="box-body table-responsive">
        <table class="table table-bordered table-hover">
            <thead><tr><th>Date</th>{if !$is_reseller_view}<th>Reseller</th>{/if}<th>Gateway</th><th>Deposit</th><th>Bonus</th><th>Total Credit</th><th>Reference</th><th>Status</th></tr></thead>
            <tbody>
            {foreach $gateway_topups as $topup}
                <tr><td>{$topup['created_at']|escape}</td>{if !$is_reseller_view}<td>{$topup['reseller_name']|escape} ({$topup['username']|escape})</td>{/if}<td>{$gateway_labels[$topup['gateway']]|default:$topup['gateway']|escape}</td><td>{$topup['amount']}</td><td>{$topup['bonus_amount']|default:0}</td><td>{$topup['total_credit']|default:0}</td><td>{if $topup['payment_reference']}{$topup['payment_reference']|escape}{else}{$topup['ref_code']|escape}{/if}</td><td><span class="label label-default">{$topup['status']|escape}</span></td></tr>
            {foreachelse}<tr><td colspan="8" class="text-center text-muted">No reseller top-ups found for this gateway.</td></tr>{/foreach}
            </tbody>
        </table>
    </div>
</div>
{include file="sections/footer.tpl"}
