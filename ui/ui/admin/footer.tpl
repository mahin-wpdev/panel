</section>
</div>
<footer class="main-footer">
    <div class="pull-right" id="version" onclick="location.href = '{Text::url('community')}#latestVersion';"></div>
    PHPNuxBill by <a href="https://github.com/hotspotbilling/phpnuxbill" rel="nofollow noreferrer noopener"
        target="_blank">iBNuX</a>, Theme by <a href="https://adminlte.io/" rel="nofollow noreferrer noopener"
        target="_blank">AdminLTE</a>
</footer>
</div>
<script>
    if (!window.jQuery) {
        document.write('<script src="{$app_url}/ui/ui/scripts/jquery.min.js"><\/script>');
    }
</script>
<script src="{$app_url}/ui/ui/scripts/bootstrap.min.js"></script>
<script src="{$app_url}/ui/ui/scripts/adminlte.min.js"></script>
<script src="{$app_url}/ui/ui/scripts/plugins/select2.min.js"></script>
<script src="{$app_url}/ui/ui/scripts/pace.min.js"></script>
<script src="{$app_url}/ui/ui/summernote/summernote.min.js"></script>
<script src="{$app_url}/ui/ui/scripts/custom.js?2025.2.5"></script>

<script>
    (function () {
        var openButton = document.getElementById('openSearch');
        var closeButton = document.getElementById('closeSearch');
        var overlay = document.getElementById('searchOverlay');
        var input = document.getElementById('searchTerm');
        var results = document.getElementById('searchResults');
        if (!openButton || !closeButton || !overlay || !input || !results) return;
        var searchTimer = null;
        openButton.addEventListener('click', function () {
            overlay.style.display = 'flex';
            window.setTimeout(function () { input.focus(); }, 30);
        });
        closeButton.addEventListener('click', function () {
            overlay.style.display = 'none';
        });
        overlay.addEventListener('click', function (event) {
            if (event.target === overlay) overlay.style.display = 'none';
        });
        input.addEventListener('input', function () {
            var query = input.value.trim();
            window.clearTimeout(searchTimer);
            if (query.length < 2) {
                results.innerHTML = '<div class="quick-search-hint">Type at least 2 characters to search customers.</div>';
                results.style.display = 'block';
                return;
            }
            results.innerHTML = '<div class="quick-search-loading"><i class="fa fa-spinner fa-spin"></i> Searching customers…</div>';
            results.style.display = 'block';
            searchTimer = window.setTimeout(function () {
                $.ajax({
                    url: '{Text::url('search_user')}',
                    type: 'GET',
                    data: { query: query },
                    dataType: 'html',
                    success: function (data) {
                        if (input.value.trim() === query) {
                            results.innerHTML = data || '<div class="quick-search-empty">No matching customers found.</div>';
                            results.style.display = 'block';
                        }
                    },
                    error: function (xhr) {
                        if (input.value.trim() !== query) return;
                        results.innerHTML = xhr.status === 403
                            ? '<div class="quick-search-empty">Customer quick search is not available for this account.</div>'
                            : '<div class="quick-search-empty">Search failed. Please try again.</div>';
                        results.style.display = 'block';
                    }
                });
            }, 220);
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && overlay.style.display === 'flex') overlay.style.display = 'none';
        });
    })();
</script>

