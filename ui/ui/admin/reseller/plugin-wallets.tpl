{include file="sections/header.tpl"}
<style>
{literal}
.wallet-page{max-width:1200px;margin:0 auto}.wallet-page .box{border-radius:10px;border-top-width:3px;box-shadow:0 4px 16px rgba(31,55,85,.07)}.wallet-page .box-header{padding:15px 18px}.wallet-page .box-body{padding:18px}.wallet-page .wallet-card{border-radius:10px;padding:18px;margin-bottom:15px;background:#fff;box-shadow:0 4px 14px rgba(30,50,80,.08);border-left:4px solid #3c8dbc;min-height:108px}.wallet-page .wallet-card small{display:block;color:#738198;margin-bottom:7px}.wallet-page .wallet-card strong{font-size:22px;color:#26384d}.wallet-page .muted{color:#78869a}.wallet-page .table>thead>tr>th{background:#f3f6fa;color:#40536b;white-space:nowrap}.wallet-page .table td{vertical-align:middle}.wallet-page .wallet-scroll{overflow-x:auto;-webkit-overflow-scrolling:touch}.wallet-page .wallet-scroll table{min-width:760px}.wallet-page .filter-row{display:flex;gap:10px;align-items:end;flex-wrap:wrap}.wallet-page .filter-row .form-group{margin:0;min-width:150px}.wallet-page .filter-row .form-control{min-width:145px}.wallet-page .wallet-status{font-weight:600}@media(max-width:767px){.wallet-page .wallet-card{min-height:0}.wallet-page .wallet-card strong{font-size:20px}.wallet-page .box-body{padding:13px}.wallet-page .filter-row{display:block}.wallet-page .filter-row .form-group{margin-bottom:10px}.wallet-page .filter-row .form-control,.wallet-page .filter-row .btn{width:100%}.wallet-page .wallet-scroll{margin:0 -5px;padding-bottom:5px}}
{/literal}
</style>
<div class="wallet-page">
  <div class="row">
    <div class="col-xs-12">
      <div class="box box-primary">
        <div class="box-header with-border">
          <h3 class="box-title"><i class="fa fa-credit-card"></i> Reseller Wallet</h3>
          {if $wallet_is_admin && $wallet_profile['id']>0}
            <div class="pull-right">
              <form method="get" action="" class="form-inline">
                <input type="hidden" name="_route" value="plugin/reseller_wallets">
                <select class="form-control input-sm" name="reseller_id" onchange="this.form.submit()">
                  {foreach $wallet_resellers as $r}
                    <option value="{$r['id']}" {if $r['id']==$wallet_profile['id']}selected{/if}>{$r['name']|escape} ({$r['username']|escape})</option>
                  {/foreach}
                </select>
              </form>
            </div>
          {/if}
        </div>
        <div class="box-body">
          {if $wallet_is_admin && $wallet_profile['id']==0}
            <div class="alert alert-info">No Reseller accounts are available yet. Create a Reseller first, then wallet management will appear here.</div>
          {/if}
          <div class="row">
            <div class="col-sm-4"><div class="wallet-card"><small>Current Balance</small><strong>{Lang::moneyFormat($wallet_data['balance']|default:0)}</strong><div class="muted">Reserved: {Lang::moneyFormat($wallet_data['reserved_balance']|default:0)}</div></div></div>
            <div class="col-sm-4"><div class="wallet-card"><small>Total Top-up</small><strong>{Lang::moneyFormat($wallet_summary['total_topup']|default:0)}</strong></div></div>
            <div class="col-sm-4"><div class="wallet-card"><small>Total Bonus</small><strong>{Lang::moneyFormat($wallet_summary['total_bonus']|default:0)}</strong></div></div>
            <div class="col-sm-4"><div class="wallet-card"><small>Pending Profit</small><strong>{Lang::moneyFormat($wallet_pending_profit|default:0)}</strong><div class="muted">Earned profit less recorded settlements</div></div></div>
            <div class="col-sm-4"><div class="wallet-card"><small>Reseller Code</small><strong>{$wallet_profile['reseller_code']|default:'—'|escape}</strong></div></div>
            <div class="col-sm-4"><div class="wallet-card"><small>Wallet / Reseller Status</small><strong class="wallet-status">{if $wallet_data['status']=='active'}<span class="text-success">Active</span>{else}<span class="text-danger">Locked</span>{/if}</strong><div class="muted">Profile: {$wallet_profile['status']|escape}</div></div></div>
          </div>
        </div>
      </div>
    </div>
  </div>

  {if $wallet_is_admin && $wallet_profile['id']>0}
    <div class="box box-success">
      <div class="box-header with-border"><h3 class="box-title">Admin Reseller Wallet Top-up</h3></div>
      <form method="post" action="{Text::url('plugin/reseller_wallets&reseller_id='|cat:$wallet_profile['id'])}" onsubmit="return confirm('আপনি কি নিশ্চিতভাবে এই reseller wallet-এ top-up করতে চান?');">
        <div class="box-body">
          <input type="hidden" name="csrf_token" value="{$wallet_csrf_token}">
          <input type="hidden" name="wallet_operation" value="topup">
          <input type="hidden" name="reseller_id" value="{$wallet_profile['id']}">
          <input type="hidden" name="operation_key" value="{$wallet_operation_key}">
          <div class="row">
            <div class="col-md-4"><div class="form-group"><label>Amount (৳)</label><input class="form-control" type="number" name="amount" min="0.01" max="1000000" step="0.01" required placeholder="Enter amount"></div></div>
            <div class="col-md-6"><div class="form-group"><label>Note / Reference</label><input class="form-control" type="text" name="note" maxlength="255" required placeholder="Reason or payment reference"></div></div>
            <div class="col-md-2"><div class="form-group"><label>&nbsp;</label><button class="btn btn-success btn-block" type="submit" name="confirm_topup" value="1">Confirm Top-up</button></div></div>
          </div>
          <p class="muted">Any configured reseller bonus is applied by the existing wallet service. The operation is locked, idempotent and audit logged.</p>
        </div>
      </form>
    </div>
    <div class="box box-info">
      <div class="box-header with-border"><h3 class="box-title">Top-up Bonus Percentage</h3></div>
      <div class="box-body">
        {if $wallet_profile['id']==1}
          <p><strong>Reseller #1:</strong> 50.00% — locked. This rate cannot be changed from this page.</p>
        {else}
          <form method="post" action="{Text::url('plugin/reseller_wallets&reseller_id='|cat:$wallet_profile['id'])}" class="form-inline" onsubmit="return confirm('Save this bonus percentage for future top-ups?');">
            <input type="hidden" name="csrf_token" value="{$wallet_csrf_token}">
            <input type="hidden" name="wallet_operation" value="bonus_rate">
            <input type="hidden" name="reseller_id" value="{$wallet_profile['id']}">
            <label for="wallet-bonus-rate">Bonus %</label>
            <input id="wallet-bonus-rate" class="form-control" type="number" name="topup_bonus_percent" min="0" max="100" step="0.01" value="{$wallet_profile['topup_bonus_percent']|default:0}" required>
            <button class="btn btn-info" type="submit">Save Bonus Rate</button>
            <span class="muted">New reseller default: 0%. Changes apply to future top-ups only.</span>
          </form>
        {/if}
      </div>
    </div>
  {/if}

  <div class="box box-primary">
    <div class="box-header with-border"><h3 class="box-title">Wallet Transactions <small>({$wallet_total_rows})</small></h3></div>
    <div class="box-body">
      <form method="get" action="">
        <input type="hidden" name="_route" value="plugin/reseller_wallets">
        {if $wallet_is_admin && $wallet_profile['id']>0}<input type="hidden" name="reseller_id" value="{$wallet_profile['id']}">{/if}
        <div class="filter-row">
          <div class="form-group"><label>Transaction type</label><select class="form-control" name="type"><option value="">All types</option><option value="topup" {if $wallet_type=='topup'}selected{/if}>Top-up</option><option value="bonus" {if $wallet_type=='bonus'}selected{/if}>Bonus</option><option value="profit_settlement" {if $wallet_type=='profit_settlement'}selected{/if}>Profit settlement</option><option value="customer_payment" {if $wallet_type=='customer_payment'}selected{/if}>Customer payment</option><option value="adjustment" {if $wallet_type=='adjustment'}selected{/if}>Adjustment</option></select></div>
          <div class="form-group"><label>From</label><input class="form-control" type="date" name="from" value="{$wallet_from|escape}"></div>
          <div class="form-group"><label>To</label><input class="form-control" type="date" name="to" value="{$wallet_to|escape}"></div>
          <div class="form-group"><button class="btn btn-primary" type="submit"><i class="fa fa-filter"></i> Filter</button> <a class="btn btn-default" href="{Text::url('plugin/reseller_wallets&reseller_id='|cat:$wallet_profile['id'])}">Reset</a></div>
        </div>
      </form>
      <hr>
      {if $wallet_error}
        <div class="alert alert-danger text-center"><i class="fa fa-exclamation-triangle"></i> {$wallet_error|escape}<br><a class="btn btn-default btn-sm" style="margin-top:10px" href="{Text::url('plugin/reseller_wallets')}"><i class="fa fa-refresh"></i> Retry</a></div>
      {elseif $wallet_total_rows==0}
        <div class="alert alert-info text-center"><i class="fa fa-info-circle"></i> এখনো কোনো transaction নেই</div>
      {else}
        <div class="wallet-scroll">
          <table class="table table-bordered table-hover">
            <thead><tr><th>Date</th><th>Type</th><th>Amount</th><th>Balance After</th><th>Note</th></tr></thead>
            <tbody>
              {foreach $wallet_transactions as $tx}
                <tr>
                  <td>{$tx['created_at']|escape}</td>
                  <td>
                    {if $tx['type']=='topup'}<span class="label label-success">Top-up</span>
                    {elseif $tx['type']=='bonus'}<span class="label label-info">Bonus</span>
                    {elseif $tx['type']=='profit_settlement'}<span class="label label-primary">Profit settlement</span>
                    {elseif $tx['type']=='customer_payment'}<span class="label label-warning">Customer payment</span>
                    {else}<span class="label label-default">Adjustment</span>{/if}
                  </td>
                  <td>{Lang::moneyFormat($tx['amount']|default:0)}</td>
                  <td>{if $tx['balance_after']===null}—{else}{Lang::moneyFormat($tx['balance_after'])}{/if}</td>
                  <td>{$tx['note']|default:'—'|escape}</td>
                </tr>
              {/foreach}
            </tbody>
          </table>
        </div>
        <div class="text-center">
          {if $wallet_page>1}<a class="btn btn-default btn-sm" href="{Text::url('plugin/reseller_wallets&reseller_id='|cat:$wallet_profile['id']|cat:'&type='|cat:$wallet_type|cat:'&from='|cat:$wallet_from|cat:'&to='|cat:$wallet_to|cat:'&page='|cat:($wallet_page-1))}">Previous</a>{/if}
          <span class="muted">Page {$wallet_page} of {$wallet_pages}</span>
          {if $wallet_page<$wallet_pages}<a class="btn btn-default btn-sm" href="{Text::url('plugin/reseller_wallets&reseller_id='|cat:$wallet_profile['id']|cat:'&type='|cat:$wallet_type|cat:'&from='|cat:$wallet_from|cat:'&to='|cat:$wallet_to|cat:'&page='|cat:($wallet_page+1))}">Next</a>{/if}
        </div>
      {/if}
    </div>
  </div>
</div>
{include file="sections/footer.tpl"}
