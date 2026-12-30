<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0b1220">
    <title>{Lang::T('Login')} - {$_c['CompanyName']|escape}</title>
    <link rel="shortcut icon" href="{$app_url}/ui/ui/images/logo.png" type="image/x-icon">
    <link rel="stylesheet" href="{$app_url}/ui/ui/styles/bootstrap.min.css">
    <link rel="stylesheet" href="{$app_url}/ui/ui/styles/modern-AdminLTE.min.css">
    <style>{literal}
        :root{color-scheme:dark}
        *{box-sizing:border-box}
        body.login-page{min-height:100vh;margin:0;display:flex;align-items:center;justify-content:center;overflow:hidden;padding:28px 18px;background:#0b1220;color:#e8eef8;font-family:-apple-system,BlinkMacSystemFont,"SF Pro Display","SF Pro Text","Helvetica Neue",Arial,sans-serif;position:relative}
        body.login-page:before,body.login-page:after{content:"";position:fixed;z-index:0;pointer-events:none;border-radius:50%;filter:blur(2px);opacity:.55}
        body.login-page:before{width:520px;height:520px;top:-230px;left:-170px;background:radial-gradient(circle,rgba(45,115,220,.34),rgba(45,115,220,0) 68%);animation:ambientFloat 15s ease-in-out infinite alternate}
        body.login-page:after{width:580px;height:580px;right:-230px;bottom:-300px;background:radial-gradient(circle,rgba(16,185,129,.2),rgba(16,185,129,0) 68%);animation:ambientFloat 19s ease-in-out infinite alternate-reverse}
        .unified-login{position:relative;z-index:1;width:100%;max-width:410px;animation:cardEnter .75s cubic-bezier(.2,.75,.25,1) both}
        .login-brand{text-align:center;margin-bottom:25px;animation:fadeUp .8s .08s both}
        .brand-mark{width:42px;height:42px;margin:0 auto 14px;border:1px solid rgba(148,180,230,.28);border-radius:14px;display:grid;place-items:center;background:linear-gradient(145deg,rgba(59,130,246,.22),rgba(16,185,129,.12));box-shadow:0 8px 30px rgba(0,0,0,.18);color:#b9d5ff;font-size:19px;font-weight:800}
        .login-brand h2{font-size:23px;font-weight:700;letter-spacing:-.5px;color:#f8fbff;margin:0 0 7px}
        .login-brand p{font-size:12px;letter-spacing:1.7px;text-transform:uppercase;color:#8fa2bd;margin:0}
        .login-card{padding:34px 34px 29px;border:1px solid rgba(148,163,184,.18);border-radius:20px;background:linear-gradient(155deg,rgba(24,36,57,.96),rgba(15,25,42,.97));box-shadow:0 28px 90px rgba(0,0,0,.38),inset 0 1px 0 rgba(255,255,255,.045);backdrop-filter:blur(18px);animation:fadeUp .8s .16s both}
        .login-card h3{margin:0 0 8px;color:#f3f7ff;font-size:22px;font-weight:650;letter-spacing:-.45px}
        .login-subtitle{color:#91a2ba;font-size:13px;margin:0 0 27px}
        .login-card .form-group{margin-bottom:19px}
        .login-card label{display:block;margin-bottom:8px;color:#c8d4e5;font-size:12px;font-weight:600;letter-spacing:.25px}
        .login-card input.form-control,.login-card input.form-control:visited{height:49px;padding:0 14px;border-radius:10px;border:1px solid #d6dfeb;background:#fff!important;color:#172033!important;-webkit-text-fill-color:#172033!important;caret-color:#1d4ed8;opacity:1;box-shadow:none;transition:border-color .22s,box-shadow .22s,background .22s}
        .login-card input.form-control::placeholder{color:#8492a6!important;-webkit-text-fill-color:#8492a6!important;opacity:1}
        .login-card input.form-control:autofill,.login-card input.form-control:-webkit-autofill,.login-card input.form-control:-webkit-autofill:hover,.login-card input.form-control:-webkit-autofill:focus{-webkit-text-fill-color:#172033!important;box-shadow:0 0 0 1000px #fff inset!important;caret-color:#1d4ed8;border-color:#b9c9df!important}
        .login-card input.form-control:focus{border-color:#4b86e8!important;background:#fff!important;color:#172033!important;-webkit-text-fill-color:#172033!important;box-shadow:0 0 0 3px rgba(59,130,246,.16)}
        .btn-login{height:49px;margin-top:5px;border:1px solid rgba(147,197,253,.24);border-radius:10px;background:linear-gradient(105deg,#2563eb,#2877d8 55%,#168b83);color:#fff;font-size:13px;font-weight:700;letter-spacing:.25px;box-shadow:0 8px 22px rgba(37,99,235,.2);transition:transform .2s,box-shadow .2s,filter .2s}
        .btn-login:hover,.btn-login:focus{color:#fff;filter:brightness(1.1);transform:translateY(-2px);box-shadow:0 12px 28px rgba(37,99,235,.3)}
        .btn-login:active{transform:translateY(0)}
        .login-links{display:flex;justify-content:space-between;gap:12px;margin-top:22px;font-size:12px}
        .login-links a{color:#9fc4ff;text-decoration:none;transition:color .2s}
        .login-links a:hover{color:#fff;text-decoration:none}
        .login-footer{text-align:center;color:#63748d;font-size:11px;letter-spacing:.35px;margin-top:22px;animation:fadeUp .8s .3s both}
        .login-footer span{color:#8da1bd}
        @keyframes cardEnter{from{opacity:0;transform:translateY(18px) scale(.985)}to{opacity:1;transform:translateY(0) scale(1)}}
        @keyframes fadeUp{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:translateY(0)}}
        @keyframes ambientFloat{from{transform:translate3d(-12px,-8px,0) scale(.96)}to{transform:translate3d(18px,15px,0) scale(1.06)}}
        @media(max-width:480px){body.login-page{padding:22px 16px}.login-card{padding:29px 23px 25px}.login-brand h2{font-size:21px}}
        @media(prefers-reduced-motion:reduce){*,*:before,*:after{animation-duration:.01ms!important;animation-iteration-count:1!important;scroll-behavior:auto!important;transition-duration:.01ms!important}}
    {/literal}</style>
</head>
<body class="hold-transition login-page">
<div class="unified-login">
    <div class="login-brand">
        <div class="brand-mark" aria-hidden="true">J</div>
        <h2>{$_c['CompanyName']|escape}</h2>
        <p>Customer&nbsp; · &nbsp;Reseller&nbsp; · &nbsp;Admin</p>
    </div>
    <div class="login-card">
        <h3>Welcome back</h3>
        <p class="login-subtitle">Sign in to continue to your account.</p>
        {if isset($notify)}{$notify}{/if}
        <form action="{Text::url('admin/post')}" method="post" autocomplete="on">
            <input type="hidden" name="csrf_token" value="{$csrf_token}">
            <div class="form-group">
                <label for="unified-username">{Lang::T('Username')}</label>
                <input id="unified-username" type="text" required class="form-control" name="username" autocomplete="username" placeholder="Enter your username">
            </div>
            <div class="form-group">
                <label for="unified-password">{Lang::T('Password')}</label>
                <input id="unified-password" type="password" required class="form-control" name="password" autocomplete="current-password" placeholder="Enter your password">
            </div>
            <button type="submit" class="btn btn-login btn-block">{Lang::T('Login')} <span aria-hidden="true">→</span></button>
        </form>
        <div class="login-links">
            <a href="{Text::url('managed-vpn-public')}">Managed VPN Plans</a>
            <a href="{Text::url('forgot')}">{Lang::T('Forgot Password')}?</a>
            {if $_c['disable_registration'] != 'yes' && $_c['disable_registration'] != 'noreg'}<a href="{Text::url('register')}">{Lang::T('Register')}</a>{/if}
        </div>
    </div>
    <div class="login-footer">Protected access <span>·</span> JM Broadband</div>
</div>
</body>
</html>
