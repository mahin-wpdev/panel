<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{$_title} - {$_c['CompanyName']}</title>
    <link rel="shortcut icon" href="{$app_url}/ui/ui/images/logo.png" type="image/x-icon" />

    <script>
        var appUrl = '{$app_url}';
    </script>

    <link rel="stylesheet" href="{$app_url}/ui/ui/styles/bootstrap.min.css">
    <link rel="stylesheet" href="{$app_url}/ui/ui/fonts/ionicons/css/ionicons.min.css">
    <link rel="stylesheet" href="{$app_url}/ui/ui/fonts/font-awesome/css/font-awesome.min.css">
    <link rel="stylesheet" href="{$app_url}/ui/ui/styles/modern-AdminLTE.min.css">
    <link rel="stylesheet" href="{$app_url}/ui/ui/styles/select2.min.css" />
    <link rel="stylesheet" href="{$app_url}/ui/ui/styles/select2-bootstrap.min.css" />
    <link rel="stylesheet" href="{$app_url}/ui/ui/styles/sweetalert2.min.css" />
    <link rel="stylesheet" href="{$app_url}/ui/ui/styles/plugins/pace.css" />
    <link rel="stylesheet" href="{$app_url}/ui/ui/summernote/summernote.min.css" />
    <link rel="stylesheet" href="{$app_url}/ui/ui/styles/phpnuxbill.css?2026.12.27-admin-sidebar-scroll1" />
    <link rel="stylesheet" href="{$app_url}/ui/ui/styles/7.css" />

    <script src="{$app_url}/ui/ui/scripts/jquery.min.js"></script>
    <script src="{$app_url}/ui/ui/scripts/sweetalert2.all.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@3.5.1/dist/chart.min.js"></script>
    <style>
        {literal}
        .main-footer{color:#cbd5e1}
        .main-footer a{color:#93c5fd;text-decoration:underline;text-underline-offset:2px}
        .main-footer a:hover,.main-footer a:focus{color:#bfdbfe}
        body.reseller-ui .content-wrapper{background:#f4f7fb}
        body.reseller-ui .content-header{padding:18px 22px 8px}
        body.reseller-ui .content{padding:12px 22px 24px}
        body.reseller-ui .content .box{border:1px solid #e5ebf2;border-top:3px solid #d7e2ef;border-radius:12px;box-shadow:0 5px 18px rgba(26,45,70,.055);overflow:hidden}
        body.reseller-ui .content .box-primary{border-top-color:#3c8dbc}
        body.reseller-ui .content .box-success{border-top-color:#00a65a}
        body.reseller-ui .content .box-info{border-top-color:#00c0ef}
        body.reseller-ui .content .box-warning{border-top-color:#f39c12}
        body.reseller-ui .content .box-header{padding:15px 18px;border-bottom:1px solid #edf1f5}
        body.reseller-ui .content .box-body{padding:18px}
        body.reseller-ui .content .box-footer{padding:14px 18px;background:#fafbfd;border-top:1px solid #edf1f5}
        body.reseller-ui .content .form-control{border-radius:7px;box-shadow:none;border-color:#dce4ed;min-height:38px}
        body.reseller-ui .content .btn{border-radius:7px;font-weight:600}
        body.reseller-ui .content .table{margin-bottom:0}
        body.reseller-ui .content .table>thead>tr>th{background:#f5f8fc;color:#43536a;border-bottom:1px solid #e4ebf3}
        body.reseller-ui .content .table>tbody>tr:hover{background:#f8fbff}
        body.reseller-ui .reseller-wallet-topbar>a{display:flex!important;align-items:center;gap:7px;padding:0 13px!important;margin:8px 6px;border:1px solid rgba(255,255,255,.2);border-radius:9px;background:rgba(255,255,255,.1);color:#fff!important;min-height:34px}
        body.reseller-ui .reseller-wallet-topbar>a:hover{background:rgba(255,255,255,.18)}
        body.reseller-ui .reseller-wallet-topbar .wallet-amount{font-weight:700;font-variant-numeric:tabular-nums}
        body.reseller-ui .reseller-wallet-topbar .wallet-caption{font-size:11px;opacity:.8}
        @media(max-width:767px){body.reseller-ui .reseller-wallet-topbar>a{padding:0 8px!important;margin:8px 2px;gap:4px}body.reseller-ui .reseller-wallet-topbar .wallet-caption{display:none}}
        body.reseller-ui .main-sidebar .sidebar-menu>li>a{padding-top:12px;padding-bottom:12px}
        body.reseller-ui .main-sidebar .treeview-menu>li>a{padding-top:9px;padding-bottom:9px}
        body.reseller-ui .sidebar-menu>li:not(.reseller-nav-item){display:none!important}
        body.reseller-ui .sidebar-menu>li.reseller-nav-item{display:block!important}
        body.reseller-ui .sidebar-menu>li.reseller-nav-item .treeview-menu{display:none}
        body.reseller-ui .sidebar-menu>li.reseller-nav-item.active.menu-open>.treeview-menu{display:block}
        @media(max-width:767px){body.reseller-ui .content{padding:8px 10px 18px}body.reseller-ui .content .box-body{padding:13px}body.reseller-ui .content-header{padding:12px 12px 4px}}
        {/literal}
    </style>
    <link rel="stylesheet" href="{$app_url}/ui/ui/styles/jm-premium-ui.css?2026.12.23-grid-responsive-v2" />
    {if isset($xheader)}
        {$xheader}
    {/if}

</head>

<body class="hold-transition modern-skin-dark sidebar-mini {if $_kolaps}sidebar-collapse{/if} {if $_admin['user_type'] eq 'Agent'}reseller-ui{/if}">
    <div class="wrapper">
        <header class="main-header">
            <a href="{Text::url('dashboard')}" class="logo">
                <span class="logo-mini"><b>N</b>uX</span>
                <span class="logo-lg">{$_c['CompanyName']}</span>
            </a>
            <nav class="navbar navbar-static-top">
                <a href="#" class="sidebar-toggle" data-toggle="push-menu" role="button" onclick="return setKolaps()">
                    <span class="sr-only">Toggle navigation</span>
                </a>
                <div class="navbar-custom-menu">
                    <ul class="nav navbar-nav">
                        {if $_admin['user_type'] eq 'Agent' && isset($reseller_topbar_available)}
                        <li class="reseller-wallet-topbar"><a href="{Text::url('reseller/wallet/overview')}" title="Available wallet balance. Reserved: {Lang::moneyFormat($reseller_topbar_reserved|default:0)}"><i class="fa fa-money"></i><span class="wallet-caption">Wallet</span><span class="wallet-amount">{Lang::moneyFormat($reseller_topbar_available)}</span></a></li>
                        {/if}
                        <li class="search-menu-item">
                            <div class="wrap">
                                <button type="button" id="openSearch" class="search" aria-label="Open search" title="Open search"><i class="fa fa-search x2" aria-hidden="true"></i></button>
                            </div>
                            <div id="searchOverlay" class="search-overlay">
                                <div class="search-container">
                                    <label class="sr-only" for="searchTerm">{Lang::T('Search Users')}</label>
                                    <input type="text" id="searchTerm" class="searchTerm"
                                        placeholder="{Lang::T('Search Users')}" autocomplete="off">
                                    <div id="searchResults" class="search-results" aria-live="polite">
                                        <!-- Search results will be displayed here -->
                                    </div>
                                    <button type="button" id="closeSearch" class="cancelButton">{Lang::T('Cancel')}</button>
                                </div>
                            </div>
                        </li>
                        <li>
                            <a class="toggle-container" href="#">
                                <i class="toggle-icon" id="toggleIcon">🌜</i>
                            </a>
                        </li>
                        <li class="dropdown user user-menu">
                            <a href="#" class="dropdown-toggle" data-toggle="dropdown">
                                <img src="{$app_url}/{$UPLOAD_PATH}{$_admin['photo']}.thumb.jpg"
                                    onerror="this.src='{$app_url}/{$UPLOAD_PATH}/admin.default.png'" class="user-image"
                                    alt="Avatar">
                                <span class="hidden-xs">{$_admin['fullname']}</span>
                            </a>
                            <ul class="dropdown-menu">
                                <li class="user-header">
                                    <img src="{$app_url}/{$UPLOAD_PATH}{$_admin['photo']}.thumb.jpg"
                                        onerror="this.src='{$app_url}/{$UPLOAD_PATH}/admin.default.png'" class="img-circle"
                                        alt="Avatar">
                                    <p>
                                        {$_admin['fullname']}
                                        <small>{Lang::T($_admin['user_type'])}</small>
                                    </p>
                                </li>
                                <li class="user-body">
                                    <div class="row">
                                        <div class="col-xs-7 text-center text-sm">
                                            <a href="{if $_admin['user_type'] eq 'Agent'}{Text::url('reseller/security')}{else}{Text::url('settings/change-password')}{/if}"><i
                                                    class="ion ion-settings"></i>
                                                {if $_admin['user_type'] eq 'Agent'}Account Security{else}{Lang::T('Change Password')}{/if}</a>
                                        </div>
                                        <div class="col-xs-5 text-center text-sm">
                                            <a href="{if $_admin['user_type'] eq 'Agent'}{Text::url('reseller/settings')}{else}{Text::url('settings/users-view/', $_admin['id'])}{/if}">
                                                <i class="ion ion-person"></i> {if $_admin['user_type'] eq 'Agent'}My Settings{else}{Lang::T('My Account')}{/if}</a>
                                        </div>
                                    </div>
                                </li>
                                <li class="user-footer">
                                    <div class="pull-right">
                                        <a href="{Text::url('logout')}" class="btn btn-default btn-flat"><i
                                                class="ion ion-power"></i> {Lang::T('Logout')}</a>
                                    </div>
                                </li>
                            </ul>
                        </li>
                    </ul>
                </div>
            </nav>
        </header>
        <aside class="main-sidebar">
            <section class="sidebar">
                <div class="sidebar-menu-search">
                    <label class="sr-only" for="sidebarMenuSearch">Search navigation menu</label>
                    <div class="input-group">
                        <span class="input-group-addon"><i class="fa fa-search" aria-hidden="true"></i></span>
                        <input type="search" id="sidebarMenuSearch" class="form-control"
                            placeholder="Search menu..." autocomplete="off" aria-label="Search navigation menu">
                    </div>
                </div>
                {if $_admin['user_type'] eq 'Agent'}
                <style>{literal}.sidebar-menu > li.agent-hide{display:none!important}{/literal}</style>
                {/if}
                <script>{literal}
                (function () {
                    function initAdminNavigation() {
                    // Connect visible form labels to their controls for assistive technology.
                    var formControls = document.querySelectorAll('input:not([type=hidden]):not([type=submit]):not([type=button]), select, textarea');
                    formControls.forEach(function (control, index) {
                        if ((control.labels && control.labels.length) || control.getAttribute('aria-label') || control.getAttribute('aria-labelledby')) return;
                        var group = control.closest('.form-group');
                        var labels = group ? group.querySelectorAll('label') : [];
                        var groupControls = group ? group.querySelectorAll('input:not([type=hidden]):not([type=submit]):not([type=button]), select, textarea') : [];
                        if (labels.length === 1 && groupControls.length === 1) {
                            if (!control.id) control.id = 'jm-a11y-field-' + index;
                            labels[0].htmlFor = control.id;
                        }
                        if (!control.labels || !control.labels.length) {
                            var fallbackName = control.getAttribute('placeholder') || control.getAttribute('name') || control.id || 'Form control';
                            fallbackName = fallbackName === 'reseller_id' ? 'Reseller' : fallbackName.replace(/[_-]+/g, ' ').replace(/\s+/g, ' ').trim();
                            control.setAttribute('aria-label', fallbackName);
                        }
                    });
                    var openSearchButton = document.getElementById('openSearch');
                    if (openSearchButton && !openSearchButton.getAttribute('aria-label')) openSearchButton.setAttribute('aria-label', 'Open search');

                    var role = document.body.classList.contains('reseller-ui') ? 'agent' : 'admin';
                    var menu = document.querySelector('.sidebar-menu');
                    if (!menu) return;
                    // Keep exactly one navigation branch open at a time. Use AdminLTE's
                    // native accordion so sibling menus close with its slide animation.
                    menu.setAttribute('data-accordion', 'true');
                    menu.setAttribute('data-animation-speed', '280');

                    // Preserve legacy page anchors used by the reseller administration screens.
                    var boxIds = {'Create / Update Reseller':'reseller-config','Allowed Packages by Reseller':'package-management','Manual Profit Settlement':'profit-settlement'};
                    document.querySelectorAll('.box').forEach(function (box) {
                        var heading = box.querySelector('.box-title');
                        if (heading && boxIds[heading.textContent.trim()]) box.id = boxIds[heading.textContent.trim()];
                    });
                    if (location.hash) {
                        var target = document.getElementById(location.hash.slice(1));
                        if (target) setTimeout(function () { target.scrollIntoView({behavior:'smooth', block:'start'}); }, 80);
                    }

                    // Agent accounts are restricted server-side to reseller pages and the reseller-wallet plugin.
                    if (role === 'agent') {
                        Array.prototype.forEach.call(menu.querySelectorAll('a[href*="_route=plugin/"]'), function (link) {
                            var item = link.closest('li');
                            if (link.href.indexOf('_route=plugin/reseller_wallets') === -1 && link.href.indexOf('_route=plugin/jm_expired_portal_reseller') === -1) {
                                if (item) item.remove();
                            } else if (item) {
                                item.classList.add('reseller-nav-item');
                            }
                        });
                    }

                    // Rebuild the Admin sidebar from a page-level route inventory.
                    // Agent navigation remains on its existing markup and logic.
                    if (role === 'admin') {
                        function directLink(item) {
                            return Array.prototype.find.call(item.children, function (child) { return child.tagName === 'A'; });
                        }
                        function routeDetails(link) {
                            if (!link) return {route:'', href:'', hash:''};
                            var href = link.getAttribute('href') || '';
                            var match = href.match(/[?&]_route=([^&#]+)/);
                            return {route:match ? decodeURIComponent(match[1]).toLowerCase() : '', href:href, hash:link.hash || ''};
                        }
                        function labelOf(item) {
                            var link = directLink(item);
                            return link ? link.textContent.replace(/\s+/g, ' ').trim() : '';
                        }
                        var leafItems = Array.prototype.filter.call(menu.querySelectorAll('li'), function (item) {
                            var link = directLink(item);
                            if (!link || item.querySelector(':scope > ul')) return false;
                            var info = routeDetails(link);
                            if (!info.route) return false;
                            if (info.route === 'dashboard' && info.href.slice(-1) === '#' && !/dashboard/i.test(labelOf(item))) return false;
                            return true;
                        });
                        var pages = [];
                        var seenHrefs = Object.create(null);
                        leafItems.forEach(function (item) {
                            var link = directLink(item);
                            var info = routeDetails(link);
                            var key = info.href.replace(/&amp;/g, '&');
                            if (seenHrefs[key]) return;
                            seenHrefs[key] = true;
                            pages.push({el:item, link:link, route:info.route, href:info.href, hash:info.hash, label:labelOf(item)});
                        });
                        function addPage(route, label, icon, extraParams) {
                            var dashboard = pages.find(function (p) { return p.route === 'dashboard'; });
                            var base = dashboard ? dashboard.href : (location.pathname + '?_route=dashboard');
                            var url = new URL(base, location.href);
                            url.searchParams.set('_route', route);
                            if (extraParams) Object.keys(extraParams).forEach(function (key) { url.searchParams.set(key, extraParams[key]); });
                            url.hash = '';
                            var href = url.pathname + url.search.replace(/%2F/gi, "/");
                            if (pages.some(function (p) { return p.href === href; })) return;
                            var li = document.createElement('li');
                            var a = document.createElement('a');
                            a.href = href;
                            var i = document.createElement('i');
                            i.className = icon || 'fa fa-circle-o';
                            var span = document.createElement('span');
                            span.textContent = label;
                            a.appendChild(i); a.appendChild(span); li.appendChild(a);
                            pages.push({el:li, link:a, route:route, href:a.getAttribute('href'), hash:'', label:label});
                        }
                        // Restore dedicated navigation entries that were hidden because dashboard cards offered shortcuts.
                        addPage('reseller/resellers', 'Reseller List', 'fa fa-handshake-o');
                        addPage('reseller/resellers/add', 'Add Reseller', 'fa fa-user-plus');
                        addPage('reseller/resellers', 'Suspended Resellers', 'fa fa-ban', {status:'suspended'});
                        addPage('reseller/ownership', 'Customer Ownership', 'fa fa-users');
                        addPage('reseller/packages', 'Package Management', 'fa fa-cubes');
                        addPage('reseller/payment-review', 'All Payment History', 'fa fa-list-alt');
                        addPage('olts', 'OLT List', 'fa fa-server');
                        addPage('onus', 'All ONU', 'fa fa-sitemap');
                        addPage('customers/list', 'Customer List', 'fa fa-user');
                        addPage('managed-vpn', 'Managed Remote Access VPN', 'fa fa-shield');
                        addPage('coupons', 'Coupons', 'fa fa-ticket');
                        addPage('plan/deposit', 'Refill Balance', 'fa fa-credit-card');
                        addPage('services/balance', 'Balance Plans', 'fa fa-balance-scale');
                        // Recompute the active leaf from the actual URL. Legacy PHP menu
                        // flags can mark several unrelated pages active at once after routes
                        // are regrouped, which leaves multiple categories expanded on load.
                        var currentUrl = new URL(location.href);
                        var currentRoute = (currentUrl.searchParams.get('_route') || 'dashboard').toLowerCase();
                        function activeScore(page) {
                            var pageUrl = new URL(page.href, location.href);
                            var score = 0;
                            pageUrl.searchParams.forEach(function (value, key) {
                                if (key === '_route') return;
                                score += currentUrl.searchParams.get(key) === value ? 10 : -100;
                            });
                            if (page.hash && page.hash === currentUrl.hash) score += 20;
                            return score;
                        }
                        pages.forEach(function (page) { page.el.classList.remove('active', 'menu-open'); });
                        var activePages = pages.filter(function (page) { return page.route === currentRoute; });
                        activePages.sort(function (a, b) { return activeScore(b) - activeScore(a); });
                        if (activePages.length) activePages[0].el.classList.add('active');

                        function matches(page, routes) { return routes.indexOf(page.route) !== -1; }
                        function categoryFor(page) {
                            var r = page.route;
                            if (r === 'dashboard') return 'dashboard';
                            if (r === 'managed-vpn') return 'network';
                            if (matches(page, ['customers','customers/list','reseller/ownership','plan/list','plan/refill','plan/recharge'])) return 'customers';
                            if (matches(page, ['reseller/packages','coupons','plan/voucher','plan/deposit','services/balance','services/hotspot','services/pppoe','services/vpn','bandwidth/list'])) return 'plans';
                            if (r.indexOf('reseller/wallets/') === 0) return 'wallet';
                            if (r === 'reseller/dashboard' || r.indexOf('reseller/resellers') === 0) return 'resellers';
                            if (r === 'reseller/wallets' && page.hash === '#payment-defaults') return 'payments';
                            if (r === 'reseller/payment-review') return 'payments';
                            if (matches(page, ['routers','pool/list','pool/port','odp','olts','olts/add','onus','onus/unassigned','onus/los','maps/customer','maps/routers','maps/odp'])) return 'network';
                            if (matches(page, ['message/send','message/send_bulk','appnotifications/send','reseller/templates','reseller/queue-monitor','reseller/sms-history','reseller/notifications','logs/sms-center'])) return 'communication';
                            if (matches(page, ['reports','reports/activation','reseller/audit','reseller/activity','reseller/security-management','logs/list','logs/message','logs/sms-audit'])) return 'reports';
                            if (r.indexOf('settings/') === 0 || matches(page, ['customfield','widgets','paymentgateway','pluginmanager','plugin/reseller_wallets','plugin/jm_expired_portal_admin']) || r.indexOf('pages/') === 0) return 'settings';
                            if (r === 'community') return 'more';
                            return 'more';
                        }
                        var groups = {
                            customers:[], plans:[], resellers:[], wallet:[], payments:[], network:[], communication:[], reports:[], settings:[], more:[]
                        };
                        pages.forEach(function (page) {
                            if (page.route === 'dashboard') return;
                            groups[categoryFor(page)].push(page);
                        });
                        function orderPages(list, routes) {
                            list.sort(function (a,b) {
                                var ai = routes.indexOf(a.route), bi = routes.indexOf(b.route);
                                if (ai < 0) ai = 999; if (bi < 0) bi = 999;
                                return ai - bi || a.label.localeCompare(b.label);
                            });
                        }
                        orderPages(groups.customers, ['customers','reseller/ownership','plan/list','plan/refill','plan/recharge']);
                        orderPages(groups.plans, ['reseller/packages','services/balance','services/hotspot','services/pppoe','services/vpn','bandwidth/list','coupons','plan/voucher','plan/deposit']);
                        orderPages(groups.resellers, ['reseller/dashboard','reseller/resellers','reseller/resellers/add']);
                        orderPages(groups.wallet, ['reseller/wallets/overview','reseller/wallets/resellers','reseller/payment-review','reseller/wallets/transactions','reseller/wallets/commission-settings','reseller/wallets/commission-reports','reseller/wallets/payment-gateways']);
                        orderPages(groups.payments, ['reseller/payment-review','reseller/wallets']);
                        orderPages(groups.communication, ['logs/sms-center','message/send','message/send_bulk','appnotifications/send','reseller/notifications','reseller/templates','reseller/queue-monitor','reseller/sms-history']);
                        orderPages(groups.reports, ['reports','reports/activation','reseller/audit','reseller/activity','reseller/security-management','logs/list','logs/message','logs/sms-audit']);
                        function makeGroup(title, icon, list, extraClass) {
                            var li = document.createElement('li');
                            li.className = 'treeview menu-new-category' + (extraClass ? ' ' + extraClass : '');
                            var a = document.createElement('a'); a.href = '#';
                            var i = document.createElement('i'); i.className = icon;
                            var span = document.createElement('span'); span.textContent = title;
                            var right = document.createElement('span'); right.className = 'pull-right-container';
                            var arrow = document.createElement('i'); arrow.className = 'fa fa-angle-left pull-right'; right.appendChild(arrow);
                            a.appendChild(i); a.appendChild(span); a.appendChild(right);
                            var ul = document.createElement('ul'); ul.className = 'treeview-menu';
                            list.forEach(function (entry) { ul.appendChild(entry.el); });
                            li.appendChild(a); li.appendChild(ul);
                            if (ul.querySelector('li.active')) li.classList.add('active');
                            return li;
                        }
                        function makeSubgroup(title, icon, list) { return makeGroup(title, icon, list, 'menu-new-subcategory'); }
                        // Keep SMS Gateway sections nested under Settings & Website > JM SMS Gateway.
                        var smsGatewayPages = groups.settings.filter(function (page) { return page.route === 'settings/sms-gateway'; });
                        groups.settings = groups.settings.filter(function (page) { return page.route !== 'settings/sms-gateway'; });
                        if (smsGatewayPages.length) groups.settings.push({el:makeSubgroup('JM SMS Gateway','fa fa-mobile',smsGatewayPages)});
                        // Build the two-level network hierarchy without changing any page URL.
                        var netEquipment = [], fiber = [], maps = [];
                        groups.network.forEach(function (page) {
                            if (matches(page, ['routers','pool/list','pool/port'])) netEquipment.push(page);
                            else if (matches(page, ['olts','olts/add','onus','onus/unassigned','onus/los','odp'])) fiber.push(page);
                            else maps.push(page);
                        });
                        groups.network = [];
                        if (netEquipment.length) groups.network.push({el:makeSubgroup('Network Equipment','fa fa-server',netEquipment)});
                        if (fiber.length) groups.network.push({el:makeSubgroup('Fiber Network','fa fa-sitemap',fiber)});
                        if (maps.length) groups.network.push({el:makeSubgroup('Network Maps','fa fa-map',maps)});
                        // Keep all Static Pages together as a nested item inside Settings.
                        var staticPages = groups.settings.filter(function (page) { return page.route && page.route.indexOf('pages/') === 0; });
                        groups.settings = groups.settings.filter(function (page) { return !page.route || page.route.indexOf('pages/') !== 0; });
                        if (staticPages.length) groups.settings.push({el:makeSubgroup('Static Pages','fa fa-file-text-o',staticPages)});
                        var dashboardPage = pages.find(function (p) { return p.route === 'dashboard'; });
                        while (menu.firstChild) menu.removeChild(menu.firstChild);
                        if (dashboardPage) menu.appendChild(dashboardPage.el);
                        [
                            ['Customer Management','fa fa-users',groups.customers],
                            ['Plans & Services','fa fa-cubes',groups.plans],
                            ['Reseller Management','fa fa-sitemap',groups.resellers],
                            ['Wallet & Commission','fa fa-money',groups.wallet],
                            ['Payments','fa fa-credit-card',groups.payments],
                            ['Network & Infrastructure','fa fa-globe',groups.network],
                            ['Communication','fa fa-comments',groups.communication],
                            ['Reports & Security','fa fa-line-chart',groups.reports],
                            ['Settings & Website','fa fa-cog',groups.settings],
                            ['More','fa fa-ellipsis-h',groups.more]
                        ].forEach(function (definition) {
                            // Do not render an empty category or a subgroup with no real route link.
                            var usableEntries = definition[2].filter(function (entry) {
                                var links = entry.el.querySelectorAll('a[href]');
                                return Array.prototype.some.call(links, function (link) {
                                    var href = link.getAttribute('href') || '';
                                    return href !== '#' && /[?&]_route=[^&#]+/.test(href);
                                });
                            });
                            if (usableEntries.length) menu.appendChild(makeGroup(definition[0],definition[1],usableEntries));
                        });
                        // Expose only the custom navigation after legacy items are replaced.
                        menu.classList.add('menu-ready');
                    }
                    }
                    // AJAX page swaps may evaluate this script after DOMContentLoaded.
                    if (document.readyState === 'loading') {
                        document.addEventListener('DOMContentLoaded', initAdminNavigation);
                    } else {
                        initAdminNavigation();
                    }
                })();
                {/literal}</script>
                <ul class="sidebar-menu" data-widget="tree">
                    <li class="{if $_admin['user_type'] eq 'Agent'}reseller-nav-item {/if}{if $_system_menu eq 'dashboard' }active{/if}">
                        <a href="{if $_admin['user_type'] eq 'Agent'}{Text::url('reseller')}{else}{Text::url('dashboard')}{/if}">
                            <i class="ion ion-monitor"></i>
                            <span>{Lang::T('Dashboard')}</span>
                        </a>
                    </li>
                    {$_MENU_AFTER_DASHBOARD}
                    {if $_admin['user_type'] eq 'Agent'}
                    <li class="reseller-nav-item {if $_routes[0] eq 'managed-vpn'}active{/if}"><a href="{Text::url('managed-vpn')}"><i class="fa fa-shield"></i><span>Managed Remote Access VPN</span></a></li>

                    <li class="reseller-nav-item treeview {if $_routes[0] eq 'reseller' && in_array($_routes[1],['customers','customer-add','customer-save','customer-view','customer-edit','customer-update','customer-suspend','customer-activate','customer-archive','customer-recharge','customer-extend-expiry','customer-wallet','live-status','traffic','invoice'])}active{/if}">
                        <a href="#"><i class="fa fa-users"></i><span>Customer Management</span><span class="pull-right-container"><i class="fa fa-angle-left pull-right"></i></span></a>
                        <ul class="treeview-menu">
                            <li class="{if $_routes[0] eq 'reseller' && in_array($_routes[1],['customers','customer-view','customer-edit','customer-update','customer-suspend','customer-activate','customer-archive','customer-recharge','customer-extend-expiry','customer-wallet','live-status','traffic','invoice'])}active{/if}"><a href="{Text::url('reseller/customers')}"><i class="fa fa-address-book"></i> My Customers</a></li>
                            {if $reseller_can_customer_create}<li class="{if $_routes[0] eq 'reseller' && $_routes[1] eq 'customer-add'}active{/if}"><a href="{Text::url('reseller/customer-add')}"><i class="fa fa-user-plus"></i> Add Customer</a></li>{/if}
                        </ul>
                    </li>

                    <li class="reseller-nav-item treeview {if $_routes[0] eq 'reseller' && (in_array($_routes[1],['wallet-bkash','wallet-nagad','wallet-rocket']) || in_array($_routes[1],['wallet','report']))}active{/if}">
                        <a href="#"><i class="fa fa-credit-card"></i><span>Wallet &amp; Payments</span><span class="pull-right-container"><i class="fa fa-angle-left pull-right"></i></span></a>
                        <ul class="treeview-menu">
                            <li class="{if $_routes[0] eq 'reseller' && $_routes[1] eq 'wallet' && (!isset($_routes[2]) || $_routes[2] eq 'overview')}active{/if}"><a href="{Text::url('reseller/wallet/overview')}"><i class="fa fa-dashboard"></i> Wallet Overview</a></li>
                            <li class="{if $_routes[0] eq 'reseller' && $_routes[1] eq 'wallet' && $_routes[2] eq 'add-funds'}active{/if}"><a href="{Text::url('reseller/wallet/add-funds')}"><i class="fa fa-plus-circle"></i> Add Funds</a></li>
                            <li class="{if $_routes[0] eq 'reseller' && $_routes[1] eq 'wallet' && $_routes[2] eq 'transactions'}active{/if}"><a href="{Text::url('reseller/wallet/transactions')}"><i class="fa fa-list"></i> Wallet Transactions</a></li>
                            <li class="{if $_routes[0] eq 'reseller' && $_routes[1] eq 'report'}active{/if}"><a href="{Text::url('reseller/report')}"><i class="fa fa-line-chart"></i> Top-up Bonus Report</a></li>
                            <li class="{if $_routes[0] eq 'reseller' && $_routes[1] eq 'wallet-bkash'}active{/if}"><a href="{Text::url('reseller/wallet-bkash')}"><i class="fa fa-credit-card"></i> bKash</a></li>
                            <li class="{if $_routes[0] eq 'reseller' && $_routes[1] eq 'wallet-nagad'}active{/if}"><a href="{Text::url('reseller/wallet-nagad')}"><i class="fa fa-credit-card"></i> Nagad</a></li>
                            <li class="{if $_routes[0] eq 'reseller' && $_routes[1] eq 'wallet-rocket'}active{/if}"><a href="{Text::url('reseller/wallet-rocket')}"><i class="fa fa-credit-card"></i> Rocket</a></li>
                            {$_MENU_AFTER_PAYMENTGATEWAY}
                        </ul>
                    </li>

                    <li class="reseller-nav-item treeview {if $_routes[0] eq 'reseller' && in_array($_routes[1],['whatsapp-log','templates','sms-history','sms-queue','notifications','notification-approvals','notification-logs'])}active{/if}">
                        <a href="#"><i class="fa fa-comments"></i><span>Communication</span><span class="pull-right-container"><i class="fa fa-angle-left pull-right"></i></span></a>
                        <ul class="treeview-menu">
                            <li class="{if $_routes[0] eq 'reseller' && $_routes[1] eq 'notifications'}active{/if}"><a href="{Text::url('reseller/notifications')}"><i class="fa fa-bell"></i> Notifications</a></li>
                            {if in_array($admin.user_type,['SuperAdmin','Admin'])}<li class="{if $_routes[0] eq 'reseller' && in_array($_routes[1],['notification-approvals','notification-logs'])}active{/if}"><a href="{Text::url('reseller/notification-approvals')}"><i class="fa fa-check-circle"></i> Notification Approval & Logs</a></li>{/if}
                            <li class="{if $_routes[0] eq 'reseller' && $_routes[1] eq 'whatsapp-log'}active{/if}"><a href="{Text::url('reseller/whatsapp-log')}"><i class="fa fa-whatsapp"></i> WhatsApp History</a></li>

                            <li class="{if $_routes[0] eq 'reseller' && $_routes[1] eq 'sms-queue'}active{/if}"><a href="{Text::url('reseller/sms-queue')}"><i class="fa fa-tasks"></i> JM SMS Gateway Queue</a></li>
                            <li class="{if $_routes[0] eq 'reseller' && $_routes[1] eq 'sms-history'}active{/if}"><a href="{Text::url('reseller/sms-history')}"><i class="fa fa-history"></i> Message History</a></li>
                        </ul>
                    </li>
                    <li class="reseller-nav-item treeview {if $_routes[0] eq 'reseller' && in_array($_routes[1],['settings','security','templates'])}active{/if}{if $_routes[0] eq 'plugin' && $_routes[1] eq 'jm_expired_portal_reseller'}active{/if}">
                        <a href="#"><i class="fa fa-cog"></i><span>Account Settings</span><span class="pull-right-container"><i class="fa fa-angle-left pull-right"></i></span></a>
                        <ul class="treeview-menu">
                            <li class="{if $_routes[0] eq 'reseller' && $_routes[1] eq 'settings'}active{/if}"><a href="{Text::url('reseller/settings')}"><i class="fa fa-credit-card"></i> Payment Receiver Accounts</a></li>
                            <li class="{if $_routes[0] eq 'reseller' && $_routes[1] eq 'security'}active{/if}"><a href="{Text::url('reseller/security')}"><i class="fa fa-shield"></i> Security &amp; Password</a></li>
                            <li class="{if $_routes[0] eq 'reseller' && $_routes[1] eq 'templates'}active{/if}"><a href="{Text::url('reseller/templates')}"><i class="fa fa-comments"></i> Notification Templates</a></li>
                            {$_MENU_SETTINGS}
                        </ul>
                    </li>
                    {/if}
                    {if in_array($_admin['user_type'],['SuperAdmin','Admin'])}
                        <li class="{if $_routes[0] eq 'reseller' && $_routes[1] eq 'dashboard'}active{/if}"><a href="{Text::url('reseller/dashboard')}"><i class="fa fa-dashboard"></i><span>Reseller Overview</span></a></li>
                        <li class="{if $_routes[0] eq 'reseller' && $_routes[1] eq 'notifications'}active{/if}"><a href="{Text::url('reseller/notifications')}"><i class="fa fa-bell"></i><span>Reseller Notifications</span></a></li>

                        <li class="treeview {if $_routes[0] eq 'reseller' && in_array($_routes[1],['wallets'])}active{/if}">
                            <a href="#"><i class="fa fa-money"></i><span>Wallet &amp; Commission</span><span class="pull-right-container"><i class="fa fa-angle-left pull-right"></i></span></a>
                            <ul class="treeview-menu">
                                <li class="{if $_routes[0] eq 'reseller' && $_routes[1] eq 'wallets' && $_routes[2] eq 'overview'}active{/if}"><a href="{Text::url('reseller/wallets/overview')}"><i class="fa fa-dashboard"></i> Wallet Overview</a></li>
                                <li class="{if $_routes[0] eq 'reseller' && $_routes[1] eq 'wallets' && $_routes[2] eq 'resellers'}active{/if}"><a href="{Text::url('reseller/wallets/resellers')}"><i class="fa fa-users"></i> Reseller Wallets</a></li>
                                <li class="{if $_routes[0] eq 'reseller' && $_routes[1] eq 'wallets' && $_routes[2] eq 'transactions'}active{/if}"><a href="{Text::url('reseller/wallets/transactions')}"><i class="fa fa-list"></i> All Transactions</a></li>
                                <li class="{if $_routes[0] eq 'reseller' && $_routes[1] eq 'wallets' && $_routes[2] eq 'commission-settings'}active{/if}"><a href="{Text::url('reseller/wallets/commission-settings')}"><i class="fa fa-percent"></i> Commission Settings</a></li>
                                <li class="{if $_routes[0] eq 'reseller' && $_routes[1] eq 'wallets' && $_routes[2] eq 'commission-reports'}active{/if}"><a href="{Text::url('reseller/wallets/commission-reports')}"><i class="fa fa-bar-chart"></i> Commission Reports</a></li>
                                <li class="{if $_routes[0] eq 'reseller' && $_routes[1] eq 'wallets' && $_routes[2] eq 'payment-gateways'}active{/if}"><a href="{Text::url('reseller/wallets/payment-gateways')}"><i class="fa fa-credit-card-alt"></i> Payment Gateways</a></li>
                            </ul>
                        </li>
                        <li class="treeview {if $_routes[0] eq 'reseller' && in_array($_routes[1],['payment-review','payment-approve','payment-reject','payment-reverse','payment-reconcile'])}active{/if}">
                            <a href="#"><i class="fa fa-credit-card"></i><span>Payment Management</span><span class="pull-right-container"><i class="fa fa-angle-left pull-right"></i></span></a>
                            <ul class="treeview-menu">
                                <li><a href="{Text::url('reseller/payment-review')}&amp;payment_type=bkash">bKash Payments</a></li>
                                <li><a href="{Text::url('reseller/payment-review')}&amp;payment_type=nagad">Nagad Payments</a></li>
                                <li><a href="{Text::url('reseller/payment-review')}&amp;payment_type=rocket">Rocket Payments</a></li>
                                <li><a href="{Text::url('reseller/payment-review')}&amp;payment_type=send_money">Send Money</a></li>

                                <li><a href="{Text::url('reseller/wallets')}#payment-defaults">Payment Defaults</a></li>
                            </ul>
                        </li>


                        <li class="treeview {if $_routes[0] eq 'reseller' && in_array($_routes[1],['templates','queue-monitor','sms-history'])}active{/if}">
                            <a href="#"><i class="fa fa-comments"></i><span>SMS Management</span><span class="pull-right-container"><i class="fa fa-angle-left pull-right"></i></span></a>
                            <ul class="treeview-menu">
                                <li><a href="{Text::url('reseller/templates')}"><i class="fa fa-file-text-o"></i> Message Templates</a></li>
                                <li><a href="{Text::url('reseller/queue-monitor')}"><i class="fa fa-tasks"></i> Queue Monitor</a></li>
                                <li class="{if $_routes[0] eq 'reseller' && $_routes[1] eq 'sms-history'}active{/if}"><a href="{Text::url('reseller/sms-history')}"><i class="fa fa-history"></i> SMS History</a></li>
                            </ul>
                        </li>
                        <li class="{if $_routes[0] eq 'reseller' && $_routes[1] eq 'security-management'}active{/if}"><a href="{Text::url('reseller/security-management')}"><i class="fa fa-shield"></i><span>Security Management</span></a></li>
                        <li class="treeview {if $_routes[0] eq 'reseller' && in_array($_routes[1],['audit','activity'])}active{/if}">
                            <a href="#"><i class="fa fa-history"></i><span>Audit Log &amp; Reports</span><span class="pull-right-container"><i class="fa fa-angle-left pull-right"></i></span></a>
                            <ul class="treeview-menu">
                                <li class="{if $_routes[0] eq 'reseller' && $_routes[1] eq 'audit'}active{/if}"><a href="{Text::url('reseller/audit')}">Reseller Audit Trail</a></li>
                                <li class="{if $_routes[0] eq 'reseller' && $_routes[1] eq 'activity'}active{/if}"><a href="{Text::url('reseller/activity')}">Reseller Activity Logs</a></li>
                            </ul>
                        </li>
                    {/if}
                    {$_MENU_AFTER_CUSTOMERS}
                    {if !in_array($_admin['user_type'],['Report'])}
                        <li class="agent-hide {if $_routes[0] eq 'plan' || $_routes[0] eq 'coupons'}active{/if} treeview">
                            <a href="#">
                                <i class="fa fa-ticket"></i> <span>{Lang::T('Services')}</span>
                                <span class="pull-right-container">
                                    <i class="fa fa-angle-left pull-right"></i>
                                </span>
                            </a>
                            <ul class="treeview-menu">
                                <li {if $_routes[1] eq 'list' }class="active" {/if}><a
                                        href="{Text::url('plan/list')}">{Lang::T('Active Customers')}</a></li>
                                {if $_c['disable_voucher'] != 'yes'}
                                    <li {if $_routes[1] eq 'refill' }class="active" {/if}><a
                                            href="{Text::url('plan/refill')}">{Lang::T('Refill Customer')}</a></li>
                                {/if}
                                {if $_c['disable_voucher'] != 'yes'}
                                    <li {if $_routes[1] eq 'voucher' }class="active" {/if}><a
                                            href="{Text::url('plan/voucher')}">{Lang::T('Vouchers')}</a></li>
                                {/if}
                                {if $_c['enable_coupons'] == 'yes'}
                                    <li {if $_routes[0] eq 'coupons' }class="active" {/if}><a
                                            href="{Text::url('coupons')}">{Lang::T('Coupons')}</a></li>
                                {/if}
                                <li {if $_routes[1] eq 'recharge' }class="active" {/if}><a
                                        href="{Text::url('plan/recharge')}">{Lang::T('Recharge Customer')}</a></li>
                                {if $_c['enable_balance'] == 'yes'}
                                    <li {if $_routes[1] eq 'deposit' }class="active" {/if}><a
                                            href="{Text::url('plan/deposit')}">{Lang::T('Refill Balance')}</a></li>
                                {/if}
                                {$_MENU_SERVICES}
                            </ul>
                        </li>
                    {/if}
                    {$_MENU_AFTER_SERVICES}
                    {if in_array($_admin['user_type'],['SuperAdmin','Admin'])}
                        <li class="{if $_system_menu eq 'services'}active{/if} treeview">
                            <a href="#">
                                <i class="ion ion-cube"></i> <span>{Lang::T('Internet Plan')}</span>
                                <span class="pull-right-container">
                                    <i class="fa fa-angle-left pull-right"></i>
                                </span>
                            </a>
                            <ul class="treeview-menu">
                                <li {if $_routes[1] eq 'hotspot' }class="active" {/if}><a
                                        href="{Text::url('services/hotspot')}">Hotspot</a></li>
                                <li {if $_routes[1] eq 'pppoe' }class="active" {/if}><a
                                        href="{Text::url('services/pppoe')}">PPPOE</a></li>
                                <li {if $_routes[1] eq 'vpn' }class="active" {/if}><a href="{Text::url('services/vpn')}">VPN</a>
                                </li>
                                <li {if $_routes[1] eq 'list' }class="active" {/if}><a
                                        href="{Text::url('bandwidth/list')}">Bandwidth</a></li>
                                {if $_c['enable_balance'] == 'yes'}
                                    <li {if $_routes[1] eq 'balance' }class="active" {/if}><a
                                            href="{Text::url('services/balance')}">{Lang::T('Customer Balance')}</a></li>
                                {/if}
                                {$_MENU_PLANS}
                            </ul>
                        </li>
                    {/if}
                    {$_MENU_AFTER_PLANS}
                    <li class="agent-hide {if in_array($_routes[0], ['maps'])}active{/if} treeview">
                        <a href="#">
                            <i class="fa fa-map-marker"></i> <span>{Lang::T('Maps')}</span>
                            <span class="pull-right-container">
                                <i class="fa fa-angle-left pull-right"></i>
                            </span>
                        </a>
                        <ul class="treeview-menu">
                            <li {if $_routes[1] eq 'customer' }class="active" {/if}><a
                                    href="{Text::url('maps/customer')}">{Lang::T('Customer')}</a></li>
                            <li {if $_routes[1] eq 'routers' }class="active" {/if}><a
                                    href="{Text::url('maps/routers')}">{Lang::T('Routers')}</a></li>
                            <li {if $_routes[1] eq 'odp' }class="active" {/if}><a
                                    href="{Text::url('maps/odp')}">{Lang::T('ODPs')}</a></li>
                            {$_MENU_MAPS}
                        </ul>
                    </li>
                    <li class="{if $_system_menu eq 'reports'}active{/if} treeview">
                        {if in_array($_admin['user_type'],['SuperAdmin','Admin', 'Report'])}
                            <a href="#">
                                <i class="ion ion-clipboard"></i> <span>{Lang::T('Reports')}</span>
                                <span class="pull-right-container">
                                    <i class="fa fa-angle-left pull-right"></i>
                                </span>
                            </a>
                        {/if}
                        <ul class="treeview-menu">
                            <li {if $_routes[1] eq 'reports' }class="active" {/if}><a
                                    href="{Text::url('reports')}">{Lang::T('Daily Reports')}</a></li>
                            <li {if $_routes[1] eq 'activation' }class="active" {/if}><a
                                    href="{Text::url('reports/activation')}">{Lang::T('Activation History')}</a></li>
                            {$_MENU_REPORTS}
                        </ul>
                    </li>
                    {$_MENU_AFTER_REPORTS}
                    <li class="agent-hide {if $_system_menu eq 'message'}active{/if} treeview">
                        <a href="#">
                            <i class="ion ion-android-chat"></i> <span>{Lang::T('Send Message')}</span>
                            <span class="pull-right-container">
                                <i class="fa fa-angle-left pull-right"></i>
                            </span>
                        </a>
                        <ul class="treeview-menu">
                            <li {if $_routes[1] eq 'send' }class="active" {/if}><a
                                    href="{Text::url('message/send')}">{Lang::T('Single Customer')}</a></li>
                            <li {if $_routes[1] eq 'send_bulk' }class="active" {/if}><a
                                    href="{Text::url('message/send_bulk')}">{Lang::T('Bulk Customers')}</a></li>
                            {if in_array($_admin['user_type'],['SuperAdmin','Admin'])}
                                <li {if $_routes[0] eq 'appnotifications'}class="active"{/if}>
                                    <a href="{Text::url('appnotifications/send')}">
                                        <i class="fa fa-bell"></i> App Push Notifications
                                    </a>
                                </li>
                            {/if}
                            {$_MENU_MESSAGE}
                        </ul>
                    </li>
                    {$_MENU_AFTER_MESSAGE}
                    {if in_array($_admin['user_type'],['SuperAdmin','Admin'])}
                        <li class="{if $_system_menu eq 'network'}active{/if} treeview">
                            <a href="#">
                                <i class="ion ion-network"></i> <span>{Lang::T('Network Management')}</span>
                                <span class="pull-right-container">
                                    <i class="fa fa-angle-left pull-right"></i>
                                </span>
                            </a>
                            <ul class="treeview-menu">
                                <li {if $_routes[0] eq 'routers' and $_routes[1] eq '' }class="active" {/if}><a
                                        href="{Text::url('routers')}">Routers</a></li>
                                <li {if $_routes[0] eq 'pool' and $_routes[1] eq 'list' }class="active" {/if}><a
                                        href="{Text::url('pool/list')}">IP Pool</a></li>
                                <li {if $_routes[0] eq 'pool' and $_routes[1] eq 'port' }class="active" {/if}><a
                                        href="{Text::url('pool/port')}">Port Pool</a></li>
                                <li {if $_routes[0] eq 'odp' and $_routes[1] eq '' }class="active" {/if}><a
                                        href="{Text::url('odp')}">ODP List</a></li>
                                {$_MENU_NETWORK}
                            </ul>
                        </li>
                        {$_MENU_AFTER_NETWORKS}
                        <li class="{if $_routes[0] eq 'olts' || $_routes[0] eq 'onus'}active{/if} treeview">
                            <a href="#"><i class="fa fa-server"></i> <span>OLT Management</span><span class="pull-right-container"><i class="fa fa-angle-left pull-right"></i></span></a>
                            <ul class="treeview-menu">

                                <li {if $_routes[0] eq 'olts' && $_routes[1] eq 'add'}class="active"{/if}><a href="{Text::url('olts/add')}"><i class="fa fa-plus-circle"></i> Add OLT</a></li>

                                <li {if $_routes[0] eq 'onus' && $_routes[1] eq 'unassigned'}class="active"{/if}><a href="{Text::url('onus/unassigned')}"><i class="fa fa-unlink"></i> Unassigned ONU</a></li>
                                <li {if $_routes[0] eq 'onus' && $_routes[1] eq 'los'}class="active"{/if}><a href="{Text::url('onus/los')}"><i class="fa fa-warning"></i> LOS Alerts</a></li>
                            </ul>
                        </li>
                        {if $_c['radius_enable']}
                            <li class="{if $_system_menu eq 'radius'}active{/if} treeview">
                                <a href="#">
                                    <i class="fa fa-database"></i> <span>{Lang::T('Radius')}</span>
                                    <span class="pull-right-container">
                                        <i class="fa fa-angle-left pull-right"></i>
                                    </span>
                                </a>
                                <ul class="treeview-menu">
                                    <li {if $_routes[0] eq 'radius' and $_routes[1] eq 'nas-list' }class="active" {/if}><a
                                            href="{Text::url('radius/nas-list')}">{Lang::T('Radius NAS')}</a></li>
                                    {$_MENU_RADIUS}
                                </ul>
                            </li>
                        {/if}
                        {$_MENU_AFTER_RADIUS}
                        <li class="{if $_system_menu eq 'pages'}active{/if} treeview">
                            <a href="#">
                                <i class="ion ion-document"></i> <span>{Lang::T("Static Pages")}</span>
                                <span class="pull-right-container">
                                    <i class="fa fa-angle-left pull-right"></i>
                                </span>
                            </a>
                            <ul class="treeview-menu">
                                <li {if $_routes[1] eq 'Order_Voucher' }class="active" {/if}><a
                                        href="{Text::url('pages/Order_Voucher')}">{Lang::T('Order Voucher')}</a></li>
                                <li {if $_routes[1] eq 'Voucher' }class="active" {/if}><a
                                        href="{Text::url('pages/Voucher')}">{Lang::T('Theme Voucher')}</a></li>
                                <li {if $_routes[1] eq 'Announcement' }class="active" {/if}><a
                                        href="{Text::url('pages/Announcement')}">{Lang::T('Announcement')}</a></li>
                                <li {if $_routes[1] eq 'Announcement_Customer' }class="active" {/if}><a
                                        href="{Text::url('pages/Announcement_Customer')}">{Lang::T('Customer Announcement')}</a>
                                </li>
                                <li {if $_routes[1] eq 'Registration_Info' }class="active" {/if}><a
                                        href="{Text::url('pages/Registration_Info')}">{Lang::T('Registration Info')}</a></li>
                                <li {if $_routes[1] eq 'Payment_Info' }class="active" {/if}><a
                                        href="{Text::url('pages/Payment_Info')}">{Lang::T('Payment Info')}</a></li>
                                <li {if $_routes[1] eq 'Privacy_Policy' }class="active" {/if}><a
                                        href="{Text::url('pages/Privacy_Policy')}">{Lang::T('Privacy Policy')}</a></li>
                                <li {if $_routes[1] eq 'Terms_and_Conditions' }class="active" {/if}><a
                                        href="{Text::url('pages/Terms_and_Conditions')}">{Lang::T('Terms and Conditions')}</a></li>
                                {$_MENU_PAGES}
                            </ul>
                        </li>
                    {/if}
                    {$_MENU_AFTER_PAGES}
                    <li
                        class="agent-hide {if $_system_menu eq 'settings' || $_system_menu eq 'paymentgateway'}active{/if} treeview">
                        <a href="#">
                            <i class="ion ion-gear-a"></i> <span>{Lang::T('Settings')}</span>
                            <span class="pull-right-container">
                                <i class="fa fa-angle-left pull-right"></i>
                            </span>
                        </a>
                        <ul class="treeview-menu">
                            {if in_array($_admin['user_type'],['SuperAdmin','Admin'])}
                                <li {if $_routes[1] eq 'app' }class="active" {/if}><a
                                        href="{Text::url('settings/app')}">{Lang::T('General Settings')}</a></li>
                                <li {if $_routes[1] eq 'localisation' }class="active" {/if}><a
                                        href="{Text::url('settings/localisation')}">{Lang::T('Localisation')}</a></li>
                                <li class="treeview {if $_routes[1] eq 'reseller-permissions'}active{/if}">
                                    <a href="#"><i class="fa fa-handshake-o"></i> Reseller Settings <i class="fa fa-angle-left pull-right"></i></a>
                                    <ul class="treeview-menu">
                                        <li class="{if $_routes[1] eq 'reseller-permissions'}active{/if}"><a href="{Text::url('settings/reseller-permissions')}"><i class="fa fa-sliders"></i> Global Reseller Settings</a></li>
                                    </ul>
                                </li>
                                <li class="treeview {if $_routes[1] eq 'sms-gateway'}active{/if}">
                                    <a href="#"><i class="fa fa-mobile"></i> JM SMS Gateway <i class="fa fa-angle-left pull-right"></i></a>
                                    <ul class="treeview-menu">
                                        <li class="{if $_routes[1] eq 'sms-gateway' && $sms_gateway_section eq 'overview'}active{/if}"><a href="{Text::url('settings/sms-gateway')}&amp;section=overview">Overview</a></li>
                                        <li class="{if $_routes[1] eq 'sms-gateway' && $sms_gateway_section eq 'devices'}active{/if}"><a href="{Text::url('settings/sms-gateway')}&amp;section=devices">Devices</a></li>
                                        <li class="{if $_routes[1] eq 'sms-gateway' && $sms_gateway_section eq 'policies'}active{/if}"><a href="{Text::url('settings/sms-gateway')}&amp;section=policies">Policies</a></li>
                                        <li class="{if $_routes[1] eq 'sms-gateway' && $sms_gateway_section eq 'resellers'}active{/if}"><a href="{Text::url('settings/sms-gateway')}&amp;section=resellers">Reseller Access</a></li>
                                        <li class="{if $_routes[1] eq 'sms-gateway' && $sms_gateway_section eq 'api'}active{/if}"><a href="{Text::url('settings/sms-gateway')}&amp;section=api">API &amp; Setup</a></li>
                                        <li class="{if $_routes[1] eq 'sms-gateway' && $sms_gateway_section eq 'diagnostics'}active{/if}"><a href="{Text::url('settings/sms-gateway')}&amp;section=diagnostics">Test &amp; Logs</a></li>
                                    </ul>
                                </li>
                                <li {if $_routes[0] eq 'customfield' }class="active" {/if}><a
                                        href="{Text::url('customfield')}">{Lang::T('Custom Fields')}</a></li>
                                <li {if $_routes[1] eq 'miscellaneous' }class="active" {/if}><a
                                        href="{Text::url('settings/miscellaneous')}">{Lang::T('Miscellaneous')}</a></li>
                                <li {if $_routes[1] eq 'maintenance' }class="active" {/if}><a
                                        href="{Text::url('settings/maintenance')}">{Lang::T('Maintenance Mode')}</a></li>
                                <li {if $_routes[0] eq 'widgets' }class="active" {/if}><a
                                            href="{Text::url('widgets')}">{Lang::T('Widgets')}</a></li>
                                <li {if $_routes[1] eq 'notifications' }class="active" {/if}><a
                                        href="{Text::url('settings/notifications')}">{Lang::T('User Notification')}</a></li>
                                <li {if $_routes[1] eq 'devices' }class="active" {/if}><a
                                        href="{Text::url('settings/devices')}">{Lang::T('Devices')}</a></li>
                            {/if}
                            {if in_array($_admin['user_type'],['SuperAdmin','Admin','Agent'])}
                                <li {if $_routes[1] eq 'users' }class="active" {/if}><a
                                        href="{Text::url('settings/users')}">{Lang::T('Administrator Users')}</a></li>
                            {/if}
                            {if in_array($_admin['user_type'],['SuperAdmin','Admin'])}
                                <li {if $_routes[1] eq 'dbstatus' }class="active" {/if}><a
                                        href="{Text::url('settings/dbstatus')}">{Lang::T('Backup/Restore')}</a></li>
                                <li {if $_system_menu eq 'paymentgateway' }class="active" {/if}>
                                    <a href="{Text::url('paymentgateway')}">
                                        <span class="text">{Lang::T('Payment Gateway')}</span>
                                    </a>
                                </li>
                                {$_MENU_AFTER_PAYMENTGATEWAY}
                                {$_MENU_SETTINGS}
                                <li {if $_routes[0] eq 'pluginmanager' }class="active" {/if}>
                                    <a href="{Text::url('pluginmanager')}"><i class="glyphicon glyphicon-tasks"></i>
                                        {Lang::T('Plugin Manager')}</a>
                                </li>
                            {/if}
                        </ul>
                    </li>
                    {$_MENU_AFTER_SETTINGS}
                    {if in_array($_admin['user_type'],['SuperAdmin','Admin'])}
                        <li class="{if $_system_menu eq 'logs' }active{/if} treeview">
                            <a href="#">
                                <i class="ion ion-clock"></i> <span>{Lang::T('Logs')}</span>
                                <span class="pull-right-container">
                                    <i class="fa fa-angle-left pull-right"></i>
                                </span>
                            </a>
                            <ul class="treeview-menu">
                                <li {if $_routes[1] eq 'list' }class="active" {/if}><a
                                        href="{Text::url('logs/list')}">System Activity</a></li>
                                {if $_c['radius_enable']}
                                    <li {if $_routes[1] eq 'radius' }class="active" {/if}><a
                                            href="{Text::url('logs/radius')}">Radius</a>
                                    </li>
                                {/if}
                                <li {if $_routes[1] eq 'sms-center' }class="active" {/if}><a href="{Text::url('logs/sms-center')}"><i class="fa fa-comments"></i> Message Center</a></li>
                                <li {if $_routes[1] eq 'message' }class="active" {/if}><a
                                    href="{Text::url('logs/message')}">Message</a></li>
                                <li {if $_routes[1] eq 'sms-audit' }class="active" {/if}><a
                                    href="{Text::url('logs/sms-audit')}">SMS Audit Log</a></li>
                                {$_MENU_LOGS}
                            </ul>
                        </li>
                    {/if}
                    {$_MENU_AFTER_LOGS}
                    {if in_array($_admin['user_type'],['SuperAdmin','Admin'])}
                        <li {if $_routes[1] eq 'docs' }class="active" {/if}>
                            <a href="{if $_c['docs_clicked'] != 'yes'}{Text::url('settings/docs')}{else}{$app_url}/docs{/if}">
                                <i class="ion ion-ios-bookmarks"></i>
                                <span class="text">{Lang::T('Documentation')}</span>
                                {if $_c['docs_clicked'] != 'yes'}
                                    <span class="pull-right-container"><small
                                            class="label pull-right bg-green">New</small></span>
                                {/if}
                            </a>
                        </li>
                        <li {if $_system_menu eq 'community' }class="active" {/if}>
                            <a href="{Text::url('community')}">
                                <i class="ion ion-chatboxes"></i>
                                <span class="text">Community</span>
                            </a>
                        </li>
                    {/if}
                    {$_MENU_AFTER_COMMUNITY}
                </ul>
            </section>
        </aside>

        {if $_c['maintenance_mode'] == 1}
            <div class="notification-top-bar">
                <p>{Lang::T('The website is currently in maintenance mode, this means that some or all functionality may be
                unavailable to regular users during this time.')}<small> &nbsp;&nbsp;<a
                            href="{Text::url('settings/maintenance')}">{Lang::T('Turn Off')}</a></small></p>
            </div>
        {/if}

        <div class="content-wrapper">
            <section class="content-header">
                <h1>
                    {$_title}
                </h1>
            </section>

            <section class="content">
                {if isset($notify)}
                    <script>
                        // Display SweetAlert toast notification
                        Swal.fire({
                            icon: '{if $notify_t == "s"}success{else}error{/if}',
                            title: '{$notify}',
                            position: 'top-end',
                            showConfirmButton: false,
                            timer: 5000,
                            timerProgressBar: true,
                            didOpen: (toast) => {
                                toast.addEventListener('mouseenter', Swal.stopTimer)
                                toast.addEventListener('mouseleave', Swal.resumeTimer)
                            }
                        });
                    </script>
{/if}
