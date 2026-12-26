{include file="customer/header.tpl"}
<link rel="stylesheet" href="{$app_url}/ui/ui/styles/jm-managed-vpn.css?v=20261226-2">
<div class="jm-vpn-page">
  <div class="jm-vpn-hero">
    <div>
      <div class="jm-vpn-eyebrow">JM BROADBAND · MANAGED NETWORK</div>
      <h2>Remote Access VPN</h2>
      <p>Securely connect to your MikroTik router and local network.</p>
    </div>
    <div class="jm-vpn-hero-mark"><i class="fa fa-shield"></i></div>
  </div>

  {if $mv_msg}<div class="jm-vpn-alert success">{$mv_msg|escape}</div>{/if}
  {if $mv_err}<div class="jm-vpn-alert error">{$mv_err|escape}</div>{/if}

  <div class="jm-vpn-stats">
    <div class="jm-vpn-stat"><span>Wallet Balance</span><strong>{Lang::moneyFormat($_user['balance'])}</strong></div>
    <div class="jm-vpn-stat"><span>Subscription</span><strong>{if $mv_customer_sub}{$mv_customer_sub.status|escape|capitalize}{else}Not Purchased{/if}</strong></div>
    <div class="jm-vpn-stat"><span>VPN Routers</span><strong>{$mv_sites|@count}</strong></div>
    <div class="jm-vpn-stat"><span>Plan Expiry</span><strong>{if $mv_customer_sub && $mv_customer_sub.status eq 'active'}{$mv_customer_sub.expires_at|escape}{else}—{/if}</strong></div>
  </div>

  {if !$mv_customer_sub || $mv_customer_sub.status neq 'active'}
    <section class="jm-vpn-section">
      <div class="jm-vpn-section-head"><div><h3>Choose your VPN plan</h3><p>Purchase securely using your PHPNuxBill wallet.</p></div><span class="jm-vpn-pill">30-day starter plan</span></div>
      <div class="jm-vpn-plans">
        {foreach $mv_plans as $p}
          <article class="jm-vpn-plan">
            <div class="jm-vpn-plan-top"><span class="jm-vpn-plan-icon"><i class="fa fa-shield"></i></span><span class="jm-vpn-pill">Managed WireGuard</span></div>
            <h4>{$p.name|escape}</h4>
            <div class="jm-vpn-price">৳{$p.price|escape}<small> / {$p.validity_days} days</small></div>
            <p>{$p.description|default:'Secure MikroTik remote access'|escape}</p>
            <div class="jm-vpn-plan-meta"><span><i class="fa fa-sitemap"></i> {$p.site_limit} router site(s)</span><span><i class="fa fa-mobile"></i> {$p.device_limit} device limit</span></div>
            <form method="post" action="{Text::url('managed-vpn/purchase')}">
              <input type="hidden" name="csrf_token" value="{$mv_csrf}">
              <input type="hidden" name="plan_id" value="{$p.id}">
              <input type="hidden" name="operation_key" value="{$mv_operation_key}">
              <button class="jm-vpn-button primary" type="submit">Buy / Renew with Wallet</button>
            </form>
          </article>
        {foreachelse}
          <div class="jm-vpn-empty">No VPN plans are available right now.</div>
        {/foreach}
      </div>
      <p class="jm-vpn-note">If your wallet balance is insufficient, use the existing <a href="{Text::url('order/balance')}">Buy Balance</a> page and then return here. Existing payment gateways remain managed by PHPNuxBill.</p>
    </section>
  {else}
    <section class="jm-vpn-section">
      <div class="jm-vpn-section-head"><div><h3>Your subscription</h3><p>Renewal extends the current plan without changing your router keys.</p></div><span class="jm-vpn-status active">ACTIVE</span></div>
      <div class="jm-vpn-subscription">
        <div><span>Current Plan</span><strong>{$mv_customer_sub.plan_name|escape}</strong></div>
        <div><span>Valid Until</span><strong>{$mv_customer_sub.expires_at|escape}</strong></div>
        <div><span>Subscription ID</span><strong>#{$mv_customer_sub.id}</strong></div>
        {foreach $mv_plans as $p}
          {if $p.id eq $mv_customer_sub.plan_id}
            <form method="post" action="{Text::url('managed-vpn/purchase')}">
              <input type="hidden" name="csrf_token" value="{$mv_csrf}">
              <input type="hidden" name="plan_id" value="{$p.id}">
              <input type="hidden" name="operation_key" value="{$mv_operation_key}">
              <button class="jm-vpn-button primary" type="submit">Renew for ৳{$p.price}</button>
            </form>
          {/if}
        {/foreach}
      </div>
    </section>
  {/if}

  <section class="jm-vpn-section">
    <div class="jm-vpn-section-head"><div><h3>My VPN Routers</h3><p>Configure your MikroTik router using copy-ready commands.</p></div></div>
    {if $mv_sites}
      <div class="jm-vpn-sites">
        {foreach $mv_sites as $s}
          <article class="jm-vpn-site">
            <div class="jm-vpn-site-head">
              <div><h4>{$s.name|escape}</h4><span>{$s.lan_cidr|escape}</span></div>
              <span class="jm-vpn-status {if $s.tunnel_status eq 'online'}active{else}muted{/if}">{if $s.status eq 'active' && $s.provisioning_state eq 'provisioned'}{$s.tunnel_status|default:'offline'|escape|capitalize}{else}{$s.status|escape|capitalize}{/if}</span>
            </div>
            <div class="jm-vpn-details">
              <div><span>VPN IP</span><strong>{$s.vpn_address|escape}</strong></div>
              <div><span>Router LAN</span><strong>{$s.lan_cidr|escape}</strong></div>
              <div><span>Provisioning</span><strong>{$s.provisioning_state|escape}</strong></div>
              <div><span>Last Handshake</span><strong>{if $s.last_handshake}{$s.last_handshake|escape}{else}Waiting for router{/if}</strong></div>
            </div>
            {if $s.status eq 'active' && $s.provisioning_state eq 'provisioned'}
              <div class="jm-vpn-remote-access">
                <h4>Public Router Access</h4>
                <p>Connect from any PC using the VPS address. Only services enabled below are forwarded.</p>
                {if !$s.public_access_configured}<p class="jm-vpn-note">Public forwarding is paused until the router successfully applies and registers the latest MikroTik command.</p>{/if}
                <div class="jm-vpn-details">
                  {if $s.public_access_configured && $s.enable_winbox}<div><span>Winbox</span><strong>160.236.59.73:{$s.public_winbox_port|escape} <button type="button" class="jm-vpn-copy-endpoint js-mv-copy-endpoint" data-copy="160.236.59.73:{$s.public_winbox_port|escape}">Copy</button></strong></div>{/if}
                  {if $s.public_access_configured && $s.enable_ssh && $s.public_ssh_port}<div><span>SSH</span><strong>160.236.59.73:{$s.public_ssh_port|escape} <button type="button" class="jm-vpn-copy-endpoint js-mv-copy-endpoint" data-copy="160.236.59.73:{$s.public_ssh_port|escape}">Copy</button></strong></div>{/if}
                  {if $s.public_access_configured && $s.enable_api && $s.public_api_port}<div><span>API</span><strong>160.236.59.73:{$s.public_api_port|escape} <button type="button" class="jm-vpn-copy-endpoint js-mv-copy-endpoint" data-copy="160.236.59.73:{$s.public_api_port|escape}">Copy</button></strong></div>{/if}
                  {if $s.public_access_configured && $s.enable_webfig_https && $s.public_webfig_https_port}<div><span>HTTPS WebFig</span><strong>https://160.236.59.73:{$s.public_webfig_https_port|escape} <button type="button" class="jm-vpn-copy-endpoint js-mv-copy-endpoint" data-copy="https://160.236.59.73:{$s.public_webfig_https_port|escape}">Copy</button></strong></div>{/if}
                </div>
                <form class="jm-vpn-site-form jm-vpn-access-form" method="post" action="{Text::url('managed-vpn/site-access-save')}">
                  <input type="hidden" name="csrf_token" value="{$mv_csrf}"><input type="hidden" name="site_id" value="{$s.id}">
                  <div class="jm-vpn-section-head"><div><h4>Service Settings</h4><p>Enter the port configured on this MikroTik. Public ports are assigned automatically per router.</p></div></div>
                  <div class="jm-vpn-access-grid">
                    <label><span><input type="checkbox" name="enable_winbox" value="1" {if $s.enable_winbox}checked{/if}> Winbox</span><input type="number" min="1" max="65535" name="router_winbox_port" value="{$s.router_winbox_port|default:28291}" placeholder="28291"></label>
                    <label><span><input type="checkbox" name="enable_ssh" value="1" {if $s.enable_ssh}checked{/if}> SSH</span><input type="number" min="1" max="65535" name="router_ssh_port" value="{$s.router_ssh_port|default:22}" placeholder="22"></label>
                    <label><span><input type="checkbox" name="enable_api" value="1" {if $s.enable_api}checked{/if}> API</span><input type="number" min="1" max="65535" name="router_api_port" value="{$s.router_api_port|default:8728}" placeholder="8728"></label>
                    <label><span><input type="checkbox" name="enable_webfig_https" value="1" {if $s.enable_webfig_https}checked{/if}> HTTPS WebFig</span><input type="number" min="1" max="65535" name="router_webfig_https_port" value="{$s.router_webfig_https_port|default:443}" placeholder="443"></label>
                  </div>
                  <button class="jm-vpn-button primary" type="submit">Save Service Settings</button>
                  <p class="jm-vpn-note">After saving, generate a fresh MikroTik command below and run it in RouterOS Terminal. HTTP WebFig is disabled; HTTPS only.</p>
                </form>
              </div>
            {/if}
            {if $s.status eq 'active' && $s.provisioning_state eq 'provisioned'}
              <div class="jm-vpn-credentials">
                <div><span>Router WireGuard Public Key</span><code>{$s.peer_public_key|escape}</code></div>
                <p class="jm-vpn-note">Private key is generated and stored only on your MikroTik router. The Panel never displays or transmits it.</p>
              </div>
              <div class="jm-vpn-command-box">
                <div><strong>MikroTik Setup Commands</strong><p>RouterOS 7 required · No .rsc download needed</p></div>
                <form method="post" action="{Text::url('managed-vpn/config-issue')}">
                  <input type="hidden" name="csrf_token" value="{$mv_csrf}">
                  <input type="hidden" name="site_id" value="{$s.id}">
                  <input type="hidden" name="format" value="routeros">
                  <button class="jm-vpn-button primary" type="submit"><i class="fa fa-terminal"></i> Generate Copy Commands</button>
                </form>
              </div>
              <div class="jm-vpn-remote-pending"><i class="fa fa-info-circle"></i> Winbox / WebFig access will appear after the remote management route is verified for this router.</div>
            {else}
              <div class="jm-vpn-remote-pending">This VPN site is not active. Server-side access has been revoked or is not yet provisioned.</div>
              {if $s.provisioning_state eq 'revoked' || $s.provisioning_state eq 'failed'}
                <form class="js-mv-copy-text" method="post" action="{Text::url('managed-vpn/cleanup-copy')}">
                  <input type="hidden" name="csrf_token" value="{$mv_csrf}">
                  <input type="hidden" name="site_id" value="{$s.id}">
                  <button class="jm-vpn-button secondary" type="submit"><i class="fa fa-eraser"></i> Copy Router Cleanup Commands</button>
                  <span class="jm-vpn-copy-status" aria-live="polite"></span>
                </form>
              {/if}
            {/if}
          </article>
        {/foreach}
      </div>
    {else}
      <div class="jm-vpn-empty"><i class="fa fa-router"></i><strong>No router connected yet</strong><p>After purchasing a VPN plan, add your MikroTik router and LAN subnet below.</p></div>
    {/if}
  </section>

  {if $mv_site_requests}
    <section class="jm-vpn-section">
      <div class="jm-vpn-section-head"><div><h3>Site Provisioning Requests</h3><p>Track router setup and provisioning progress.</p></div></div>
      <div class="jm-vpn-table-wrap"><table class="jm-vpn-table"><thead><tr><th>Router</th><th>LAN Subnet</th><th>Approval</th><th>Provisioning</th></tr></thead><tbody>
        {foreach $mv_site_requests as $request}
          <tr><td>{$request.site_name|escape}</td><td>{$request.lan_cidr|escape}</td><td>{$request.status|escape|capitalize}</td><td>{$request.provision_state|default:$request.provision_job_status|default:'Queued'|escape|capitalize}</td></tr>
        {/foreach}
      </tbody></table></div>
    </section>
  {/if}

  {if $mv_config_token}
    <section class="jm-vpn-section jm-vpn-copy-ready">
      <div class="jm-vpn-section-head"><div><h3>Configuration is ready</h3><p>Secure one-time command access · expires in 5 minutes.</p></div><span class="jm-vpn-status active">READY</span></div>
      <form class="js-mv-copy-text" method="post" action="{Text::url('managed-vpn/config-copy')}">
        <input type="hidden" name="csrf_token" value="{$mv_csrf}">
        <input type="hidden" name="token" value="{$mv_config_token|escape}">
        <input type="hidden" name="format" value="routeros">
        <button class="jm-vpn-button primary" type="submit"><i class="fa fa-copy"></i> Copy All MikroTik Commands</button>
        <span class="jm-vpn-copy-status" aria-live="polite"></span>
      </form>
      <p class="jm-vpn-note">Open MikroTik Winbox → New Terminal → paste the copied commands. Run them once only. Do not share your private key or command output.</p>
    </section>
  {/if}

  {if $mv_customer_sub && $mv_customer_sub.status eq 'active' && $mv_can_create_site}
    <section class="jm-vpn-section">
      <div class="jm-vpn-section-head"><div><h3>Add a MikroTik router</h3><p>Use a private IPv4 LAN subnet that does not overlap another VPN site.</p></div></div>
      <form class="jm-vpn-site-form" method="post" action="{Text::url('managed-vpn/site-request')}">
        <input type="hidden" name="csrf_token" value="{$mv_csrf}">
        <label>Router / Site Name<input name="site_name" maxlength="100" placeholder="e.g. Main Office Router" required></label>
        <label>LAN Subnet (CIDR)<input name="lan_cidr" value="192.168.88.0/24" maxlength="43" required></label>
        <button class="jm-vpn-button primary" type="submit">Create VPN Router</button>
      </form>
      <p class="jm-vpn-note">New customer sites are automatically queued after subnet validation. RouterOS v7 is required for WireGuard.</p>
    </section>
  {/if}

  {if $mv_customer_payments}
    <section class="jm-vpn-section">
      <div class="jm-vpn-section-head"><div><h3>Payment History</h3><p>Your Managed VPN wallet transactions.</p></div></div>
      <div class="jm-vpn-table-wrap"><table class="jm-vpn-table"><thead><tr><th>Date</th><th>Amount</th><th>Method</th><th>Status</th></tr></thead><tbody>
        {foreach $mv_customer_payments as $payment}
          <tr><td>{$payment.created_at|escape}</td><td>৳{$payment.amount|escape}</td><td>{$payment.payment_method|escape|capitalize}</td><td>{$payment.status|escape|capitalize}</td></tr>
        {/foreach}
      </tbody></table></div>
    </section>
  {/if}
