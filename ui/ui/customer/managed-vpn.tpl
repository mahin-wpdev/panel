{if !$mv_ajax}{include file="customer/header.tpl"}{/if}
{if !$mv_ajax}<link rel="stylesheet" href="{$app_url}/ui/ui/styles/jm-managed-vpn.css?v=20261226-19">{/if}
<div class="jm-vpn-page" data-mv-page="{$mv_page|escape}">
  <div class="jm-vpn-layout">
    <main class="jm-vpn-content">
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

  {if $mv_page eq 'dashboard'}
  <div class="jm-vpn-stats" data-mv-section="dashboard">
    <div class="jm-vpn-stat"><span>Wallet Balance</span><strong>{Lang::moneyFormat($_user['balance'])}</strong></div>
    <div class="jm-vpn-stat"><span>Subscription</span><strong>{if $mv_customer_sub}{$mv_customer_sub.status|escape|capitalize}{else}Not Purchased{/if}</strong></div>
    <div class="jm-vpn-stat"><span>VPN Routers</span><strong>{$mv_sites|@count}</strong></div>
    <div class="jm-vpn-stat"><span>Plan Expiry</span><strong>{if $mv_customer_sub && $mv_customer_sub.status eq 'active'}{$mv_customer_sub.expires_at|escape}{else}—{/if}</strong></div>
  </div>

  {/if}
  {if $mv_page eq 'subscription'}
  {if !$mv_customer_sub || $mv_customer_sub.status neq 'active'}
    <section class="jm-vpn-section" data-mv-section="subscription">
      <div class="jm-vpn-section-head"><div><h3>Choose your VPN plan</h3><p>Purchase securely using your PHPNuxBill wallet.</p></div><span class="jm-vpn-pill">30-day starter plan</span></div>
      <div class="jm-vpn-plans">
        {foreach $mv_plans as $p}
          <article class="jm-vpn-plan">
            <div class="jm-vpn-plan-top"><span class="jm-vpn-plan-icon"><i class="fa fa-shield"></i></span><span class="jm-vpn-pill">Managed WireGuard</span></div>
            <h4>{$p.name|escape}</h4>
            <div class="jm-vpn-price">৳{$p.price|escape}<small> / {$p.validity_days} days</small></div>
            <p>{$p.description|default:'Secure MikroTik remote access'|escape}</p>
            <div class="jm-vpn-plan-meta"><span><i class="fa fa-sitemap"></i> 1 router slot per package</span><span><i class="fa fa-mobile"></i> {$p.device_limit} device limit</span></div>
            <form method="post" action="{Text::url('managed-vpn/purchase')}">
              <input type="hidden" name="csrf_token" value="{$mv_csrf}">
              <input type="hidden" name="plan_id" value="{$p.id}">
              <input type="hidden" name="operation_key" value="{$mv_operation_key}">
              <label class="jm-vpn-quantity-label" for="vpn-quantity-{$p.id}">Package quantity (each package adds 1 router slot)</label>
              <input class="form-control" id="vpn-quantity-{$p.id}" type="number" name="quantity" min="1" max="20" value="1" required>
              <button class="jm-vpn-button primary" type="submit">Buy package</button>
            </form>
          </article>
        {foreachelse}
          <div class="jm-vpn-empty">No VPN plans are available right now.</div>
        {/foreach}
      </div>
      <div class="jm-vpn-payment-box">
        <h4>Add wallet balance using your usual PPPoE payment method</h4>
        <p>Send money to one of the enabled receiver numbers below. Use your customer username as the payment Ref. The existing JM payment app will verify the received payment and automatically credit your PHPNuxBill wallet.</p>
        <div class="jm-vpn-payment-reference"><span>Payment Reference (Ref)</span><strong>{$mv_payment_reference|escape}</strong><button type="button" class="jm-vpn-copy-endpoint js-mv-copy-endpoint" data-copy="{$mv_payment_reference|escape}">Copy</button></div>
        {if $mv_payment_gateways}
          <div class="jm-vpn-payment-gateways">
            {foreach $mv_payment_gateways as $gateway}
              <div class="jm-vpn-payment-gateway"><span>{$gateway.display_name|escape}</span><strong>{$gateway.receiver_number|escape}</strong></div>
            {/foreach}
          </div>
        {else}
          <p class="jm-vpn-note">No payment receiver is currently enabled with a configured number. Please contact Admin.</p>
        {/if}
        <p class="jm-vpn-note">After your wallet is credited, refresh this page and purchase the VPN package. Your full payment amount is credited to your wallet first; VPN purchase is a separate wallet transaction.</p>
      </div>
    </section>
  {else}
    <section class="jm-vpn-section" data-mv-section="subscription">
      <div class="jm-vpn-section-head"><div><h3>Your subscription</h3><p>Renewal extends the current plan without changing your router keys.</p></div><span class="jm-vpn-status active">ACTIVE</span></div>
      <div class="jm-vpn-subscription">
        <div><span>Current Plan</span><strong>{$mv_customer_sub.plan_name|escape}</strong></div>
        <div><span>Valid Until</span><strong>{$mv_customer_sub.expires_at|escape}</strong></div>
        <div><span>Router slots purchased</span><strong>{$mv_customer_sub.router_limit|escape}</strong></div>
        <div><span>Subscription ID</span><strong>#{$mv_customer_sub.id}</strong></div>
        {foreach $mv_plans as $p}
          {if $p.id eq $mv_customer_sub.plan_id}
            <form method="post" action="{Text::url('managed-vpn/purchase')}">
              <input type="hidden" name="csrf_token" value="{$mv_csrf}">
              <input type="hidden" name="plan_id" value="{$p.id}">
              <input type="hidden" name="operation_key" value="{$mv_operation_key}">
              <label class="jm-vpn-quantity-label" for="vpn-renew-quantity">Additional packages (1 package = 1 router slot)</label>
              <input class="form-control" id="vpn-renew-quantity" type="number" name="quantity" min="1" max="20" value="1" required>
              <button class="jm-vpn-button primary" type="submit">Renew / add router slots for ৳{$p.price} each</button>
            </form>
          {/if}
        {/foreach}
        <div class="jm-vpn-payment-box">
          <h4>Add wallet balance using your usual PPPoE payment method</h4>
          <p>Send money to an enabled receiver and use your customer username as the payment Ref.</p>
          <div class="jm-vpn-payment-reference"><span>Payment Reference (Ref)</span><strong>{$mv_payment_reference|escape}</strong><button type="button" class="jm-vpn-copy-endpoint js-mv-copy-endpoint" data-copy="{$mv_payment_reference|escape}">Copy</button></div>
          {if $mv_payment_gateways}
            <div class="jm-vpn-payment-gateways">
              {foreach $mv_payment_gateways as $gateway}
                <div class="jm-vpn-payment-gateway"><span>{$gateway.display_name|escape}</span><strong>{$gateway.receiver_number|escape}</strong></div>
              {/foreach}
            </div>
          {else}
            <p class="jm-vpn-note">No payment receiver is currently enabled with a configured number. Please contact Admin.</p>
          {/if}
          <p class="jm-vpn-note">The existing JM payment app verifies the payment and credits your wallet. Refresh this page after credit, then renew or add router slots.</p>
        </div>
      </div>
    </section>
  {/if}

  {/if}
  {if $mv_page eq 'routers' || $mv_page eq 'remote-access' || $mv_page eq 'configuration' || $mv_page eq 'credentials'}
  <section class="jm-vpn-section" data-mv-section="router-workspace">
    <div class="jm-vpn-section-head"><div><h3>My VPN Routers</h3><p>Configure your MikroTik router using copy-ready commands.</p></div></div>
    {if $mv_sites}
      <div class="jm-vpn-sites">
        {foreach $mv_sites as $s}
          <article class="jm-vpn-site">
            <div class="jm-vpn-site-head">
              <div><h4>{$s.name|escape}</h4><span>{$s.lan_cidr|escape}</span></div>
              <span class="jm-vpn-status {if $s.tunnel_status eq 'online'}active{else}muted{/if}">{if $s.status eq 'active' && $s.provisioning_state eq 'provisioned'}{$s.tunnel_status|default:'offline'|escape|capitalize}{else}{$s.status|escape|capitalize}{/if}</span>
            </div>
            {if $mv_page eq 'routers'}
            <div class="jm-vpn-details" data-mv-part="overview">
              <div><span>VPN IP</span><strong>{$s.vpn_address|escape}</strong></div>
              <div><span>Router LAN</span><strong>{$s.lan_cidr|escape}</strong></div>
              <div><span>Provisioning</span><strong>{$s.provisioning_state|escape}</strong></div>
              <div><span>Last Handshake</span><strong>{if $s.last_handshake}{$s.last_handshake|escape}{else}Waiting for router{/if}</strong></div>
            </div>
            {/if}
            {if $s.status eq 'active' && $s.provisioning_state eq 'provisioned'}
              {if $mv_page eq 'remote-access'}
              <div class="jm-vpn-remote-access" data-mv-part="remote">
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
                    <label class="jm-vpn-service-card"><span class="jm-vpn-service-name">Winbox</span><input class="jm-vpn-service-toggle" type="checkbox" name="enable_winbox" value="1" {if $s.enable_winbox}checked{/if} aria-label="Enable Winbox"><input class="jm-vpn-service-port" type="number" min="1" max="65535" name="router_winbox_port" value="{$s.router_winbox_port|default:28291}" placeholder="28291" aria-label="Winbox router port"></label>
                    <label class="jm-vpn-service-card"><span class="jm-vpn-service-name">SSH</span><input class="jm-vpn-service-toggle" type="checkbox" name="enable_ssh" value="1" {if $s.enable_ssh}checked{/if} aria-label="Enable SSH"><input class="jm-vpn-service-port" type="number" min="1" max="65535" name="router_ssh_port" value="{$s.router_ssh_port|default:22}" placeholder="22" aria-label="SSH router port"></label>
                    <label class="jm-vpn-service-card"><span class="jm-vpn-service-name">API</span><input class="jm-vpn-service-toggle" type="checkbox" name="enable_api" value="1" {if $s.enable_api}checked{/if} aria-label="Enable API"><input class="jm-vpn-service-port" type="number" min="1" max="65535" name="router_api_port" value="{$s.router_api_port|default:8728}" placeholder="8728" aria-label="API router port"></label>
                    <label class="jm-vpn-service-card"><span class="jm-vpn-service-name">HTTPS WebFig</span><input class="jm-vpn-service-toggle" type="checkbox" name="enable_webfig_https" value="1" {if $s.enable_webfig_https}checked{/if} aria-label="Enable HTTPS WebFig"><input class="jm-vpn-service-port" type="number" min="1" max="65535" name="router_webfig_https_port" value="{$s.router_webfig_https_port|default:443}" placeholder="443" aria-label="HTTPS WebFig router port"></label>
                  </div>
                  <button class="jm-vpn-button primary" type="submit">Save Service Settings</button>
                  <p class="jm-vpn-note">After saving, generate a fresh MikroTik command below and run it in RouterOS Terminal. HTTP WebFig is disabled; HTTPS only.</p>
                </form>
              </div>
            {/if}
              {/if}
            {if $mv_page eq 'credentials' || $mv_page eq 'configuration'}
            {if $s.status eq 'active' && $s.provisioning_state eq 'provisioned'}
              {if $mv_page eq 'credentials'}
                <div class="jm-vpn-credentials" data-mv-part="credentials">
                  <div><span>Router WireGuard Public Key</span><code>{$s.peer_public_key|escape}</code></div>
                  <p class="jm-vpn-note">Private key is generated and stored only on your MikroTik router. The Panel never displays or transmits it.</p>
                </div>
              {/if}
              {if $mv_page eq 'configuration'}
                <div class="jm-vpn-command-box" data-mv-part="configuration">
                  <div><strong>MikroTik Setup Commands</strong><p>RouterOS 7 required · No .rsc download needed</p></div>
                  <form method="post" action="{Text::url('managed-vpn/config-issue')}">
                    <input type="hidden" name="csrf_token" value="{$mv_csrf}">
                    <input type="hidden" name="site_id" value="{$s.id}">
                    <input type="hidden" name="format" value="routeros">
                    <button class="jm-vpn-button primary" type="submit"><i class="fa fa-terminal"></i> Generate Copy Commands</button>
                  </form>
                </div>
                <div class="jm-vpn-remote-pending"><i class="fa fa-info-circle"></i> Winbox / WebFig access will appear after the remote management route is verified for this router.</div>
              {/if}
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
            {/if}
          </article>
        {/foreach}
      </div>
    {else}
      <div class="jm-vpn-empty"><i class="fa fa-router"></i><strong>No router connected yet</strong><p>After purchasing a VPN plan, add your MikroTik router and LAN subnet below.</p></div>
    {/if}
  </section>

  {/if}
  {if $mv_page eq 'routers' && $mv_site_requests}
  {if $mv_site_requests}
    <section class="jm-vpn-section" data-mv-section="routers">
      <div class="jm-vpn-section-head"><div><h3>Site Provisioning Requests</h3><p>Track router setup and provisioning progress.</p></div></div>
      <div class="jm-vpn-table-wrap" role="region" aria-label="Scrollable table. Swipe horizontally to see all columns." tabindex="0"><table class="jm-vpn-table"><thead><tr><th>Router</th><th>LAN Subnet</th><th>Approval</th><th>Provisioning</th></tr></thead><tbody>
        {foreach $mv_site_requests as $request}
          <tr><td>{$request.site_name|escape}</td><td>{$request.lan_cidr|escape}</td><td>{$request.status|escape|capitalize}</td><td>{$request.provision_state|default:$request.provision_job_status|default:'Queued'|escape|capitalize}</td></tr>
        {/foreach}
      </tbody></table></div>
    </section>
  {/if}

  {/if}
  {if $mv_page eq 'configuration' && $mv_config_token}
  {if $mv_config_token}
    <section class="jm-vpn-section jm-vpn-copy-ready" data-mv-section="configuration">
      <div class="jm-vpn-section-head"><div><h3>Configuration is ready</h3><p>Secure one-time command access · expires in 5 minutes.</p></div><span class="jm-vpn-status active">READY</span></div>
      <form class="js-mv-generated-config" method="post" action="{Text::url('managed-vpn/config-copy')}">
        <input type="hidden" name="csrf_token" value="{$mv_csrf}">
        <input type="hidden" name="token" value="{$mv_config_token|escape}">
        <input type="hidden" name="format" value="routeros">
        <div class="jm-vpn-generated-toolbar"><span class="jm-vpn-generated-state" data-state="loading"><i class="fa fa-spinner fa-spin"></i> Generating RouterOS commands…</span><button class="jm-vpn-button primary js-mv-copy-generated" type="button" disabled><i class="fa fa-copy"></i> Copy Commands</button></div>
        <pre class="jm-vpn-generated-code" tabindex="0" aria-label="Generated MikroTik RouterOS commands"><code id="mv-generated-commands">Generating commands securely…</code></pre>
        <span class="jm-vpn-copy-status" aria-live="polite"></span>
      </form>
      <p class="jm-vpn-note">Commands are shown here and copied automatically when generated. If automatic copy is blocked, use Copy Commands. Open MikroTik Winbox → New Terminal → paste the commands. Run once only. Do not share this code.</p>
    </section>
  {/if}

  {/if}
  {if $mv_page eq 'routers' && $mv_customer_sub && $mv_customer_sub.status eq 'active' && $mv_can_create_site}
  {if $mv_customer_sub && $mv_customer_sub.status eq 'active' && $mv_can_create_site}
    <section class="jm-vpn-section" data-mv-section="routers">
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

  {/if}
  {if $mv_page eq 'subscription' && $mv_customer_payments}
  {if $mv_customer_payments}
    <section class="jm-vpn-section" data-mv-section="subscription">
      <div class="jm-vpn-section-head"><div><h3>Payment History</h3><p>Your Managed VPN wallet transactions.</p></div></div>
      <div class="jm-vpn-table-wrap" role="region" aria-label="Scrollable table. Swipe horizontally to see all columns." tabindex="0"><table class="jm-vpn-table"><thead><tr><th>Date</th><th>Packages</th><th>Amount</th><th>Method</th><th>Status</th></tr></thead><tbody>
        {foreach $mv_customer_payments as $payment}
          <tr><td>{$payment.created_at|escape}</td><td>{$payment.quantity|default:1|escape}</td><td>৳{$payment.amount|escape}</td><td>{$payment.payment_method|escape|capitalize}</td><td>{$payment.status|escape|capitalize}</td></tr>
        {/foreach}
      </tbody></table></div>
    </section>
  {/if}

  {/if}
  {if $mv_page eq 'activity'}
    <section class="jm-vpn-section" data-mv-section="activity">
      <div class="jm-vpn-section-head"><div><h3>Activity Logs</h3><p>Recent VPN changes and security events for your account.</p></div></div>
      {if $mv_events}
        <div class="jm-vpn-table-wrap" role="region" aria-label="Scrollable table. Swipe horizontally to see all columns." tabindex="0"><table class="jm-vpn-table"><thead><tr><th>Event</th><th>Details</th><th>Date</th></tr></thead><tbody>
        {foreach $mv_events as $event}<tr><td>{$event.event_type|escape|replace:'_':' '|capitalize}</td><td>{$event.details|escape}</td><td>{$event.created_at|escape}</td></tr>{/foreach}
        </tbody></table></div>
      {else}<div class="jm-vpn-empty"><i class="fa fa-history"></i><strong>No activity yet</strong><p>VPN events will appear here when your router or settings change.</p></div>{/if}
    </section>
  {/if}
