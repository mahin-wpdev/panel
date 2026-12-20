<?php
$root = dirname(__DIR__, 2);
$header = file_get_contents($root . '/ui/ui/admin/header.tpl');
$footer = file_get_contents($root . '/ui/ui/admin/footer.tpl');
$boot = file_get_contents($root . '/system/boot.php');
$css = file_get_contents($root . '/ui/ui/styles/phpnuxbill.css');
$agentDashboard = file_get_contents($root . '/ui/ui/admin/reseller/dashboard.tpl');
$adminDashboard = file_get_contents($root . '/ui/ui/admin/dashboard.tpl');
$checks = [
    'Role-aware navigation renderer exists' => strpos($header, "var role = document.body.classList.contains('reseller-ui') ? 'agent' : 'admin'") !== false,
    'Admin menu enables single-open AdminLTE accordion behavior' => strpos($header, "menu.setAttribute('data-accordion', 'true')") !== false && strpos($header, "menu.setAttribute('data-animation-speed', '280')") !== false,
    'Active navigation is recalculated from the current route instead of stale legacy flags' => strpos($header, "var currentRoute = (currentUrl.searchParams.get('_route') || 'dashboard').toLowerCase();") !== false && strpos($header, "page.el.classList.remove('active', 'menu-open')") !== false && strpos($header, "activePages[0].el.classList.add('active')") !== false,
    'Admin navigation is rebuilt into explicit page-level categories' => strpos($header, 'Customer Management') !== false && strpos($header, 'Plans & Services') !== false && strpos($header, 'Reseller Management') !== false && strpos($header, 'Wallet & Commission') !== false && strpos($header, 'Network & Infrastructure') !== false && strpos($header, 'Reports & Security') !== false,
    'Empty categories and subgroups without route links are omitted' => strpos($header, 'var usableEntries = definition[2].filter') !== false && strpos($header, 'if (usableEntries.length) menu.appendChild') !== false,
    'Static Pages are nested as an independent Settings submenu' => strpos($header, "makeSubgroup('Static Pages'") !== false && strpos($header, "page.route.indexOf('pages/') === 0") !== false,
    'Android SMS Gateway is removed from the Admin navigation only' => strpos($header, 'Android SMS Gateway') === false && strpos($header, "Text::url('settings/sms-gateway')") === false,
    'Customer payment review is separated from Wallet & Commission' => strpos($header, "if (r === 'reseller/payment-review') return 'payments';") !== false && strpos($header, "payment_type=reseller_wallet_topup") !== false,
    'Admin menu search filters the rebuilt nested menu' => strpos($footer, 'function filterList(list, query)') !== false && strpos($footer, 'menu-search-hidden') !== false,
    'Agent navigation is not rebuilt by the Admin-only renderer' => strpos($header, 'Agent navigation remains on its existing markup and logic') !== false,
    'Duplicate Agent customer navigation removed while dashboard shortcuts remain' => strpos($header, "Text::url('reseller/customers')") === false && strpos($header, "Text::url('reseller/customer-add')") === false && strpos($agentDashboard, "Text::url('reseller/customers')") !== false && strpos($agentDashboard, "Text::url('reseller/customer-add')") !== false,
    'Agent profile shortcuts use allowed reseller routes' => strpos($header, "Text::url('reseller/security')") !== false && strpos($header, "Text::url('reseller/settings')") !== false,
    'Duplicate Agent earnings and template shortcuts are provided on dashboard instead of sidebar' => strpos($header, "Text::url('reseller/report')") === false && strpos($header, "Text::url('reseller/templates')") !== false && strpos($agentDashboard, "Text::url('reseller/report')") !== false && strpos($agentDashboard, 'Reseller Settings') !== false,
    'Agent wallet plugin hook rendered' => substr_count($header, '$_MENU_AFTER_PAYMENTGATEWAY') >= 2,
    'Admin dashboard duplicates are removed from sidebar while dashboard shortcuts remain' => strpos($header, "Text::url('reseller/ownership')") === false && strpos($header, "Text::url('reseller/packages')") === false && strpos($header, "Text::url('reseller/resellers')") === false && strpos($adminDashboard, "Text::url('reseller/ownership')") !== false && strpos($adminDashboard, "Text::url('reseller/resellers')") !== false,
    'Plugin wallet route remains permitted server-side' => strpos($boot, "(\$routes[1] ?? '') === 'reseller_wallets'") !== false,
    'Duplicate reseller security shortcut removed' => strpos($header, '> Reseller Security</a>') === false,
    'Duplicate commission defaults shortcut removed' => strpos($header, '> Commission Defaults</a>') === false,
    'Duplicate page links are deduplicated by exact href' => strpos($header, 'if (seenHrefs[key]) return;') !== false,
    'New missing Admin pages are included in the menu inventory' => strpos($header, "addPage('coupons'") !== false && strpos($header, "addPage('plan/deposit'") !== false && strpos($header, "addPage('services/balance'") !== false,
    'Network equipment, fiber and maps are nested into dedicated submenus' => strpos($header, "makeSubgroup('Network Equipment'") !== false && strpos($header, "makeSubgroup('Fiber Network'") !== false && strpos($header, "makeSubgroup('Network Maps'") !== false,
    'Admin menu includes all required page categories' => strpos($header, 'Payments') !== false && strpos($header, 'Communication') !== false && strpos($header, 'Settings & Website') !== false,
    'Dashboard provides alternate OLT and ONU entry points' => strpos($header, 'OLT List</a>') === false && strpos($header, 'All ONU</a>') === false && strpos($adminDashboard, "Text::url('olts')") !== false && strpos($adminDashboard, "Text::url('onus')") !== false,
    'Menu search preserves nested category visibility' => strpos($footer, 'function revealTree(item)') !== false && strpos($footer, 'function childLists(item)') !== false,
    'Search still restores menu items' => strpos($footer, 'menu-search-hidden, .menu-search-open') !== false,
    'Agent plugin menu filtering respects allowed wallet plugin' => strpos($header, "_route=plugin/reseller_wallets") !== false,
    'Main menu accordion intercepts AdminLTE double-toggle and uses slide animation' => strpos($footer, 'event.stopImmediatePropagation()') !== false && strpos($footer, 'slideDown(speed)') !== false && strpos($footer, 'slideUp(speed)') !== false,
    'Sidebar route navigation uses same-origin AJAX fetch without intercepting forms' => strpos($footer, "fetch(url, { method: 'GET', credentials: 'same-origin'") !== false && strpos($footer, "anchor.closest('.sidebar-menu')") !== false,
    'AJAX navigation supports browser back and forward history' => strpos($footer, "window.addEventListener('popstate'") !== false && strpos($footer, 'history.pushState') !== false,
    'AJAX navigation restores page-specific scripts and DOM-ready handlers' => strpos($footer, 'function runScripts(root)') !== false && strpos($footer, "type === 'DOMContentLoaded'") !== false,
    'AJAX navigation updates the active menu path without reloading the sidebar' => strpos($footer, 'function syncActiveMenu(url)') !== false && strpos($footer, 'current.parentNode.replaceChild(replacement, current)') !== false,
    'Active treeview CSS no longer suppresses the jQuery accordion animation' => strpos($css, 'Accordion state: active routes') === false && strpos($css, '.ajax-page-loading .content-wrapper') !== false,
];
$failed = [];
foreach ($checks as $name => $passed) if (!$passed) $failed[] = $name;
if ($failed) { fwrite(STDERR, "FAIL: " . implode('; ', $failed) . "\n"); exit(1); }
echo 'Modern SaaS navigation checks: ' . count($checks) . " passed\n";
