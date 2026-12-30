{include file="customer/header-public.tpl"}
<style>{literal}
.jm-vpn-public{max-width:1080px;margin:20px auto 50px;padding:0 14px;color:#172033}
.jm-vpn-public-hero{padding:34px 28px;border-radius:22px;background:linear-gradient(135deg,#101b33,#203c63);color:#fff;margin-bottom:24px}
.jm-vpn-public-hero h2{font-size:32px;font-weight:750;margin:0 0 12px}
.jm-vpn-public-hero p{font-size:16px;opacity:.86;max-width:700px}
.jm-vpn-public-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(245px,1fr));gap:16px}
.jm-vpn-public-card{border:1px solid #e3e8f0;border-radius:18px;background:#fff;padding:22px;box-shadow:0 8px 26px rgba(15,23,42,.06)}
.jm-vpn-public-card h3{font-size:20px;font-weight:700;margin:0 0 12px}
.jm-vpn-public-price{font-size:30px;font-weight:800;margin:12px 0}
.jm-vpn-public-meta{color:#65718a;font-size:13px;line-height:1.8}
.jm-vpn-public-btn{display:block;text-align:center;border-radius:10px;padding:12px 16px;background:#1769d2;color:#fff!important;font-weight:700;margin-top:18px}
.jm-vpn-public-note{color:#65718a;font-size:13px;line-height:1.7;margin-top:20px}
@media(max-width:600px){.jm-vpn-public-hero{padding:26px 20px}.jm-vpn-public-hero h2{font-size:26px}}
{/literal}</style>
<div class="jm-vpn-public">
  <section class="jm-vpn-public-hero">
    <div style="font-size:12px;letter-spacing:2px;font-weight:700;opacity:.8;margin-bottom:12px">JM BROADBAND · MANAGED NETWORK</div>
    <h2>JM Managed VPN</h2>
    <p>Secure remote management for your MikroTik router. Connect to your router and supported local network services without routing your normal internet traffic through the VPN.</p>
    <a class="jm-vpn-public-btn" style="display:inline-block;min-width:190px;background:#fff;color:#17365f!important" href="{Text::url('register')}">Create account to get started</a>
    <a style="color:#fff;margin-left:14px" href="{Text::url('login')}">Already registered? Login</a>
  </section>
  <h2 style="font-size:24px;font-weight:750;margin:0 0 16px">Choose a VPN package</h2>
  <div class="jm-vpn-public-grid">
    {foreach $vpn_public_plans as $p}
      <article class="jm-vpn-public-card">
        <h3>{$p.name|escape}</h3>
        <div class="jm-vpn-public-price">৳{$p.price|escape}</div>
        <div class="jm-vpn-public-meta">
          <div><strong>Validity:</strong> {$p.validity_days|escape} days</div>
          <div><strong>Router slots:</strong> 1 per package</div>
          <div><strong>Device limit:</strong> {$p.device_limit|escape}</div>
        </div>
        <p>{$p.description|default:'Secure MikroTik remote access'|escape}</p>
        <a class="jm-vpn-public-btn" href="{Text::url('register')}">Register &amp; Buy</a>
      </article>
    {foreachelse}
      <div class="jm-vpn-public-card">VPN packages are being prepared. Please check again soon.</div>
    {/foreach}
  </div>
  <p class="jm-vpn-public-note">After registration, sign in to your PHPNuxBill customer account, choose a package quantity, pay from your wallet, and add the same number of MikroTik routers. Online gateway payment will be available after an Admin configures a PHPNuxBill payment gateway.</p>
</div>
{include file="customer/footer-public.tpl"}
