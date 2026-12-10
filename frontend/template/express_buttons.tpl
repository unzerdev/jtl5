{if $s360_unzer_express_buttons.variant === 'basket_page'}
    <div class="row">
        <div class="col col-12">
            {include file='partials/express_buttons.tpl'}
        </div>
    </div>
{elseif $s360_unzer_express_buttons.variant === 'mini_basket'}
    <div class="col col-12">
        {include file='partials/express_buttons.tpl'}
    </div>
{/if}

