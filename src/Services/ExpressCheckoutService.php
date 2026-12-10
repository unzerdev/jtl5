<?php

declare(strict_types=1);

namespace Plugin\s360_unzer_shop5\src\Services;

use Illuminate\Support\Collection;
use JTL\DB\DbInterface;
use JTL\DB\ReturnType;
use JTL\Helpers\ShippingMethod;
use JTL\Plugin\Data\PaymentMethod;
use JTL\Plugin\PluginInterface;
use JTL\Router\Controller\CheckoutController;
use JTL\Session\Frontend;
use JTL\Shipping\DomainObjects\ShippingDTO;
use JTL\Shop;
use JTL\Shopsetting;
use Plugin\s360_unzer_shop5\paymentmethod\HeidelpayPayPal;
use Plugin\s360_unzer_shop5\paymentmethod\UnzerApplePayV2;
use Plugin\s360_unzer_shop5\paymentmethod\UnzerGooglePay;
use Plugin\s360_unzer_shop5\src\Data\ExpressCustomer;
use Plugin\s360_unzer_shop5\src\Exceptions\ExpressCheckoutError;
use Plugin\s360_unzer_shop5\src\Services\ExpressCheckout\ApplePayAddressService;
use Plugin\s360_unzer_shop5\src\Services\ExpressCheckout\GooglePayAddressService;
use Plugin\s360_unzer_shop5\src\Services\ExpressCheckout\AddressService;
use Plugin\s360_unzer_shop5\src\Services\ExpressCheckout\GuestCheckoutService;
use Plugin\s360_unzer_shop5\src\Utils\Compatibility;
use Plugin\s360_unzer_shop5\src\Utils\Config;
use Plugin\s360_unzer_shop5\src\Utils\SessionHelper;
use UnzerSDK\Resources\Payment;

final class ExpressCheckoutService
{
    /**
     * @var array<class-string, string>
     */
    public const EXPRESS_METHODS = [
        HeidelpayPayPal::class => self::EXPRESS_PAYPAL,
        UnzerApplePayV2::class => self::EXPRESS_APPLEPAY,
        UnzerGooglePay::class => self::EXPRESS_GOOGLEPAY,
    ];

    public const EXPRESS_PAYPAL = 'paypal';
    public const EXPRESS_APPLEPAY = 'applepay';
    public const EXPRESS_GOOGLEPAY = 'googlepay';


    public const SESSION_PAYPAL_PAYMENT_ID = 'paypal-express-checkout-payment-id';
    public const SESSION_PAYPAL_PAYMENT_TYPE_ID = 'paypal-express-checkout-payment-type-id';
    public const SESSION_GOOGLE_PAYMENT_TYPE_ID = 'google-express-checkout-payment-type-id';
    public const SESSION_APPLEPAY_PAYMENT_TYPE_ID = 'applepay-express-checkout-payment-type-id';

    /**
     * Session keys used by each express payment method
     *
     * @var array<string, string[]>
     */
    private const SESSION_KEYS = [
        self::EXPRESS_PAYPAL => [self::SESSION_PAYPAL_PAYMENT_ID, self::SESSION_PAYPAL_PAYMENT_TYPE_ID],
        self::EXPRESS_GOOGLEPAY => [self::SESSION_GOOGLE_PAYMENT_TYPE_ID],
        self::EXPRESS_APPLEPAY => [self::SESSION_APPLEPAY_PAYMENT_TYPE_ID],
    ];

    private readonly GooglePayAddressService $googlePayAddressService;
    private readonly ApplePayAddressService $applePayAddressService;
    private readonly AddressService $addressService;
    private readonly SessionHelper $sessionHelper;
    private readonly GuestCheckoutService $guestService;
    private readonly Config $config;

    private ?CheckoutController $checkoutController = null;

    public function __construct(public readonly PluginInterface $plugin, public readonly DbInterface $database)
    {
        $this->addressService = new AddressService($this->database);
        $this->googlePayAddressService = new GooglePayAddressService($this->addressService);
        $this->applePayAddressService = new ApplePayAddressService($this->addressService);
        $this->sessionHelper = Shop::Container()->get(SessionHelper::class);
        $this->guestService = new GuestCheckoutService();
        $this->config = new Config();
    }

