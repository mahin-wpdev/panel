{include file="sections/header.tpl"}

<div class="row">
    <div class="col-sm-12 col-md-12">
        <div class="panel panel-primary panel-hovered panel-stacked mb30">
            <div class="panel-heading">{Lang::T('Recharge Account')}</div>
            <div class="panel-body">
                <form class="form-horizontal" method="post" role="form" action="{Text::url('')}plan/recharge-confirm">
                    <input type="hidden" name="csrf_token" value="{$csrf_token}">
                    <div class="form-group">
                        <label class="col-md-2 control-label">{Lang::T('Select Account')}</label>
                        <div class="col-md-6">
                            <select id="personSelect" class="form-control"
                                name="id_customer" style="width: 100%"
                                data-placeholder="{Lang::T('Select a customer')}...">
                                {if $cust}
                                    <option value="{$cust['id']}">{$cust['username']} &bull; {$cust['fullname']} &bull;
                                        {$cust['email']}</option>
                                {/if}
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="col-md-2 control-label">{Lang::T('Type')}</label>
                        <div class="col-md-6">
                            <label><input type="radio" id="Hot" name="type" value="Hotspot" {if $prefill_type eq 'Hotspot'}checked{/if}>
                                {Lang::T('Hotspot Plans')}</label>
                            <label><input type="radio" id="POE" name="type" value="PPPOE" {if $prefill_type eq 'PPPOE'}checked{/if}>
                                {Lang::T('PPPOE Plans')}</label>
                            <label><input type="radio" id="VPN" name="type" value="VPN" {if $prefill_type eq 'VPN'}checked{/if}> {Lang::T('VPN Plans')}</label>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="col-md-2 control-label">{Lang::T('Routers')}</label>
                        <div class="col-md-6">
                            <select id="server" data-type="server" name="server" class="form-control">
                                <option value=''>{Lang::T('Select Routers')}</option>
                                {if $radius_enabled}<option value="radius">Radius</option>{/if}
                                {foreach $recharge_routers as $router}
                                    <option value="{$router['name']|escape}">{$router['name']|escape}</option>
                                {/foreach}
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="col-md-2 control-label">{Lang::T('Service Plan')}</label>
                        <div class="col-md-6">
                            <select id="plan" name="plan" class="form-control">
                                <option value=''>{Lang::T('Select Plans')}</option>
                                {foreach $recharge_plans as $rechargePlan}
                                    <option value="{$rechargePlan['id']}"
                                        data-plan-type="{$rechargePlan['type']|escape}"
                                        data-plan-router="{$rechargePlan['routers']|escape}"
                                        data-plan-radius="{$rechargePlan['is_radius']}"
                                        data-plan-enabled="{$rechargePlan['enabled']}">
                                        {if $rechargePlan['enabled'] neq 1}DISABLED PLAN &bull; {/if}
                                        {$rechargePlan['name_plan']} &bull; {Lang::moneyFormat($rechargePlan['price'])}
                                        {if $rechargePlan['prepaid'] neq 'yes'} &bull; POSTPAID {/if}
                                    </option>
                                {/foreach}
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="col-md-2 control-label">{Lang::T('Using')}</label>
                        <div class="col-md-6">
                            <select name="using" class="form-control">
                                {foreach $usings as $using}
                                    <option value="{trim($using)}">{trim(ucWords($using))}</option>
                                {/foreach}
                                {if $_c['enable_balance'] eq 'yes'}
                                    <option value="balance">{Lang::T('Customer Balance')}</option>
                                {/if}
                                {if in_array($_admin['user_type'],['SuperAdmin','Admin'])}
                                    <option value="zero">{$_c['currency_code']} 0</option>
                                {/if}
                            </select>
                        </div>
                        <p class="help-block col-md-4">{Lang::T('Postpaid Recharge for the first time use')}
                            {$_c['currency_code']} 0</p>
                    </div>
                    <div class="form-group">
                        <div class="col-lg-offset-2 col-lg-10">
                            <button class="btn btn-success"
                                onclick="return ask(this, '{Lang::T('Continue the Recharge process')}?')"
                                type="submit">{Lang::T('Recharge')}</button>
                            {Lang::T('Or')} <a href="{Text::url('')}customers/list">{Lang::T('Cancel')}</a>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<script>
$(function () {
    var prefillType = {$prefill_type|json_encode nofilter};
    var prefillServer = {$prefill_server|json_encode nofilter};
    var prefillPlan = {$prefill_plan_id|json_encode nofilter};
    var customerSearchUrl = {$customer_search_url|json_encode nofilter};

    {literal}
    function filterRechargePlans() {
        var type = $('input[name="type"]:checked').val();
        var server = $('#server').val();
        var $plan = $('#plan');
        var selected = String(prefillPlan || '');
        $plan.find('option').each(function () {
            if (!this.value) return;
            var $option = $(this);
            var typeMatch = $option.attr('data-plan-type') === type;
            var routerMatch = server === 'radius'
                ? $option.attr('data-plan-radius') === '1'
                : $option.attr('data-plan-router') === server;
            var enabledMatch = $option.attr('data-plan-enabled') === '1';
            var visible = !!type && !!server && typeMatch && routerMatch && enabledMatch;
            $option.prop('disabled', !visible).prop('hidden', !visible);
        });
        if (!selected || !$plan.find('option').filter(function () {
            return this.value === selected && !this.disabled;
        }).length) selected = '';
        $plan.val(selected).trigger('change.select2');
    }

    $('input[name="type"]').on('change.adminRecharge', function () {
        prefillPlan = '';
        filterRechargePlans();
    });
    $('#server').on('change.adminRecharge', function () {
        prefillPlan = '';
        filterRechargePlans();
    });
    if (prefillType) $('input[name="type"][value="' + prefillType + '"]').prop('checked', true);
    if (prefillServer) $('#server').val(prefillServer);
    filterRechargePlans();

    // Shared footer initializes generic Select2 on DOM ready. Replace only this
    // customer selector after page load so its AJAX search config is not overwritten.
    // These three controls are intentionally excluded from the shared footer's
    // generic .select2 initializer. Initialize each exactly once here.
    window.addEventListener('load', function () {
        if (!$.fn.select2 || window.adminRechargeSelectsReady) return;
        window.adminRechargeSelectsReady = true;
        var $customer = $('#personSelect');
        var initiallySelectedCustomerId = String($customer.val() || '');
        $customer.select2({
            theme: 'bootstrap',
            width: '100%',
            minimumInputLength: 1,
            ajax: {
                url: customerSearchUrl,
                dataType: 'json',
                delay: 250,
                data: function (params) { return { s: params.term || '' }; },
                processResults: function (data) { return data; },
                cache: true
            }
        });
        $('#server, #plan').select2({ theme: 'bootstrap', width: '100%' });
        $customer.on('select2:select.adminRecharge', function (event) {
            var selected = event.params && event.params.data ? String(event.params.data.id || '') : '';
            if (!selected || selected === initiallySelectedCustomerId || window.adminRechargeNavigating) return;
            window.adminRechargeNavigating = true;
            window.location.replace(window.location.origin + '/?_route=plan/recharge/' + encodeURIComponent(selected));
        });
    }, { once: true });

    $('form[action*="plan/recharge-confirm"]').on('submit', function (event) {
        if (!$('[name="id_customer"]').val() || !$('input[name="type"]:checked').val() || !$('#server').val() || !$('#plan').val()) {
            event.preventDefault();
            alert('Please select a customer, service type, router and package before continuing.');
            return false;
        }
    });
    {/literal}
});
</script>

{include file="sections/footer.tpl"}
