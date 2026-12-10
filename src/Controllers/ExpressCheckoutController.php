<?php

declare(strict_types=1);


namespace Plugin\s360_unzer_shop5\src\Controllers;

use JTL\Alert\Alert;
use JTL\Helpers\Request;
use JTL\IO\IO;
use JTL\IO\IOResponse;
use JTL\Plugin\Data\PaymentMethod;
use JTL\Plugin\Payment\Method;
use JTL\Plugin\PluginInterface;
use JTL\Session\Frontend;
use JTL\Shop;
use JTL\Shopsetting;
use JTL\Smarty\JTLSmarty;
use Plugin\s360_unzer_shop5\paymentmethod\UnzerApplePayV2;
use Plugin\s360_unzer_shop5\paymentmethod\UnzerGooglePay;
use Plugin\s360_unzer_shop5\src\Exceptions\ExpressCheckoutError;
use Plugin\s360_unzer_shop5\src\Payments\HeidelpayApiAdapter;
use Plugin\s360_unzer_shop5\src\Payments\Traits\HasMetadata;
use Plugin\s360_unzer_shop5\src\Services\ExpressCheckoutService;
use Plugin\s360_unzer_shop5\src\Utils\Config;
use Plugin\s360_unzer_shop5\src\Utils\SessionHelper;
use Throwable;
use UnzerSDK\Resources\Basket;
use UnzerSDK\Resources\PaymentTypes\Googlepay;
use UnzerSDK\Resources\EmbeddedResources\BasketItem;
use UnzerSDK\Resources\TransactionTypes\Authorization;
use UnzerSDK\Resources\TransactionTypes\Charge;

final class ExpressCheckoutController extends Controller
{
    use HasMetadata;

    private readonly ExpressCheckoutService $expressCheckout;
    private readonly HeidelpayApiAdapter $api;
    private readonly SessionHelper $sessionHelper;
    private readonly string $cartPageUrl;
    private readonly string $checkoutPageUrl;

    private const TEMPLATE_ID_EXPRESS_BUTTON = 'template/express_buttons';

    public function __construct(PluginInterface $plugin, JTLSmarty $smarty)
    {
        parent::__construct($plugin, $smarty);

        $this->expressCheckout = new ExpressCheckoutService($plugin, Shop::Container()->getDB());
        $this->api = Shop::Container()->get(HeidelpayApiAdapter::class);
        $this->sessionHelper = new SessionHelper();
        $this->cartPageUrl = Shop::Container()->getLinkService()->getStaticRoute('warenkorb.php');
        $this->checkoutPageUrl = Shop::Container()->getLinkService()->getStaticRoute('bestellvorgang.php');
    }

    /**
     * Add express buttons to mini cart and cart page
     */
    public function handle(): void
    {
        // Clear the express checkout session if needed
        $this->clearSessionIfNeeded();

        // Handle Return Url from Payment Provider (paypal)
        if (Request::getInt('unzer-express')) {
            $this->onPaypalAuthorizationReturn();
        }

        // No express buttons active -> nothing to do here
        if ($this->config->get(Config::USE_EXPRESS_PAYPAL) !== 'on'
            && $this->config->get(Config::USE_EXPRESS_GOOGLEPAY) !== 'on'
            && $this->config->get(Config::USE_EXPRESS_APPLEPAY) !== 'on') {
            return;
        }

        // If customer is not logged in and shop does not allow guest checkout -> nothing to do here
        if (
            !Frontend::getCustomer()->isLoggedIn() &&
            !Shopsetting::getInstance()->getBool('bestellvorgang_unregistriert', CONF_KAUFABWICKLUNG)
        ) {
            return;
        }

        // No articles in the cart or checkout/order completion page (no express checkout possible/needed) -> nothing to do here
        if (
            in_array(Shop::getPageType(), [\PAGE_BESTELLVORGANG, \PAGE_BESTELLABSCHLUSS], true)
            || Frontend::getCart()->gibAnzahlArtikelExt([\C_WARENKORBPOS_TYP_ARTIKEL]) <= 0
        ) {
            return;
        }

        pq('body')->append('<script src="' . $this->plugin->getPaths()->getFrontendURL() . 'js/unzer-express-buttons.min.js?v=' . $this->plugin->getCurrentVersion() . '" defer="defer"></script>');

        // add buttons to mini basket except for basket page to avoid issues with duplicate express buttons on the same page
        // -> currently not supported by unzer
        if (Shop::getPageType() !== PAGE_WARENKORB) {
            try {
                $method = $this->config->get(Config::EXPRESS_BUTTONS_METHOD_MINI_BASKET, 'append');
                $selector = $this->config->get(Config::EXPRESS_BUTTONS_SELECTOR_MINI_BASKET, '.cart-dropdown-buttons');

                pq($selector)->$method(
                    $this->view(self::TEMPLATE_ID_EXPRESS_BUTTON, ['s360_unzer_express_buttons' => $this->prepareButtonViewData('mini_basket')])
                );
            } catch (Throwable $err) {
                $this->debugLog('Could not inject express buttons to mini basket: ' . $err->getMessage());
            }
        }

        // add Buttons to basket page
        if (Shop::getPageType() === PAGE_WARENKORB) {
            try {
                $method = $this->config->get(Config::EXPRESS_BUTTONS_METHOD_BASKET_PAGE, 'after');
                $selector = $this->config->get(Config::EXPRESS_BUTTONS_SELECTOR_BASKET_PAGE, '#cart-checkout-btn');

                pq($selector)->$method(
                    $this->view(self::TEMPLATE_ID_EXPRESS_BUTTON, ['s360_unzer_express_buttons' => $this->prepareButtonViewData('basket_page')])
                );
            } catch (Throwable $err) {
                $this->debugLog('Could not inject express buttons to basket page: ' . $err->getMessage());
            }
        }
    }