    /**
     * @throws ExpressCheckoutError
     */
    public function createCheckoutSessionForGooglePay(array $paymentData, ?string $paymentMethodId): void
    {
        $customer = $this->googlePayAddressService->getCustomerFromProvider($paymentData);
        $this->startCheckoutWithNormalizedCustomer($customer, self::EXPRESS_GOOGLEPAY, $paymentMethodId);
    }

    /**
     * @throws ExpressCheckoutError
     */
    public function createCheckoutSessionForApplePay(array $shippingContact, array $billingContact, ?string $paymentId): void
    {
        $customer = $this->applePayAddressService->getCustomerFromProvider($shippingContact, $billingContact);
        $this->startCheckoutWithNormalizedCustomer($customer, self::EXPRESS_APPLEPAY, $paymentId);
    }

    /**
     * @throws ExpressCheckoutError
     */
    public function createCheckoutSessionForPaypal(Payment $payment, ?string $paymentMethodId): void
    {
        $customer = $this->addressService->getCustomerFromProvider($payment);
        $this->startCheckoutWithNormalizedCustomer($customer, self::EXPRESS_PAYPAL, $paymentMethodId);
    }

    /**
     * @param PaymentMethod $paymentMethod
     * @return array<array{kVersandart: string, cName: string}>
     */
    public function getShippingMethods(PaymentMethod $paymentMethod): array
    {
        return Shop::Container()->getDB()->queryPrepared(
            'SELECT tversandart.* FROM tversandart
            LEFT JOIN tversandartzahlungsart ON tversandart.kVersandart = tversandartzahlungsart.kVersandart
            WHERE tversandartzahlungsart.kZahlungsart = :id',
            ['id' => $paymentMethod->getMethodID()],
            ReturnType::ARRAY_OF_ASSOC_ARRAYS
        );
    }

    /**
     * @return Collection<array-key, PaymentMethod>
     */
    public function getPaymentMethods(): Collection
    {
        return collect($this->plugin->getPaymentMethods()->getMethods())
            ->filter(fn(PaymentMethod $paymentMethod) => array_key_exists($paymentMethod->getClassName(), self::EXPRESS_METHODS));
    }

    public function getPaymentMethod(string $paymentMethodId): PaymentMethod
    {
        $paymentMethod = $this->getPaymentMethods()
            ->mapWithKeys(fn(PaymentMethod $paymentMethod) => [
                ExpressCheckoutService::EXPRESS_METHODS[$paymentMethod->getClassName()] => $paymentMethod
            ])
            ->get($paymentMethodId);

        if ($paymentMethod === null) {
            throw new \InvalidArgumentException("Express payment method for {$paymentMethodId} not found");
        }

        return $paymentMethod;
    }

    /**
     * Get the express method type ('googlepay'|'applepay'|'paypal') if the current checkout was started via
     * an express button of the given payment method, null otherwise.
     */
    public static function getActiveExpressMethod(SessionHelper $sessionHelper, object $paymentMethod): ?string
    {
        foreach (self::EXPRESS_METHODS as $className => $paymentMethodType) {
            if (!$paymentMethod instanceof $className) {
                continue;
            }

            // The first session key of each express method is set once the express checkout has been started
            $sessionKey = self::SESSION_KEYS[$paymentMethodType][0];

            return !empty($sessionHelper->get($sessionKey)) ? $paymentMethodType : null;
        }

        return null;
    }

    /**
     * @param 'googlepay'|'applepay'|'paypal' $paymentMethodType
     * @throws ExpressCheckoutError
     */
    private function startCheckoutWithNormalizedCustomer(ExpressCustomer $customer, string $paymentMethodType, ?string $paymentMethodId): void
    {
        // Remove leftovers of other express methods (e.g. an aborted PayPal express payment)
        $this->resetSessionData();
        self::clearExpressSessionData($this->sessionHelper, $paymentMethodType);

        // Create guest account IFF shop allows guest checkout
        if (!Frontend::getCustomer()->isLoggedIn()) {
            if (Shopsetting::getInstance($this->database)->getBool('bestellvorgang_unregistriert', CONF_KAUFABWICKLUNG)) {
                $this->guestService->createGuestAccount($customer);
            } else {
                throw new ExpressCheckoutError('Customer is not logged in and guest checkout is disabled. Abort');
            }
        }

        // Do not use incomplete shipping addresses (placeholders) of the provider for the order
        if ($customer->shippingAddress === null || !$this->addressService->isAddressComplete($customer->shippingAddress)) {
            throw ExpressCheckoutError::withRedirect(
                'Shipping address of the express payment method is incomplete',
                Shop::Container()->getLinkService()->getStaticRoute('bestellvorgang.php') . '?editLieferadresse=1'
            );
        }

        $this->setCheckoutShippingMethod($customer, $paymentMethodType);
        $this->setCheckoutPaymentMethod($paymentMethodType, $paymentMethodId);
    }

