<?php

declare(strict_types=1);

namespace Plugin\s360_unzer_shop5\paymentmethod;

use JTL\Checkout\Bestellung;
use JTL\Session\Frontend;
use JTL\Shop;
use Plugin\s360_unzer_shop5\src\Payments\Traits\HasSavedPaymentData;
use Plugin\s360_unzer_shop5\src\Payments\Traits\SupportsB2B;
use Plugin\s360_unzer_shop5\src\Services\ExpressCheckoutService;
use UnzerSDK\Resources\PaymentTypes\BasePaymentType;
use UnzerSDK\Resources\TransactionTypes\AbstractTransactionType;
use UnzerSDK\Resources\TransactionTypes\Charge;
use Plugin\s360_unzer_shop5\src\Payments\HeidelpayPaymentMethod;
use Plugin\s360_unzer_shop5\src\Payments\Interfaces\CancelableInterface;
use Plugin\s360_unzer_shop5\src\Payments\Interfaces\RedirectPaymentInterface;
use Plugin\s360_unzer_shop5\src\Payments\Traits\CancelPaymentTransaction;
use Plugin\s360_unzer_shop5\src\Payments\Traits\HasAuthorization;
use Plugin\s360_unzer_shop5\src\Payments\Traits\HasBasket;
use Plugin\s360_unzer_shop5\src\Payments\Traits\HasCustomer;
use Plugin\s360_unzer_shop5\src\Payments\Traits\HasDirectCharge;
use Plugin\s360_unzer_shop5\src\Payments\Traits\HasMetadata;
use Plugin\s360_unzer_shop5\src\Utils\Config;

/**
 * Heidelpay Paypal Payment Method.
 *
 * PayPal Holdings, Inc. is an American company operating a worldwide online payments system
 * that supports online money transfers and serves as an electronic alternative to
 * traditional paper methods like cheques and money orders.
 *
 * The customer has to sign up for a PayPal account.
 * Afterwards there is no need to enter the payment details again during the payment process.
 *
 * PayPal Express is handled via the express checkout (see ExpressCheckoutController / ExpressCheckoutService).
 *
 * @see https://docs.heidelpay.com/docs/paypal-payment
 */
class HeidelpayPayPal extends HeidelpayPaymentMethod implements RedirectPaymentInterface, CancelableInterface
{
    use CancelPaymentTransaction;
    use HasBasket;
    use HasCustomer;
    use HasAuthorization;
    use HasDirectCharge;
    use HasMetadata;
    use HasSavedPaymentData;
    use SupportsB2B;

    /**
     * Although Paypal support both auth as well as charge calls, we only support Direct Charge.
     *
     * We assign a customer with a shipping address to the charge to allow for "PayPal buyer protection"
     *
     * @inheritDoc
     * @return AbstractTransactionType|Charge
     */
    protected function performTransaction(BasePaymentType $payment, Bestellung $order): AbstractTransactionType
    {
        $expressPaymentId = $this->sessionHelper->get(ExpressCheckoutService::SESSION_PAYPAL_PAYMENT_ID);
        if (!empty($expressPaymentId)) {
            try {
                return $this->payExpress($expressPaymentId, $order);
            } catch (\Throwable $err) {
                // Do NOT fall back to a regular PayPal payment: the express payment would stay open (and the amount
                // reserved) while a second payment is created. Cancel it and abort the checkout instead.
                $this->errorLog(
                    'PayPal express payment ' . $expressPaymentId . ' could not be finalized: ' . $err->getMessage(),
                    static::class
                );
                $this->cancelExpressPayment($expressPaymentId);
                ExpressCheckoutService::clearExpressSessionData($this->sessionHelper);

                throw $err;
            }
        }

        /** @var Config $config */
        $config = Shop::Container()->get(Config::class);
        if ($config->getPaymentSetting(Config::ALLOW_SAVE, $this->moduleID) === 'Y') {
            $this->savePaymentData($payment);
        }

        // Create a customer with shipping address for Paypal's Buyer Protection
        $shopCustomer = $this->sessionHelper->getFrontendSession()->getCustomer();
        $customer = $this->createOrFetchHeidelpayCustomer($this->adapter, $this->sessionHelper, $this->isB2BCustomer($shopCustomer));
        $customer->setShippingAddress($this->createHeidelpayAddress($order->Lieferadresse));
        $customer->setBillingAddress($this->createHeidelpayAddress($order->oRechnungsadresse));

        $this->debugLog('Customer Resource: ' . $customer->jsonSerialize(), static::class);

        // Update existing customer resource if needed
        if ($customer->getId()) {
            $customer = $this->adapter->getCurrentConnection()->updateCustomer($customer);
            $this->debugLog('Updated Customer Resource: ' . $customer->jsonSerialize(), static::class);
        }

        // Create Basket
        $session = $this->sessionHelper->getFrontendSession();
        $basket = $this->createHeidelpayBasket(
            Frontend::getCart(),
            $order->Waehrung,
            $session->getLanguage(),
            $order->cBestellNr ?? $payment->getId()
        );
        $this->debugLog('Basket Resource: ' . $basket->jsonSerialize(), static::class);

        // Authorize payment
        if ($config->getPaymentSetting(Config::PAYMENT_BOOKING_MODE, $this->moduleID) === 'authorize') {
            return $this->adapter->getCurrentConnection()->performAuthorization(
                $this->createAuthorization($shopCustomer, $order, false),
                $payment->getId(),
                $customer,
                $this->createMetadata(),
                $basket
            );
        }

        return $this->adapter->getCurrentConnection()->performCharge(
            $this->createCharge($order),
            $payment->getId(),
            $customer,
            $this->createMetadata(),
            $basket
        );
    }