    /**
     * @throws \Exception if io endpoint registering failed
     */
    public function registerIoEndpoint(IO $io): void
    {
        $io->register('s360_unzer_shop5:express:paypal', [$this, 'onPaypalAuthorization']);

        $io->register('s360_unzer_shop5:express:googlepay', function(string $paymentTypeId, array $paymentData): IOResponse {
            return $this->safely(function() use ($paymentData, $paymentTypeId) {
                $this->expressCheckout->createCheckoutSessionForGooglePay($paymentData, $paymentTypeId);
                $this->sessionHelper->set(ExpressCheckoutService::SESSION_GOOGLE_PAYMENT_TYPE_ID, $paymentTypeId);
            });
        });

        $io->register('s360_unzer_shop5:express:applepay', function (string $paymentTypeId, array $paymentData, array $shippingContact, array $billingContact): IOResponse {
            return $this->safely(function() use ($paymentTypeId, $shippingContact, $billingContact) {
                $this->expressCheckout->createCheckoutSessionForApplePay($shippingContact, $billingContact, $paymentTypeId);
                $this->sessionHelper->set(ExpressCheckoutService::SESSION_APPLEPAY_PAYMENT_TYPE_ID, $paymentTypeId);
            });
        });
    }

    public function onPaypalAuthorization(string $paymentTypeId): IOResponse
    {
        $paymentMethod = $this->expressCheckout->getPaymentMethod(ExpressCheckoutService::EXPRESS_PAYPAL);
        $bookingMode = $this->config->getPaymentSetting(Config::PAYMENT_BOOKING_MODE, $paymentMethod->getModuleID());

        // Note: gibGesamtsummeWaren() already converts the amount into the customer currency (conversion factor)
        $totalPrice = round(Frontend::getCart()->gibGesamtsummeWaren(true, false), 2);
        $basket = (new Basket())
            ->setTotalValueGross($totalPrice)
            ->setCurrencyCode(Frontend::getCurrency()->getCode());
        $basketItem = (new BasketItem())
            ->setAmountPerUnitGross($totalPrice)
            // Placeholder item, the basket is replaced with the actual cart items when the order is finalized
            ->setTitle((string) Shop::getSettingValue(\CONF_GLOBAL, 'global_shopname'));

        $basket->addBasketItem($basketItem);

        $returnUrl = Shop::Container()->getLinkService()->getStaticRoute('warenkorb.php') . '?unzer-express=1';

        $metaData = $this->createMetadata();
        $metaData->addMetadata('isExpress', '1');

        if ($bookingMode === 'authorize') {
            $authorization = (new Authorization(
                $totalPrice,
                Frontend::getCurrency()->getCode(),
                $returnUrl
            ))
                ->setCheckoutType('express', $paymentTypeId);
            $resultTransaction = $this->api->getCurrentConnection()->performAuthorization($authorization, $paymentTypeId, null, $metaData, $basket);
        } else {
            // Note: with a charge transaction in express checkout the amount is reserved/pending until the order is finalized!
            $charge = (new Charge(
                $totalPrice,
                Frontend::getCurrency()->getCode(),
                $returnUrl
            ))
                ->setCheckoutType('express', $paymentTypeId);
            $resultTransaction = $this->api->getCurrentConnection()->performCharge($charge, $paymentTypeId, null, $metaData, $basket);
        }

        $this->sessionHelper->set(ExpressCheckoutService::SESSION_PAYPAL_PAYMENT_ID, $resultTransaction->getPaymentId());
        $this->sessionHelper->set(ExpressCheckoutService::SESSION_PAYPAL_PAYMENT_TYPE_ID, $paymentTypeId);

        return (new IOResponse())
            ->assignVar('paymentId', $resultTransaction->getPaymentId())
            ->assignVar('redirectUrl', $resultTransaction->getRedirectUrl());
    }