    /**
     * Resets all basket and session information regarding shipping method, packagings and payment method (it depends on the shipping method!)
     * Note that this does not reset the use of shop credit like the initial load of the checkout page because the credit does not depend on the shipping method.
     */
    public function resetSessionData(): void
    {
        Frontend::getCart()->loescheSpezialPos(\C_WARENKORBPOS_TYP_VERPACKUNG)
            ->loescheSpezialPos(\C_WARENKORBPOS_TYP_VERSANDPOS)
            ->loescheSpezialPos(\C_WARENKORBPOS_TYP_VERSANDZUSCHLAG)
            ->loescheSpezialPos(\C_WARENKORBPOS_TYP_VERSAND_ARTIKELABHAENGIG)
            ->loescheSpezialPos(\C_WARENKORBPOS_TYP_NACHNAHMEGEBUEHR)
            ->loescheSpezialPos(\C_WARENKORBPOS_TYP_ZAHLUNGSART)
            ->loescheSpezialPos(\C_WARENKORBPOS_TYP_ZINSAUFSCHLAG)
            ->loescheSpezialPos(\C_WARENKORBPOS_TYP_BEARBEITUNGSGEBUEHR);

        unset(
            $_SESSION['Verpackung'],
            $_SESSION['Versandart'],
            $_SESSION['Zahlungsart'],
            $_SESSION['AktiveVersandart'],
            $_SESSION['AktiveZahlungsart']
        );

        $this->sessionHelper->clearCheckoutSession();
    }

    /**
     * Removes all express checkout related session data.
     *
     * @param string|null $exceptPaymentMethodType keep the data of this express method ('googlepay'|'applepay'|'paypal')
     */
    public static function clearExpressSessionData(SessionHelper $sessionHelper, ?string $exceptPaymentMethodType = null): void
    {
        foreach (self::SESSION_KEYS as $paymentMethodType => $keys) {
            if ($paymentMethodType === $exceptPaymentMethodType) {
                continue;
            }

            foreach ($keys as $key) {
                $sessionHelper->clear($key);
            }
        }
    }

    /**
     * @param 'googlepay'|'applepay'|'paypal' $paymentMethodType
     *
     * @throws ExpressCheckoutError if we cannot set a valid shipping method for the checkout
     */
    private function setCheckoutShippingMethod(ExpressCustomer $customer, string $paymentMethodType): void
    {
        // Get possible shipping methods
        $possibleShippingMethods = $this->getPossibleShippingMethods($customer);

        if (empty($possibleShippingMethods)) {
            throw new ExpressCheckoutError('No possible shipping methods available for payment method: ' . $paymentMethodType);
        }

        // Get preferred shipping method
        $preferredShippingMethodId = match ($paymentMethodType) {
            self::EXPRESS_GOOGLEPAY => (int) $this->config->get(Config::DEFAULT_EXPRESS_SHIPPING_METHOD_GOOGLEPAY, -1),
            self::EXPRESS_APPLEPAY => (int) $this->config->get(Config::DEFAULT_EXPRESS_SHIPPING_METHOD_APPLEPAY, -1),
            self::EXPRESS_PAYPAL => (int) $this->config->get(Config::DEFAULT_EXPRESS_SHIPPING_METHOD_PAYPAL, -1),
            default => -1
        };

        $preferredShippingMethod = array_filter(
            $possibleShippingMethods,
            static fn(/** @var ShippingDTO|object{kVersandart: int|null, cName: string} $method */ $method) => (int) ($method->kVersandart ?? $method->id) === $preferredShippingMethodId
        );
        /** @var ShippingDTO|object{kVersandart: int|null, cName: string}|null $preferredShippingMethod */
        $preferredShippingMethod = !empty($preferredShippingMethod) ? current($preferredShippingMethod) : null;

        // Get either preferred shipping method or first possible shipping
        $shippingMethod = $preferredShippingMethod ?? $this->getFirstShippingMethod($possibleShippingMethods, $paymentMethodType);

        // checks if shipping method is valid and updates checkout session
        if (Compatibility::isShopAtLeast52()) {
            $shippingMethodIsValid = $this->getCheckoutController()->shippingMethodIsValid($shippingMethod->kVersandart ?? $shippingMethod->id);
        } else {
            // We use the shop function versandartKorrekt which adds the shipping method and packings by itself
            require_once PFAD_ROOT . PFAD_INCLUDES . 'bestellvorgang_inc.php';

            /** @noinspection PhpUndefinedFunctionInspection */
            $shippingMethodIsValid = versandartKorrekt($shippingMethod->kVersandart ?? $shippingMethod->id);
        }

        if (!$shippingMethodIsValid) {
            throw new ExpressCheckoutError('Failed to set shipping method: ' . ($shippingMethod->cName ?? $shippingMethod->name ?? ''));
        }
    }