    /**
     * Try to cancel an express payment which could not be finalized, so the amount is not reserved any longer.
     */
    private function cancelExpressPayment(string $paymentId): void
    {
        try {
            $this->adapter->getCurrentConnection()->cancelPayment($paymentId);
        } catch (\Throwable $err) {
            // Expected for payments which are still pending (Unzer does not allow cancelling them) -> notice only
            $this->noticeLog(
                'Could not cancel PayPal express payment ' . $paymentId . ': ' . $err->getMessage(),
                static::class
            );
        }
    }

    private function payExpress(string $paymentId, Bestellung $order): AbstractTransactionType
    {
        $this->adapter->getConnectionForOrder($order);
        $payment = $this->adapter->fetchPayment($paymentId);

        // Update Basket
        $basket = $this->createHeidelpayBasket(
            Frontend::getCart(),
            $order->Waehrung,
            Frontend::getInstance()->getLanguage(),
            $order->cBestellNr ?? $payment->getId()
        );
        $basket->setId($payment->getBasket()->getId());

        $this->adapter->getCurrentConnection()->updateBasket($basket);

        // Update the customer resource linked to the express payment (created by PayPal on approval) with the
        // addresses of the order, e.g. for PayPal's Buyer Protection.
        // Note: Do not use the customer resource of the shop session, as it is not linked to the express payment.
        $shopCustomer = Frontend::getCustomer();
        $customerId = $payment->getCustomer()?->getId();
        if (!empty($customerId)) {
            $customer = $this->adapter->getCurrentConnection()->fetchCustomer($customerId);
            $customer->setShippingAddress($this->createHeidelpayAddress($order->Lieferadresse));
            $customer->setBillingAddress($this->createHeidelpayAddress($order->oRechnungsadresse));
            // The customer resource created by PayPal has no language -> use the shop customer's language
            $this->setCustomerLanguage($customer);
            $this->debugLog('Customer Resource: ' . $customer->jsonSerialize(), static::class);

            $customer = $this->adapter->getCurrentConnection()->updateCustomer($customer);
            $this->debugLog('Updated Customer Resource: ' . $customer->jsonSerialize(), static::class);
        } else {
            $this->debugLog('PayPal express payment ' . $payment->getId() . ' has no customer resource. Skip customer update.', static::class);
        }

        // Charge or Authorize
        if (empty($payment->getCharges())) {
            $authorization =  $this->createAuthorization($shopCustomer, $order, false);
            return $this->adapter->getCurrentConnection()->updateAuthorization($payment->getId(), $authorization);
        }

        return $this->adapter->getCurrentConnection()->updateCharge($payment->getId(), $this->createCharge($order));
    }
}