    protected function onPaypalAuthorizationReturn(): void
    {
        $paymentId = $this->sessionHelper->get(ExpressCheckoutService::SESSION_PAYPAL_PAYMENT_ID);
        if (empty($paymentId)) {
            $this->errorLog('Paypal express authorization return failed. Empty paymentId.');
            $this->sessionHelper->redirectError(
                $this->getErrorMessage(),
                'paypal-express-error',
                Shop::Container()->getLinkService()->getStaticRoute('warenkorb.php')
            );
        }

        try {
            $payment = $this->api->fetchPayment($paymentId);

            // Unzer redirects to the return url as well if the customer aborted the payment on PayPal.
            // Only an approved express transaction has the state "resumed" (or success).
            $transaction = $payment->getInitialTransaction();
            if ($transaction === null || !($transaction->isResumed() || $transaction->isSuccess())) {
                $this->onPaypalExpressAborted($paymentId);
            }

            $this->expressCheckout->createCheckoutSessionForPaypal($payment, $this->sessionHelper->get(ExpressCheckoutService::SESSION_PAYPAL_PAYMENT_TYPE_ID));
        } catch (Throwable $err) {
            $this->expressCheckout->resetSessionData();
            ExpressCheckoutService::clearExpressSessionData($this->sessionHelper);
            $this->noticeLog($err->getMessage());
            $redirect = $this->cartPageUrl;
            if ($err instanceof ExpressCheckoutError && $err->hasRedirectUrl()) {
                $redirect = $err->redirectUrl;
            }

            $this->sessionHelper->redirectError(
                $this->getErrorMessage(),
                'paypal-express-error',
                $redirect
            );
        }

        header('Location: ' . $this->checkoutPageUrl);
        die();
    }

    /**
     * The customer did not approve the PayPal express payment (e.g. aborted on PayPal).
     * This is not an error -> clean up and redirect back to the cart with a neutral hint.
     *
     * @SuppressWarnings(PHPMD.ExitExpression)
     */
    private function onPaypalExpressAborted(string $paymentId): never
    {
        $this->debugLog('PayPal express payment ' . $paymentId . ' was not approved by the customer.');
        ExpressCheckoutService::clearExpressSessionData($this->sessionHelper);

        Shop::Container()->getAlertService()->addAlert(
            Alert::TYPE_INFO,
            $this->plugin->getLocalization()->getTranslation(Config::LANG_CANCEL_BY_USER) ?? Config::LANG_CANCEL_BY_USER,
            'paypal-express-aborted',
            ['saveInSession' => true]
        );

        header('Location: ' . $this->cartPageUrl);
        die();
    }

    private function getErrorMessage(): string
    {
        return $this->plugin->getLocalization()->getTranslation(Config::LANG_EXPRESS_CHECKOUT_ERROR)
            ?? Config::LANG_EXPRESS_CHECKOUT_ERROR;
    }

    private function safely(callable $callback): IOResponse
    {
        try {
            $callback();
        } catch (Throwable $err) {
            $this->expressCheckout->resetSessionData();
            ExpressCheckoutService::clearExpressSessionData($this->sessionHelper);
            $this->noticeLog($err->getMessage());
            Shop::Container()->getAlertService()->addDanger($this->getErrorMessage(), 'pay-express-error', [
                'saveInSession' => true,
            ]);

            $redirect = $this->cartPageUrl;
            if ($err instanceof ExpressCheckoutError && $err->hasRedirectUrl()) {
                $redirect = $err->redirectUrl;
            }

            return (new IOResponse())
                ->assignVar('success', false)
                ->assignVar('redirectUrl', $redirect);
        }

        return (new IOResponse())
            ->assignVar('success', true)
            ->assignVar('redirectUrl', $this->checkoutPageUrl);
    }