    /**
     * @throws ExpressCheckoutError if we cannot set the payment method for whatever reason
     */
    private function setCheckoutPaymentMethod(string $paymentMethodType, ?string $paymentMethodId): void
    {
        $paymentMethod = $this->getPaymentMethod($paymentMethodType);

        // make sure that using the credits did not send us to a sum of 0 - this cant be paid with an express payment method
        if (Frontend::getCart()->gibGesamtsummeWaren(true) < 0.01) {
            throw new ExpressCheckoutError('Cart sum is equal/less than zero');
        }

        $this->sessionHelper->setCheckoutSession($paymentMethodId); // We have to set the payment method id before checking the payment method otherwise handleAdditional will return false due to missing resourceId
        if (Compatibility::isShopAtLeast52()) {
            $paymentSetResult = $this->getCheckoutController()->checkPaymentMethod($paymentMethod->getMethodID());
        } else {
            /** @noinspection PhpUndefinedFunctionInspection */
            $paymentSetResult = zahlungsartKorrekt($paymentMethod->getMethodID());
        }

        if ($paymentSetResult !== 2) {
            // Something went wrong, don't know what exactly
            throw new ExpressCheckoutError('Could not verify payment method: ' . $paymentMethod->getName());
        }
    }

    private function getCheckoutController(): ?CheckoutController
    {
        if (Compatibility::isShopAtLeast52() && $this->checkoutController === null) {
            $this->checkoutController = new CheckoutController(
                $this->database,
                Shop::Container()->getCache(),
                Shop::getState(),
                Shopsetting::getInstance($this->database, Shop::Container()->getCache())->getAll(),
                Shop::Container()->getAlertService()
            );
            $this->checkoutController->init();
        }

        return $this->checkoutController;
    }

    /**
     * @param ExpressCustomer $customer
     * @return array{object{kVersandart: int|null, cName: string}}
     */
    private function getPossibleShippingMethods(ExpressCustomer $customer): array
    {
        if (Compatibility::isShopAtLeast55()) {
            return Shop::Container()->getShippingService()->getPossibleShippingMethods(
                Frontend::getCustomer(),
                Frontend::getCustomerGroup(),
                $customer->shippingAddress?->cLand ?? Frontend::getCustomer()->cLand,
                Frontend::getCurrency(),
                $customer->shippingAddress?->cPLZ ?? Frontend::getCustomer()->cPLZ,
                Frontend::getCart()->PositionenArr
            );
        }

        return ShippingMethod::getPossibleShippingMethods(
            $customer->shippingAddress?->cLand ?? Frontend::getCustomer()->cLand,
                $customer->shippingAddress?->cPLZ ?? Frontend::getCustomer()->cPLZ,
                ShippingMethod::getShippingClasses(Frontend::getCart()),
                Frontend::getCustomerGroup()->getID(),
        );
    }

    /**
     * @return ShippingDTO|object{kVersandart: int|null, cName: string}
     */
    private function getFirstShippingMethod(array $possibleShippingMethods, string $paymentMethodType)
    {
        if (Compatibility::isShopAtLeast55()) {
            return Shop::Container()->getShippingService()->getFirstShippingMethod(
                $possibleShippingMethods,
                Frontend::getCustomerGroup()->getID(),
                $this->getPaymentMethod($paymentMethodType)->getMethodID()
            );
        }

        return ShippingMethod::getFirstShippingMethod(
            $possibleShippingMethods,
            $this->getPaymentMethod($paymentMethodType)->getMethodID()
        );
    }
}