</div>

<form id="mv-key-request" method="post" action="{Text::url('managed-vpn/key-reveal')}" hidden><input type="hidden" name="csrf_token" value="{$mv_csrf}"></form>
{if !$mv_ajax}<script>
{literal}
(function(){
  const root=document.querySelector('.jm-vpn-page');
  window.initManagedVpnPage=function(root){
    if(root){
    const page=root.dataset.mvPage||'dashboard';
    const titles={dashboard:'Overview',routers:'My Routers','remote-access':'Remote Access',configuration:'Router Configuration',credentials:'Router Credentials',subscription:'Subscription & Billing',activity:'Activity Logs'};
    const hero=root.querySelector('.jm-vpn-hero h2'); if(hero) hero.textContent='Managed Remote Access VPN';
    const workspacePages=['routers','remote-access','configuration','credentials'];
    root.querySelectorAll('[data-mv-section]').forEach(section=>{section.hidden=section.dataset.mvSection!==page && !(section.dataset.mvSection==='router-workspace' && workspacePages.includes(page));});
    const workspace=root.querySelector('[data-mv-section="router-workspace"]');
    if(workspace){
      const allowed={routers:['overview'],'remote-access':['remote'],configuration:['configuration'],credentials:['credentials']};
      const parts=allowed[page]||[];
      workspace.hidden=!Object.prototype.hasOwnProperty.call(allowed,page);
      workspace.querySelectorAll('[data-mv-part]').forEach(part=>{part.hidden=!parts.includes(part.dataset.mvPart);});
      workspace.querySelectorAll('.jm-vpn-site').forEach(site=>{site.hidden=parts.length>0&&!site.querySelector('[data-mv-part]:not([hidden])');});
      const heading=workspace.querySelector('.jm-vpn-section-head h3'); if(heading) heading.textContent=titles[page]||'My VPN Routers';
      const sub=workspace.querySelector('.jm-vpn-section-head p'); if(sub) sub.textContent=page==='remote-access'?'Manage Winbox, SSH, API and HTTPS WebFig endpoints per router.':page==='configuration'?'Generate and apply secure RouterOS commands.':page==='credentials'?'Review router identity and protected connection credentials.':'Your connected MikroTik sites and tunnel status.';
    }
    }
  };
  window.initManagedVpnPage(root);
  async function copyText(value){
    if(navigator.clipboard && window.isSecureContext){
      try{await navigator.clipboard.writeText(value);return;}catch(ignore){}
    }
    const area=document.createElement('textarea');area.value=value;area.setAttribute('readonly','');area.style.position='fixed';area.style.left='-9999px';area.style.top='0';document.body.appendChild(area);area.focus();area.select();
    const copied=document.execCommand('copy');area.remove();
    if(!copied) throw new Error('Clipboard permission is unavailable. Select and copy the text manually.');
    if(navigator.clipboard && typeof navigator.clipboard.readText==='function'){
      try{
        const verified=await navigator.clipboard.readText();
        if(verified!==value) throw new Error('The browser did not confirm the copied text. Use Copy Commands again or select the code manually.');
      }catch(error){
        if(error.message&&error.message.includes('did not confirm')) throw error;
        throw new Error('The browser blocked clipboard access. Allow clipboard permission or select the code manually.');
      }
    }
  }
  document.addEventListener('click',async function(event){
    const copy=event.target.closest('.js-mv-copy-endpoint'); if(!copy) return;
    try{await copyText(copy.dataset.copy||'');const old=copy.textContent;copy.textContent='Copied';setTimeout(()=>copy.textContent=old,1200);}catch(e){alert(e.message);}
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
        await copyText(key);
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
  window.initManagedVpnGeneratedConfig=function(root){
  const generatedForm=root ? root.querySelector('.js-mv-generated-config') : null;
  if(generatedForm){
    const output=generatedForm.querySelector('#mv-generated-commands');
    const state=generatedForm.querySelector('.jm-vpn-generated-state');
    const status=generatedForm.querySelector('.jm-vpn-copy-status');
    const copyButton=generatedForm.querySelector('.js-mv-copy-generated');
    let generatedText='';
    (async()=>{
      try{
        const text=await postText(generatedForm);
        if(!text.trim()) throw new Error('The server returned an empty command. Generate a fresh command and try again.');
        generatedText=text.trim();
        output.textContent=generatedText.replace(/;\s*/g,';\n').replace(/\s+}\s+do=\{/g,'\n} do={\n  ');
        state.dataset.state='ready'; state.innerHTML='<i class="fa fa-check-circle"></i> Commands generated';
        copyButton.disabled=false;
        try{
          await copyText(generatedText);
          status.textContent='✓ Commands copied automatically. Paste once into MikroTik Terminal.';
          status.classList.add('success');
          copyButton.innerHTML='<i class="fa fa-check"></i> Copied';
        }catch(copyError){
          status.textContent='Commands are ready. Automatic copy was blocked — use Copy Commands or select the code.';
          status.classList.add('error');
          copyButton.innerHTML='<i class="fa fa-copy"></i> Copy Commands';
        }
      }catch(error){
        output.textContent='Unable to generate commands. '+error.message;
        state.dataset.state='error'; state.innerHTML='<i class="fa fa-exclamation-circle"></i> Generation failed';
        status.textContent=error.message; status.classList.add('error');
      }
    })();
    copyButton.addEventListener('click',async()=>{
      if(!generatedText)return;
      try{
        await copyText(generatedText);
        status.textContent='✓ Commands copied. Paste once into MikroTik Terminal.';
        status.classList.remove('error'); status.classList.add('success');
        copyButton.innerHTML='<i class="fa fa-check"></i> Copied';
      }catch(error){status.textContent='Copy failed: '+error.message;status.classList.remove('success');status.classList.add('error');}
    });
  }
  };
  window.initManagedVpnGeneratedConfig(root);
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
      await copyText(text);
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
  let activeRequest=null;
  function setSidebarActive(url){
    const target=new URL(url,location.href);
    document.querySelectorAll('.sidebar-menu .treeview-menu a').forEach(a=>{
      const li=a.closest('li'); const same=new URL(a.href,location.href).searchParams.get('_route')===target.searchParams.get('_route');
      if(li)li.classList.toggle('active',same);
    });
    const parent=document.querySelector('.sidebar-menu > li.treeview:has(.treeview-menu a[href*="managed-vpn"])');
    if(parent){parent.classList.add('active','menu-open');}
  }
  async function navigateManagedVpn(url,replace=false){
    const key=new URL(url,location.href).href;
    if(activeRequest)activeRequest.abort();
    const controller=new AbortController(); activeRequest=controller;
    const current=document.querySelector('.jm-vpn-page');
    if(current){current.setAttribute('aria-busy','true');current.classList.add('is-loading');}
    try{
      const response=await fetch(key,{credentials:'same-origin',headers:{'X-MV-Ajax':'1','X-Requested-With':'XMLHttpRequest'},signal:controller.signal});
      if(!response.ok)throw new Error('Page could not be loaded ('+response.status+').');
      const html=await response.text();
      if(!html.includes('jm-vpn-page'))throw new Error('Unexpected response while loading Managed VPN.');
      const doc=new DOMParser().parseFromString(html,'text/html');
      const next=doc.querySelector('.jm-vpn-page');
      const live=document.querySelector('.jm-vpn-page');
      if(!next||!live)throw new Error('Managed VPN content is unavailable.');
      live.replaceWith(next);
      if(replace)history.replaceState({managedVpn:true},'',key);else history.pushState({managedVpn:true},'',key);
      setSidebarActive(key);
      window.initManagedVpnPage(next);
      window.initManagedVpnGeneratedConfig(next);
      document.dispatchEvent(new CustomEvent('jm:managed-vpn-loaded',{detail:{page:next.dataset.mvPage}}));
      window.scrollTo({top:0,behavior:'instant'});
    }catch(error){
      if(error.name!=='AbortError'){
        if(current){current.classList.remove('is-loading');current.removeAttribute('aria-busy');}
        if(window.Swal)Swal.fire({icon:'error',title:'Unable to load page',text:error.message});
        else alert(error.message);
      }
    }finally{if(activeRequest===controller)activeRequest=null;}
  }
  document.addEventListener('click',function(event){
    const link=event.target.closest('.sidebar-menu .treeview-menu a');
    if(!link||event.button!==0||event.metaKey||event.ctrlKey||event.shiftKey||event.altKey)return;
    const target=new URL(link.href,location.href);
    if(target.origin!==location.origin||!target.searchParams.get('_route')?.startsWith('managed-vpn/'))return;
    event.preventDefault();event.stopImmediatePropagation();navigateManagedVpn(target.href);
  },true);
  window.addEventListener('popstate',function(){
    if(new URL(location.href).searchParams.get('_route')?.startsWith('managed-vpn/'))navigateManagedVpn(location.href,true);
  });
  setSidebarActive(location.href);
})();
{/literal}
</script>{/if}
{if !$mv_ajax}{include file="customer/footer.tpl"}{/if}