<script>
    (function () {
        var input = document.getElementById('sidebarMenuSearch');
        var menu = document.querySelector('.sidebar-menu');
        if (!input || !menu) return;

        function directLink(item) {
            return Array.prototype.find.call(item.children, function (child) {
                return child.tagName === 'A';
            });
        }

        function childLists(item) {
            return Array.prototype.filter.call(item.children, function (child) {
                return child.tagName === 'UL';
            });
        }

        function revealTree(item) {
            item.classList.remove('menu-search-hidden');
            if (item.classList.contains('treeview')) item.classList.add('menu-search-open');
            childLists(item).forEach(function (list) {
                Array.prototype.forEach.call(list.children, function (child) {
                    if (child.tagName === 'LI') revealTree(child);
                });
            });
        }

        function filterList(list, query) {
            var anyVisible = false;
            Array.prototype.forEach.call(list.children, function (item) {
                if (item.tagName !== 'LI') return;
                if (item.classList.contains('menu-section-heading')) {
                    item.classList.remove('menu-search-hidden', 'menu-search-open');
                    return;
                }
                var link = directLink(item);
                var label = link ? link.textContent.toLocaleLowerCase() : '';
                var ownMatch = label.indexOf(query) !== -1;
                var nestedVisible = false;
                childLists(item).forEach(function (nested) {
                    if (ownMatch) {
                        Array.prototype.forEach.call(nested.children, function (child) {
                            if (child.tagName === 'LI') revealTree(child);
                        });
                        nestedVisible = nested.children.length > 0;
                    } else {
                        nestedVisible = filterList(nested, query) || nestedVisible;
                    }
                });
                var visible = ownMatch || nestedVisible;
                item.classList.toggle('menu-search-hidden', !visible);
                item.classList.toggle('menu-search-open', visible && nestedVisible && item.classList.contains('treeview'));
                if (visible) anyVisible = true;
            });
            return anyVisible;
        }

        function updateSectionHeadings() {
            Array.prototype.forEach.call(menu.querySelectorAll(':scope > .menu-section-heading'), function (heading) {
                var next = heading.nextElementSibling;
                var hasVisibleItem = false;
                while (next && !next.classList.contains('menu-section-heading')) {
                    if (next.tagName === 'LI' && !next.classList.contains('menu-search-hidden')) hasVisibleItem = true;
                    next = next.nextElementSibling;
                }
                heading.style.display = hasVisibleItem ? '' : 'none';
            });
        }

        function filterMenu() {
            var query = input.value.trim().toLocaleLowerCase();
            if (!query) {
                menu.querySelectorAll('.menu-search-hidden, .menu-search-open').forEach(function (item) {
                    item.classList.remove('menu-search-hidden', 'menu-search-open');
                });
                updateSectionHeadings();
                return;
            }
            filterList(menu, query);
            updateSectionHeadings();
        }

        input.addEventListener('input', filterMenu);
        input.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                input.value = '';
                filterMenu();
                input.blur();
            }
        });
    })();
</script>

<script>
    (function () {
        var toggleIcon = document.getElementById('toggleIcon');
        if (!toggleIcon) return;
        var body = document.body;
        var savedMode = localStorage.getItem('mode');
        if (savedMode === 'dark') {
            body.classList.add('dark-mode');
            toggleIcon.textContent = '🌞';
        }
        function setMode(mode) {
            if (mode === 'dark') {
                body.classList.add('dark-mode');
                toggleIcon.textContent = '🌞';
            } else {
                body.classList.remove('dark-mode');
                toggleIcon.textContent = '🌜';
            }
        }
        toggleIcon.addEventListener('click', function () {
            if (body.classList.contains('dark-mode')) {
                setMode('light');
                localStorage.setItem('mode', 'light');
            } else {
                setMode('dark');
                localStorage.setItem('mode', 'dark');
            }
        });
    })();
</script>

{if isset($xfooter)}
    {$xfooter}
{/if}
{literal}
    <script>
        var listAttApi;
        var posAttApi = 0;
        $(document).ready(function() {
            $('.select2').select2({theme: "bootstrap"});
            $('.select2tag').select2({theme: "bootstrap", tags: true});
            var listAtts = document.querySelectorAll(`button[type="submit"]`);
            listAtts.forEach(function(el) {
                if (el.addEventListener) { // all browsers except IE before version 9
                    el.addEventListener("click", function() {
                        var txt = $(this).html();
                        $(this).html(
                            `<span class="loading"></span>`
                        );
                        setTimeout(() => {
                            $(this).prop("disabled", true);
                        }, 100);
                        setTimeout(() => {
                            $(this).html(txt);
                            $(this).prop("disabled", false);
                        }, 5000);
                    }, false);
                } else {
                    if (el.attachEvent) { // IE before version 9
                        el.attachEvent("click", function() {
                            var txt = $(this).html();
                            $(this).html(
                                `<span class="loading"></span>`
                            );
                            setTimeout(() => {
                                $(this).prop("disabled", true);
                            }, 100);
                            setTimeout(() => {
                                $(this).html(txt);
                                $(this).prop("disabled", false);
                            }, 5000);
                        });
                    }
                }

            });
            setTimeout(() => {
                listAttApi = document.querySelectorAll(`[api-get-text]`);
                apiGetText();
            }, 500);
        });

        function ask(field, text){
            var txt = field.innerHTML;
            if (confirm(text)) {
                setTimeout(() => {
                    field.innerHTML = field.innerHTML.replace(`<span class="loading"></span>`, txt);
                    field.removeAttribute("disabled");
                }, 5000);
                return true;
            } else {
                setTimeout(() => {
                    field.innerHTML = field.innerHTML.replace(`<span class="loading"></span>`, txt);
                    field.removeAttribute("disabled");
                }, 500);
                return false;
            }
        }

        function apiGetText(){
            var el = listAttApi[posAttApi];
            if(el != undefined){
                $.get(el.getAttribute('api-get-text'), function(data) {
                    el.innerHTML = data;
                    posAttApi++;
                    if(posAttApi < listAttApi.length){
                        apiGetText();
                    }
                });
            }
        }

        function setKolaps() {
            var kolaps = getCookie('kolaps');
            if (kolaps) {
                setCookie('kolaps', false, 30);
            } else {
                setCookie('kolaps', true, 30);
            }
            return true;
        }

        function setCookie(name, value, days) {
            var expires = "";
            if (days) {
                var date = new Date();
                date.setTime(date.getTime() + (days * 24 * 60 * 60 * 1000));
                expires = "; expires=" + date.toUTCString();
            }
            document.cookie = name + "=" + (value || "") + expires + "; path=/";
        }

        function getCookie(name) {
            var nameEQ = name + "=";
            var ca = document.cookie.split(';');
            for (var i = 0; i < ca.length; i++) {
                var c = ca[i];
                while (c.charAt(0) == ' ') c = c.substring(1, c.length);
                if (c.indexOf(nameEQ) == 0) return c.substring(nameEQ.length, c.length);
            }
            return null;
        }

        $(function() {
            $('[data-toggle="tooltip"]').tooltip()
        })
        $("[data-toggle=popover]").popover();
    </script>
{/literal}

