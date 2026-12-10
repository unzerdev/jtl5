<?php

declare(strict_types=1);


namespace Plugin\s360_unzer_shop5\src\Controllers\Admin;

use JTL\Helpers\Form;
use JTL\Plugin\Data\PaymentMethod;
use JTL\Shop;
use Plugin\s360_unzer_shop5\src\Services\ExpressCheckoutService;
use Plugin\s360_unzer_shop5\src\Utils\Config;
use JTL\Helpers\Request;
use Plugin\s360_unzer_shop5\src\Utils\JtlLinkHelper;

final class AdminExpressCheckoutController extends AdminController
{
    public function handle(): string
    {
        if (Form::validateToken() && Request::hasGPCData('saveExpressCheckout') && Request::postInt('saveExpressCheckout')) {
            $this->save();
        }

        $expressService = new ExpressCheckoutService($this->plugin, Shop::Container()->getDB());

        $settings = $this->smarty->getTemplateVars('hpSettings');
        $settings['formAction'] = (new JtlLinkHelper())->getFullAdminTabUrl(JtlLinkHelper::ADMIN_TAB_EXPRESS_CHECKOUT);
        $settings['config'] = $this->config->all();
        $settings['paymentMethods'] = $expressService->getPaymentMethods()
            ->mapWithKeys(fn(PaymentMethod $paymentMethod) => [
                ExpressCheckoutService::EXPRESS_METHODS[$paymentMethod->getClassName()] => $expressService->getShippingMethods($paymentMethod)
            ]);

        return $this->view('template/express_checkout', [
            'hpSettings' => $settings,
        ]);
    }

    private function save(): void
    {
        $settings = [
            Config::USE_EXPRESS_PAYPAL,
            Config::USE_EXPRESS_APPLEPAY,
            Config::USE_EXPRESS_GOOGLEPAY,
            Config::EXPRESS_BUTTONS_METHOD_BASKET_PAGE,
            Config::EXPRESS_BUTTONS_SELECTOR_BASKET_PAGE,
            Config::EXPRESS_BUTTONS_METHOD_MINI_BASKET,
            Config::EXPRESS_BUTTONS_SELECTOR_MINI_BASKET,
            Config::DEFAULT_EXPRESS_SHIPPING_METHOD_APPLEPAY,
            Config::DEFAULT_EXPRESS_SHIPPING_METHOD_GOOGLEPAY,
            Config::DEFAULT_EXPRESS_SHIPPING_METHOD_PAYPAL,
        ];

        foreach ($settings as $setting) {
            $this->config->set($setting, Request::postVar($setting, ''));
        }

        $this->addSuccess(__('Die Einstellungen wurden erfolgreich gespeichert.'));
        $this->config->save();
    }
}