    private function prepareButtonViewData(string $variant): array
    {
        $api = Shop::Container()->get(HeidelpayApiAdapter::class);

        $paymentMethods = $this->expressCheckout->getPaymentMethods();
        $validPaymentMethods = $paymentMethods
            ->filter(fn(PaymentMethod $paymentMethod) => !empty($this->expressCheckout->getShippingMethods($paymentMethod)))
            ->mapWithKeys(fn(PaymentMethod $paymentMethod) => [
                ExpressCheckoutService::EXPRESS_METHODS[$paymentMethod->getClassName()] => $paymentMethod
            ]);

        $data = [
            'variant' => $variant,
            'locale' => $api->mapToLocale(Frontend::getInstance()->getLanguage()->cISOSprache ?? 'eng'),
            'usePaypal' => $this->config->get(Config::USE_EXPRESS_PAYPAL) && $validPaymentMethods->has(ExpressCheckoutService::EXPRESS_PAYPAL),
            'useApplePay' => $this->config->get(Config::USE_EXPRESS_APPLEPAY) && $validPaymentMethods->has(ExpressCheckoutService::EXPRESS_APPLEPAY),
            'useGooglePay' => $this->config->get(Config::USE_EXPRESS_GOOGLEPAY) && $validPaymentMethods->has(ExpressCheckoutService::EXPRESS_GOOGLEPAY),
        ];
        $publicKey = $api->getKeypairService()->getPublicKey(
            isset(Frontend::getCustomer()->cFirma) && trim(Frontend::getCustomer()->cFirma) !== '',
            (int) Frontend::getCurrency()->getID(),
            (int) Frontend::get('AktiveZahlungsart')
        );

        $data['publicKey'] = trim($publicKey ?? $api->getKeypairService()->getDefaultPublicKey() ?? '');

        // Google Pay Button
        if ($data['useGooglePay']) {
            try {
                /** @var UnzerGooglePay $googlePay */
                $googlePay = Method::create($validPaymentMethods->get(ExpressCheckoutService::EXPRESS_GOOGLEPAY)->moduleID);
                $channelId = $this->getGooglePayChannelId($googlePay->moduleID);
                Shop::Container()->get(SessionHelper::class)->setCheckoutSession(null, $channelId);
                $googlePay->addPayButton($this->smarty);
            } catch (Throwable $err) {
                $data['useGooglePay'] = false;
                $this->debugLog('Could not prepare Google Pay express button: ' . $err->getMessage());
            }
        }

        // Apple Pay Button
        try {
            /** @var UnzerApplePayV2 $applePay */
            $applePay = Method::create($validPaymentMethods->get(ExpressCheckoutService::EXPRESS_APPLEPAY)->moduleID);
            $applePay->addPayButton($this->smarty);
        } catch (Throwable $err) {
            // Ignore
            $data['useApplePay'] = false;
        }

        $hpPayment = $this->smarty->getTemplateVars('hpPayment');

        // fix google pay button size to fill
        if (!empty($hpPayment['googlepay'])) {
            $hpPayment['googlepay']['buttonOptions']['buttonSize'] = 'fill';
        }

        $data['express_button_options'] = [
            'googlePay' => !empty($hpPayment['googlepay']) ? $hpPayment['googlepay'] : null,
            'applePay' => !empty($hpPayment['paymentRequest']) ? $hpPayment['paymentRequest'] : null,
            'keyPairConfig' => $api->getMerchantConfig(),
        ];

        return $data;
    }

    /**
     * Get the Google Pay channel id (gatewayMerchantId).
     *
     * It is saved in the payment settings by UnzerGooglePay::handleAdditional() during a regular checkout. If no
     * regular Google Pay checkout happened yet (e.g. fresh installation), fetch it from the keypair and save it.
     */
    private function getGooglePayChannelId(string $moduleId): ?string
    {
        $channelId = $this->config->getPaymentSetting(Config::GPAY_GATEWAY_MERCHANT_ID, $moduleId);
        if (!empty($channelId)) {
            return $channelId;
        }

        $this->api->getConnectionForSession();
        $channelId = $this->api->getChannelIdForPaymentType(Googlepay::getResourceName());

        if (!empty($channelId)) {
            $this->config->savePaymentSetting(Config::GPAY_GATEWAY_MERCHANT_ID, $moduleId, $channelId);
        }

        return $channelId;
    }

    private function clearSessionIfNeeded(): void
    {
        if (
            Shop::getPageType() === \PAGE_BESTELLVORGANG &&
            (
                Request::verifyGPCDataInt('editZahlungsart') > 0 ||
                Request::verifyGPCDataInt('editVersandart') > 0 ||
                Request::verifyGPCDataInt('editRechnungsadresse') > 0 ||
                Request::verifyGPCDataInt('editLieferadresse') > 0
            )
        ) {
            ExpressCheckoutService::clearExpressSessionData($this->sessionHelper);
        }
    }
}