</div>

<form id="mv-key-request" method="post" action="{Text::url('managed-vpn/key-reveal')}" hidden><input type="hidden" name="csrf_token" value="{$mv_csrf}"></form>
<script>
{literal}
(function(){
  document.addEventListener('click',async function(event){
    const copy=event.target.closest('.js-mv-copy-endpoint'); if(!copy) return;
    try{await navigator.clipboard.writeText(copy.dataset.copy||'');const old=copy.textContent;copy.textContent='Copied';setTimeout(()=>copy.textContent=old,1200);}catch(e){alert('Could not copy endpoint. Please copy it manually.');}
  });
  const keyForm=document.getElementById('mv-key-request');
  const keyCache={};
  async function postText(form){
    const response=await fetch(form.action,{method:'POST',body:new FormData(form),credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest'}});
    const text=await response.text();
    if(!response.ok) throw new Error(text.replace(/<[^>]*>/g,' ').trim().slice(0,220)||'Request failed');
    return text;
  }
  document.addEventListener('click',async function(event){
    const keyButton=event.target.closest('.js-mv-key,.js-mv-copy-key');
    if(!keyButton) return;
    const site=keyButton.dataset.site;
    const code=document.getElementById('mv-private-'+site);
    try{
      let key=keyCache[site];
      if(!key){
        const data=new FormData(keyForm); data.append('site_id',site);
        const response=await fetch(keyForm.action,{method:'POST',body:data,credentials:'same-origin'});
        const payload=await response.json();
        if(!response.ok||!payload.ok) throw new Error(payload.error||'Private key unavailable');
        key=payload.private_key; keyCache[site]=key;
      }
      if(keyButton.classList.contains('js-mv-copy-key')){
        await navigator.clipboard.writeText(key);
        keyButton.innerHTML='<i class="fa fa-check"></i> Copied';
        setTimeout(()=>keyButton.innerHTML='<i class="fa fa-copy"></i> Copy Private Key',1800);
      }else if(keyButton.dataset.mode==='show'){
        code.textContent=key; keyButton.dataset.mode='hide';
        keyButton.innerHTML='<i class="fa fa-eye-slash"></i> Hide Private Key';
      }else{
        code.textContent='••••••••••••••••••••••••••••••••••••••••••••';
        keyButton.dataset.mode='show'; keyButton.innerHTML='<i class="fa fa-eye"></i> Show Private Key';
        delete keyCache[site];
      }
    }catch(error){alert(error.message);}
  });
  document.addEventListener('submit',async function(event){
    const form=event.target.closest('.js-mv-copy-text');
    if(!form) return;
    event.preventDefault();
    const status=form.querySelector('.jm-vpn-copy-status');
    const button=form.querySelector('button[type="submit"]');
    const originalLabel=button ? button.innerHTML : '';
    try{
      if(status){status.textContent='Preparing commands…';status.classList.remove('error');status.classList.add('loading');}
      if(button){button.disabled=true;button.setAttribute('aria-busy','true');button.innerHTML='<i class="fa fa-spinner fa-spin"></i> Preparing…';}
      const text=await postText(form);
      if(!text.trim()) throw new Error('The server returned an empty command. Please generate a new command.');
      if(navigator.clipboard && window.isSecureContext){
        await navigator.clipboard.writeText(text);
      }else{
        const area=document.createElement('textarea');area.value=text;area.setAttribute('readonly','');area.style.position='fixed';area.style.opacity='0';document.body.appendChild(area);area.select();
        const copied=document.execCommand('copy');area.remove();if(!copied) throw new Error('Clipboard access was blocked. Allow clipboard permission and try again.');
      }
      if(status){status.textContent='✓ Copied successfully. Paste the full command once into MikroTik Terminal.';status.classList.remove('loading','error');status.classList.add('success');}
      if(button) button.innerHTML='<i class="fa fa-check"></i> Copied';
    }catch(error){
      if(status){status.textContent='Copy failed: '+error.message;status.classList.remove('loading','success');status.classList.add('error');}
      else alert(error.message);
      if(button) button.innerHTML='<i class="fa fa-exclamation-circle"></i> Try Again';
    }finally{
      if(button){button.disabled=false;button.removeAttribute('aria-busy');if(!status || !status.classList.contains('success')) button.innerHTML=originalLabel;}
    }
  });
})();
{/literal}
</script>
{include file="customer/footer.tpl"}