<script src="{$app_url}/ui/ui/scripts/reseller-traffic.js?v=20261220-singlegraph1"></script>
<script>
/* JM AJAX sidebar navigation + deterministic accordion animation */
(function () {
    'use strict';
    function ready(fn) {
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fn, { once: true });
        else fn();
    }
    ready(function () {
        var menu = document.querySelector('.sidebar-menu');
        if (!menu || !window.jQuery) return;
        var $ = window.jQuery;
        var speed = 240;
        var navigating = false;
        var pendingNavigation = null;

        function directAnchor(li) {
            return Array.prototype.find.call(li.children, function (node) { return node.tagName === 'A'; });
        }
        function childMenu(li) {
            return Array.prototype.find.call(li.children, function (node) { return node.tagName === 'UL'; });
        }
        function animateOpen(li) {
            var panel = childMenu(li);
            if (!panel) return;
            var siblings = li.parentElement ? Array.prototype.filter.call(li.parentElement.children, function (node) {
                return node !== li && node.classList.contains('treeview');
            }) : [];
            siblings.forEach(function (sibling) {
                sibling.classList.remove('menu-open');
                var siblingPanel = childMenu(sibling);
                if (siblingPanel) $(siblingPanel).stop(true, true).slideUp(speed);
                sibling.querySelectorAll('.treeview.menu-open').forEach(function (nested) {
                    nested.classList.remove('menu-open');
                    var nestedPanel = childMenu(nested);
                    if (nestedPanel) $(nestedPanel).stop(true, true).slideUp(speed);
                });
            });
            if (li.classList.contains('menu-open')) {
                li.classList.remove('menu-open');
                li.querySelectorAll('.treeview.menu-open').forEach(function (nested) {
                    nested.classList.remove('menu-open');
                    var nestedPanel = childMenu(nested);
                    if (nestedPanel) $(nestedPanel).stop(true, true).slideUp(speed);
                });
                $(panel).stop(true, true).slideUp(speed);
            } else {
                li.classList.add('menu-open');
                $(panel).stop(true, true).slideDown(speed);
            }
        }

        // Capture phase prevents AdminLTE's delegated click handler from toggling a
        // second time (the cause of the inconsistent/jerky accordion animation).
        menu.addEventListener('click', function (event) {
            var anchor = event.target.closest ? event.target.closest('a') : null;
            if (!anchor || !menu.contains(anchor)) return;
            var li = anchor.parentElement;
            if (!li || !li.classList.contains('treeview') || anchor.getAttribute('href') !== '#') return;
            event.preventDefault();
            event.stopPropagation();
            event.stopImmediatePropagation();
            animateOpen(li);
        }, true);

        function syncActiveMenu(url) {
            var current = new URL(url, location.href);
            var route = (current.searchParams.get('_route') || 'dashboard').toLowerCase();
            var candidates = Array.prototype.slice.call(menu.querySelectorAll('a[href*="_route="]'));
            var best = null, bestScore = -Infinity;
            candidates.forEach(function (a) {
                var u;
                try { u = new URL(a.href, location.href); } catch (e) { return; }
                if ((u.searchParams.get('_route') || '').toLowerCase() !== route) return;
                var score = 0;
                u.searchParams.forEach(function (value, key) {
                    if (key === '_route') return;
                    score += current.searchParams.get(key) === value ? 10 : -100;
                });
                if (u.hash && u.hash === current.hash) score += 20;
                if (score > bestScore) { best = a; bestScore = score; }
            });
            menu.querySelectorAll('li.active').forEach(function (li) { li.classList.remove('active'); });
            if (!best) return;
            var leaf = best.closest('li');
            if (leaf) leaf.classList.add('active');
            var parent = leaf && leaf.parentElement ? leaf.parentElement.closest('li.treeview') : null;
            var activeBranches = [];
            while (parent) {
                parent.classList.add('active');
                activeBranches.unshift(parent);
                parent = parent.parentElement ? parent.parentElement.closest('li.treeview') : null;
            }
            // Keep the active path open and close unrelated branches at each level.
            activeBranches.forEach(function (branch) {
                var panel = childMenu(branch);
                if (!panel) return;
                Array.prototype.forEach.call(branch.parentElement.children, function (sibling) {
                    if (sibling === branch || !sibling.classList.contains('treeview')) return;
                    sibling.classList.remove('menu-open');
                    var siblingPanel = childMenu(sibling);
                    if (siblingPanel) $(siblingPanel).stop(true, true).slideUp(speed);
                });
                branch.classList.add('menu-open');
                $(panel).stop(true, true).slideDown(speed);
            });
        }

        function applyAccessibleFieldLabels(root) {
            if (!root || !root.querySelectorAll) return;
            var labels = root.querySelectorAll('label:not([for])');
            Array.prototype.forEach.call(labels, function (label) {
                if (label.control || label.querySelector('input,select,textarea,button')) return;
                var text = (label.textContent || '').replace(/\s+/g, ' ').trim();
                if (!text || text === '\u00a0') return;
                var group = label.closest('.form-group') || label.parentElement;
                if (!group) return;
                var controls = Array.prototype.filter.call(group.querySelectorAll('input:not([type="hidden"]):not([type="submit"]),select,textarea'), function (control) {
                    return !control.disabled && !control.labels.length && !control.getAttribute('aria-label') && !control.getAttribute('aria-labelledby');
                });
                if (controls.length !== 1) return;
                var control = controls[0];
                if (!control.id) {
                    var id = 'jm-a11y-' + Math.random().toString(36).slice(2, 10);
                    while (document.getElementById(id)) id = 'jm-a11y-' + Math.random().toString(36).slice(2, 10);
                    control.id = id;
                }
                label.htmlFor = control.id;
                if (control.tagName === 'SELECT') {
                    var select2 = control.nextElementSibling;
                    var selection = select2 && select2.querySelector('.select2-selection');
                    if (selection && !selection.getAttribute('aria-label')) selection.setAttribute('aria-label', text);
                }
            });
            Array.prototype.forEach.call(root.querySelectorAll('select:not([aria-label]):not([aria-labelledby])'), function (control) {
                if (control.labels && control.labels.length) return;
                var option = control.options && control.options.length ? control.options[0].textContent.trim() : '';
                var name = (control.name || '').replace(/\[[^\]]*\]/g, '').replace(/[_-]+/g, ' ').trim();
                var label = option && /^(select|choose|all|please)/i.test(option) ? option : name;
                if (label) {
                    control.setAttribute('aria-label', label);
                    var select2 = control.nextElementSibling;
                    var selection = select2 && select2.querySelector('.select2-selection');
                    if (selection && !selection.getAttribute('aria-label')) selection.setAttribute('aria-label', label);
                }
            });
            Array.prototype.forEach.call(root.querySelectorAll('input[type="checkbox"]:not([aria-label]):not([aria-labelledby])'), function (control) {
                if (control.labels && control.labels.length) return;
                var row = control.closest('tr');
                var text = row && row.querySelector('td') ? row.querySelector('td').textContent.replace(/\s+/g, ' ').trim() : '';
                if (text) control.setAttribute('aria-label', 'Select ' + text.slice(0, 100));
                else if (control.id === 'select-all' || control.id === 'ownershipSelectAll') control.setAttribute('aria-label', 'Select all');
            });
        }

        function reinitializeContent(root) {
            if (!$) return;
            $(root).find('.select2').addBack('.select2').each(function () {
                if (!$(this).hasClass('select2-hidden-accessible')) $(this).select2({ theme: 'bootstrap' });
            });
            $(root).find('.select2tag').addBack('.select2tag').each(function () {
                if (!$(this).hasClass('select2-hidden-accessible')) $(this).select2({ theme: 'bootstrap', tags: true });
            });
            $(root).find('[data-toggle="tooltip"]').addBack('[data-toggle="tooltip"]').tooltip();
            $(root).find('[data-toggle="popover"]').addBack('[data-toggle="popover"]').popover();
            applyAccessibleFieldLabels(root);
        }
        function runScripts(root) {
            var scripts = Array.prototype.slice.call(root.querySelectorAll('script'));
            scripts.forEach(function (old) { old.parentNode.removeChild(old); });
            function execute(old) {
                return new Promise(function (resolve) {
                    var originalDocumentAdd = document.addEventListener;
                    var originalWindowAdd = window.addEventListener;
                    function immediateAdd(original, receiver) {
                        return function (type, callback, options) {
                            if ((type === 'DOMContentLoaded' || type === 'load') && typeof callback === 'function') {
                                var readyEvent = new Event(type);
                                try {
                                    Object.defineProperty(readyEvent, 'target', { value: receiver });
                                    Object.defineProperty(readyEvent, 'currentTarget', { value: receiver });
                                } catch (ignore) {}
                                callback.call(receiver, readyEvent);
                                return;
                            }
                            return original.call(receiver, type, callback, options);
                        };
                    }
                    document.addEventListener = immediateAdd(originalDocumentAdd, document);
                    window.addEventListener = immediateAdd(originalWindowAdd, window);
                    var script = document.createElement('script');
                    Array.prototype.forEach.call(old.attributes, function (attr) { script.setAttribute(attr.name, attr.value); });
                    function restore() {
                        document.addEventListener = originalDocumentAdd;
                        window.addEventListener = originalWindowAdd;
                        if (script.parentNode) script.parentNode.removeChild(script);
                        resolve();
                    }
                    if (old.src) {
                        script.onload = restore;
                        script.onerror = restore;
                        script.src = old.src;
                        document.body.appendChild(script);
                    } else {
                        script.text = old.textContent;
                        document.body.appendChild(script);
                        document.body.removeChild(script);
                        restore();
                    }
                });
            }
            return scripts.reduce(function (promise, script) {
                return promise.then(function () { return execute(script); });
            }, Promise.resolve());
        }
        function canAjax(anchor) {
            if (!anchor || anchor.hasAttribute('download') || anchor.target && anchor.target !== '_self') return false;
            if (anchor.closest('[data-no-ajax], .no-ajax')) return false;
            var raw = anchor.getAttribute('href') || '';
            if (!raw || raw === '#' || raw.charAt(0) === '#' || /^(mailto:|tel:|javascript:)/i.test(raw)) return false;
            var url;
            try { url = new URL(anchor.href, location.href); } catch (e) { return false; }
            return url.origin === location.origin && !!url.searchParams.get('_route') && !url.hash;
        }
        function navigate(url, push) {
            if (navigating) {
                pendingNavigation = { url: url, push: push };
                return;
            }
            navigating = true;
            document.body.classList.add('ajax-page-loading');
            fetch(url, { method: 'GET', credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-JM-Partial': '1' } })
                .then(function (response) {
                    if (!response.ok || response.redirected && new URL(response.url).origin !== location.origin) throw new Error('AJAX navigation failed');
                    return response.text();
                })
                .then(function (html) {
                    var parsed = new DOMParser().parseFromString(html, 'text/html');
                    var incoming = parsed.querySelector('.content-wrapper');
                    var current = document.querySelector('.content-wrapper');
                    if (!incoming || !current || !parsed.title || /login|sign in/i.test(parsed.title) && !/login|sign in/i.test(document.title)) throw new Error('Unexpected page response');
                    var replacement = document.importNode(incoming, true);
                    current.parentNode.replaceChild(replacement, current);
                    document.title = parsed.title;
                    if (push) history.pushState({ jmAjax: true }, '', url);
                    syncActiveMenu(url);
                    return runScripts(replacement).then(function () {
                        reinitializeContent(replacement);
                        window.scrollTo(0, 0);
                    });
                })
                .catch(function () {
                    pendingNavigation = null;
                    location.href = url;
                })
                .finally(function () {
                    navigating = false;
                    document.body.classList.remove('ajax-page-loading');
                    if (pendingNavigation) {
                        var next = pendingNavigation;
                        pendingNavigation = null;
                        navigate(next.url, next.push);
                    }
                });
        }
        document.addEventListener('click', function (event) {
            if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            var anchor = event.target.closest ? event.target.closest('a') : null;
            if (!anchor || !anchor.closest('.sidebar-menu') || !canAjax(anchor)) return;
            event.preventDefault();
            navigate(anchor.href, true);
        });
        window.addEventListener('popstate', function () { navigate(location.href, false); });
        syncActiveMenu(location.href);
        reinitializeContent(document.querySelector('.content-wrapper'));
    });
})();
</script>

</body>

</html>
