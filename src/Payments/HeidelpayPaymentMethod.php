<?php // phpcs:disable PSR1.Files.SideEffects.FoundWithSymbols
declare(strict_types=1);

namespace Plugin\s360_unzer_shop5\src\Payments;

use JTL\Alert\Alert;
use JTL\Backend\Notification;
use JTL\Backend\NotificationEntry;
use JTL\Checkout\Bestellung;
use JTL\Helpers\Form;
use JTL\Helpers\Request;
use JTL\Helpers\Text;
use JTL\Plugin\Data\PaymentMethod;
use JTL\Plugin\Payment\Method;
use JTL\Plugin\PluginInterface;
use JTL\Session\Frontend;
use JTL\Shop;
use Plugin\s360_unzer_shop5\Bootstrap;
use Plugin\s360_unzer_shop5\src\Foundation\ServiceProvider;
use Plugin\s360_unzer_shop5\src\Payments\Interfaces\HandleStepAdditionalInterface;
use Plugin\s360_unzer_shop5\src\Payments\Interfaces\NotificationInterface;
use Plugin\s360_unzer_shop5\src\Payments\Interfaces\PaymentStatusInterface;
use Plugin\s360_unzer_shop5\src\Payments\Traits\HasPayStatus;
use Plugin\s360_unzer_shop5\src\Payments\Traits\HasState;
use Plugin\s360_unzer_shop5\src\Payments\Traits\PriceCurrencyConverter;
use Plugin\s360_unzer_shop5\src\Services\ExpressCheckoutService;
use Plugin\s360_unzer_shop5\src\Utils\Compatibility;
use Plugin\s360_unzer_shop5\src\Utils\Config;
use Plugin\s360_unzer_shop5\src\Utils\JtlLoggerTrait;
use Plugin\s360_unzer_shop5\src\Utils\Logger;
use Plugin\s360_unzer_shop5\src\Utils\SessionHelper;
use Plugin\s360_unzer_shop5\src\Utils\TranslatorTrait;
use RuntimeException;
use stdClass;
use Throwable;
use UnzerSDK\Exceptions\UnzerApiException;
use UnzerSDK\Resources\PaymentTypes\BasePaymentType;
use UnzerSDK\Resources\TransactionTypes\AbstractTransactionType;

/**
 * Basic Heidepay Payment Method
 *
 * @package Plugin\s360_unzer_shop5\src\Payments
 */
abstract class HeidelpayPaymentMethod extends Method implements NotificationInterface, PaymentStatusInterface
{
    use JtlLoggerTrait;
    use TranslatorTrait;
    use HasState;
    use HasPayStatus;
    use PriceCurrencyConverter;

    // Order Attributes
    public const ATTR_IBAN = 'unzer_iban';
    public const ATTR_BIC = 'unzer_bic';
    public const ATTR_TRANSACTION_DESCRIPTOR = 'unzer_transaction_descriptor';
    public const ATTR_ACCOUNT_HOLDER = 'unzer_account_holder';
    public const ATTR_SHORT_ID = 'unzer_short_id';
    public const ATTR_PAYMENT_ID = 'unzer_payment_id';
    public const ATTR_PAYMENT_TYPE_ID = 'unzer_payment_type_id';
    public const ATTR_EXPRESS_CHECKOUT = 'unzer_express_checkout';

    public PluginInterface $plugin;
    protected SessionHelper $sessionHelper;
    protected HeidelpayApiAdapter $adapter;
    protected PaymentHandler $handler;
    protected ?PaymentMethod $method;

    /**
     * Express checkout method (googlepay|applepay|paypal) of the current payment process, determined before the
     * transaction is performed because failing transactions clear the express checkout session data.
     */
    protected ?string $expressMethod = null;
    public string $hash = '';

    /**
     * Perform the transaction on the payment type (i.e. authorize or charge).
     *
     * @param BasePaymentType $payment
     * @param Bestellung $order
     * @return AbstractTransactionType
     * @throws UnzerApiException A UnzerApiException is thrown if there is an error returned on API-request.
     * @throws RuntimeException      A RuntimeException is thrown when there is an error while using the SDK.
     */
    abstract protected function performTransaction(
        BasePaymentType $payment,
        Bestellung $order
    ): AbstractTransactionType;

    /**
     * Get order attributes for a specific order
     *
     * @param Bestellung $order
     * @param AbstractTransactionType $transaction
     * @return array
     */
    public function getOrderAttributes(Bestellung $order, AbstractTransactionType $transaction): array
    {
        return [];
    }

    /**
     * Get the express checkout method (googlepay|applepay|paypal) of the current payment process or null if it is
     * not an express checkout.
     */
    public function getExpressMethod(): ?string
    {
        return $this->expressMethod ?? ExpressCheckoutService::getActiveExpressMethod($this->sessionHelper, $this);
    }

    /**
     * List of allowed currencies (3-Letter ISO Codes)
     * An empty list means everything is allowed
     */
    public static function getAllowedCurrencies(): array
    {
        return [];
    }

    /**
     * List of allowed countries (Two-Letter ISO Codes)
     * An empty list means everything is allowed
     */
    public static function getAllowedCountries(): array
    {
        return [];
    }

    /**
     * Load dependencies
     *
     * @param integer $nAgainCheckout
     * @return self
     */
    public function init($nAgainCheckout = 0): self
    {
        parent::init($nAgainCheckout);

        // For some reason JTL does not always call the Plugin::boot() method before calling payment methods
        (new ServiceProvider(Shop::Container()))->register();

        try {
            $this->plugin = Shop::Container()->get(Config::PLUGIN_ID);
            $this->sessionHelper = Shop::Container()->get(SessionHelper::class);
            $this->handler = Shop::Container()->get(PaymentHandler::class);
            $this->adapter = Shop::Container()->get(HeidelpayApiAdapter::class);
            $this->handler->setPaymentMethod($this);
            $this->method = $this->plugin->getPaymentMethods()->getMethodByID($this->moduleID);
        } catch (\Exception $exc) {
            //! NOTE: JTL can also call this if the plugin is deactivated (so nothing else from the plugin is available)
            $this->state = self::STATE_INVALID;
            $logger = Shop::Container()->getLogService();
            $logger->log(\JTLLOG_LEVEL_ERROR, '[Unzer] ' . static::class . ': Could not init PaymentMethod (maybe the plugin is deactivated): ' . $exc->getMessage());
        }

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function initBackendNotification(): void
    {
        if (Shop::isFrontend() || $this->isValidIntern()) {
            return;
        }

        $message = $this->getStateMessage($this->getState());
        if (!empty($message)) {
            $payMethod = $this->plugin->getPaymentMethods()->getMethodByID($this->moduleID);

            if ($payMethod === null || $payMethod->getActive() === false || \in_array($payMethod->getClassName(), Bootstrap::getDeprecatedPaymentMethods())) {
                return;
            }

            if ($payMethod !== null) {
                $this->kZahlungsart = $payMethod->getMethodID();
            }

            $token = $this->sessionHelper->getFrontendSession()->get('jtl_token');
            $notification = new NotificationEntry(
                NotificationEntry::TYPE_WARNING,
                __('hpNotificationHeader'),
                \sprintf($message, __($this->caption)),
                'zahlungsarten.php?kZahlungsart=' . $this->kZahlungsart . '&token=' . $token
            );
            $notification->setPluginId((string) $this->plugin->getID());
            Notification::getInstance()->addNotify($notification);
        }
    }

    /**
     * Get the payment hashes of this payment method.
     *
     * - `cId`: Payment-ID, which is also in `tbestellid`
     * - `txn_id`: Payment ID of the payment service provider.
     *          If this exists, the payment has been processed by the provider.
     *
     * @param int $orderID
     * @return stdClass|null
     */
    protected function getPaymentHashes(int $orderID): ?stdClass
    {
        if ($orderID > 0) {
            $hashes = Shop::Container()->getDB()->executeQueryPrepared(
                'SELECT cId, txn_id
                    FROM tzahlungsid
                    WHERE kBestellung = :orderID',
                ['orderID' => $orderID],
                1
            );

            return $hashes === false ? null : $hashes;
        }

        return null;
    }

    /**
     * @inheritDoc
     */
    public function getNotificationURL($hash): string
    {
        $url = parent::getNotificationURL($hash);
        return $url . (strpos($url, '?') === false ? '?' : '&') . 'state=' . $this->getState();
    }

    /**
     * Get the right returl url depending the payment state (duringCheckout).
     *
     * @inheritDoc
     */
    public function getReturnURL($order): string
    {
        if ($order === null) {
            return Shop::getURL() . '/bestellvorgang.php';
        }

        // If the payment was not processed by the payment provider yet, we return the notify.php url
        $hashes = $this->getPaymentHashes((int) $order->kBestellung ?? -1);
        if (isset($hashes) && !empty($hashes->cId) && empty($hashes->txn_id)) {
            return Shop::getURL() . '/includes/modules/notify.php?ph=' . $hashes->cId;
        }

        // If we have preorder enabled and not visited notify.php yet (ie order is not finalized yet)
        if (empty($order->kBestellung) && $this->duringCheckout && $this->handler->isRedirectPayment($this)) {
            return $this->getNotificationURL($this->hash);
        }

        return parent::getReturnURL($order);
    }

    public function getMethod(): PaymentMethod
    {
        return $this->method;
    }

    /**
     * Checks if the additional template should be displayed (e.g. if user has not filled out the form yet).
     *
     * Return false, if the additional template should be displaed, otherwise return true.
     *
     * @param array $post
     * @return boolean
     */
    public function handleAdditional($post): bool
    {
        // Clear session if the user changed the currency otherwise we might use the wrong IDs for a new keypair
        if (Request::verifyGPDataString('curr')) {
            $this->sessionHelper->clearCheckoutSession();
            $this->sessionHelper->clear(SessionHelper::KEY_CUSTOMER_ID);
        }

        $this->handler->prepareView();
        $paymentData = $this->sessionHelper->getCheckoutSession();

        // Additional Step => Payment method exists and session contains customerId (at most)
        if (empty($paymentData['resourceId']) && $this instanceof HandleStepAdditionalInterface) {
            $this->debugLog('Handle Additional Payment Step', get_class($this));
            $this->handleStepAdditional(Shop::Smarty());
        }

        if (empty($paymentData['resourceId'])) {
            return false;
        }

        return parent::handleAdditional($post);
    }

    /**
     * Validate inputs of additional template.
     *
     * Return false if they are invalid
     * Return true if they are valid
     *
     * @SuppressWarnings(PHPMD.Superglobals)
     * @return bool
     */
    public function validateAdditional(): bool
    {
        $paymentData = $this->sessionHelper->getCheckoutSession();
        $postPaymentData = $_POST['paymentData'] ?? [];

        // Reset Payment Data if the customer wants to change his payment or shipping method
        if (Request::verifyGPCDataInt('editZahlungsart') > 0 || Request::verifyGPCDataInt('editVersandart') > 0) {
            $this->sessionHelper->clearCheckoutSession();
            return false;
        }

        // Save Customer ID if it exists
        if (isset($postPaymentData['customerId'])) {
            $this->sessionHelper->set(SessionHelper::KEY_CUSTOMER_ID, $postPaymentData['customerId']);
        }

        // Save Info that payment data should be saved
        if (!empty($postPaymentData['saveInfo'])) {
            $this->sessionHelper->set(SessionHelper::KEY_SAVE_INFO, json_decode($postPaymentData['saveInfo'], true));
        } elseif (isset($postPaymentData['resourceId'])) {
            // New payment data posted without the save flag (e.g. a stored type was selected)
            // -> do not save it again because of a stale flag from a previous attempt
            $this->sessionHelper->clear(SessionHelper::KEY_SAVE_INFO);
        }

        // Check Form Inputs
        if (isset($postPaymentData['resourceId'])) {
            // Abort if CSRF Token is invalid
            if (!Form::validateToken()) {
                $this->sessionHelper->redirectError(
                    $this->trans(Config::LANG_INVALID_TOKEN),
                    'invalidToken'
                );
                return false;
            }

            // Save Payment Data
            $this->sessionHelper->setCheckoutSession($postPaymentData['resourceId']);
            return true;
        }

        // Resource ID already exists
        if (!empty($paymentData['resourceId'])) {
            return parent::validateAdditional();
        }

        return false;
    }

    /**
     * @inheritDoc
     */
    public function isValidIntern($args = []): bool
    {
        if ($this->state == self::STATE_INVALID) {
            return false;
        }

        if ($this->duringCheckout) {
            $this->state = self::STATE_DURING_CHECKOUT;
        }

        return parent::isValidIntern($args);
    }

    /**
     * Checks if payment method is allowed for currency and country
     * @return bool
     */
    public function isSelectable(): bool
    {
        if (
            !empty(self::getAllowedCountries()) &&
            !in_array($this->sessionHelper->getFrontendSession()->getCustomer()->cLand, self::getAllowedCountries(), true)
        ) {
            return false;
        }

        if (
            !empty(self::getAllowedCurrencies()) &&
            !in_array($this->sessionHelper->getFrontendSession()->getCurrency()->getCode(), self::getAllowedCurrencies(), true)
        ) {
            return false;
        }

        return parent::isSelectable();
    }

    /**
     * If this methods returns true, then notify.php uses the URL from getReturnURL (@see self::getReturnUrl).
     *
     * Here, this is the case if we have a payment no matter the actual state of it.
     *
     * @inheritDoc
     */
    public function redirectOnPaymentSuccess(): bool
    {
        $this->debugLog('redirectOnPaymentSuccess payStatus: ' . $this->getPayStatus(), static::class);
        return true;
    }

    /**
     * If this methods returns true, then notify.php redirects the customer in case of a cancelation.
     *
     * @inheritDoc
     */
    public function redirectOnCancel(): bool
    {
        $this->debugLog('redirectOnCancel payStatus: ' . $this->getPayStatus(), static::class);
        return true;
    }

    /**
     * @inheritDoc
     */
    public function finalizeOrder(Bestellung $order, string $hash, array $args): bool
    {
        // Validate Payment Request (check: currency changed, order amount, cart checksum)
        if (isset($args['state']) && $args['state'] == self::STATE_DURING_CHECKOUT) {
            try {
                $this->adapter->getConnectionForOrder($order);
                $payment = $this->adapter->fetchPayment();
            } catch(Throwable $err) {
                // For some reason we could not fetch the payment -> abort
                Shop::Container()->getAlertService()->addError(
                    $this->plugin->getLocalization()->getTranslation(Config::LANG_CANCEL_BY_USER) ?? Config::LANG_CANCEL_BY_USER,
                    'transactionError',
                    ['saveInSession' => true]
                );

                $this->setPayStatus(self::PAYSTATUS_FAILED);
                $this->deletePaymentHash($hash);

                return false;
            }

            // Invalid Request (basket, currency mismatch)
            if (!$this->handler->validatePaymentRequest($payment)) {
                $this->setPayStatus(self::PAYSTATUS_FAILED);
                $this->deletePaymentHash($hash);
                return false;
            }

            // Payment is neither completed nor pending -> either an error occured or the user aborted the process
            // In either case, we do not finalize the order and let the user try again!
            if (!$payment->isCompleted() && !$payment->isPending()) {
                $this->setPayStatus(self::PAYSTATUS_FAILED);
                $this->deletePaymentHash($hash);

                $transaction = $this->adapter->getPaymentTransaction($payment);
                Shop::Container()->getAlertService()->addError(Text::convertUTF8($transaction->getMessage()->getCustomer()), 'transactionError', ['saveInSession' => true]);
                Logger::error($transaction->getMessage()->getMerchant());

                return false;
            }

            return true;
        }

        return parent::finalizeOrder($order, $hash, $args);
    }

    /**
     * Is called by notify.php when the customer is redirected back from the payment provider.
     *
     * If everything was succesful, notify.php will redirect to bestellabschluss.php with GET-Parameter "i"
     * or status.php, depending on the shop configuration.
     *
     * This leads to the correct handling of the order within the JTL bestellabschluss (i.e. no re-creating the order)
     *
     * NOTE: bestellabschluss.php will handle order uploads and cleanup of the JTL Session data,
     * but status.php will not, so must must clean the session data in case of success!
     *
     * @inheritDoc
     */
    public function handleNotification($order, $hash, $args): void
    {
        parent::handleNotification($order, $hash, $args);

        $paymentId = $this->sessionHelper->get(SessionHelper::KEY_PAYMENT_ID);
        $this->handler->finishPayment($hash);

        // Without a payment id (e.g. session lost on return from 3DS or notify.php called twice) we cannot fetch
        // the payment. finishPayment() already marked the payment as failed and removed the payment hash.
        if (empty($paymentId)) {
            $this->errorLog(
                'Aborting notification handling: no payment id found in session '
                . '(session lost or expired?). '
                . 'Payment hash: ' . $hash . ' | Order number: ' . ($order->cBestellNr ?? '-'),
                static::class
            );
            $this->sessionHelper->getAlertService()->addAlert(
                Alert::TYPE_ERROR,
                $this->trans(Config::LANG_PAYMENT_PROCESS_EXCEPTION),
                'missingPaymentId',
                ['saveInSession' => true]
            );

            return;
        }

        try {
            $this->adapter->getConnectionForOrder($order);
            $payment = $this->adapter->fetchPayment($paymentId);
            $transaction = $this->adapter->getPaymentTransaction($payment);

            // update cBestellNummer because we already have generated it but have no way of telling JTL to use
            // it in the notify.php so a new one gets generated resulting in mismatched order ids ...
            $orderNumber = $this->sessionHelper->get(SessionHelper::KEY_ORDER_ID);
            if (!empty($orderNumber) && $orderNumber != $order->cBestellNr) {
                $order->cBestellNr = $orderNumber;
                $order->updateInDB();
            }

            // Preorder = 1 => Order was not finalized before and therefore no order mapping was saved. Do this now!
            // Otherwise, we update the order mapping with possible new payment status (ie user aborted or payment failed already!)
            $this->handler->saveOrderMapping($transaction->getPayment(), $order);

            // The payment process has been successful (probably, as it can be pending).
            if ($payment->isCompleted() || $payment->isPending()) {
                $this->sessionHelper->clear(SessionHelper::KEY_CONFIRM_POST_ARRAY);

                // Abort Checkout if there is an error with the transaction
                if ($transaction->isError()) {
                    $this->deletePaymentHash($hash);
                    $this->handler->saveExpressCheckoutAttribute($order, $this->getExpressMethod());
                    ExpressCheckoutService::clearExpressSessionData($this->sessionHelper);

                    $this->sessionHelper->addErrorAlert(
                        'Aborting Checkout. Transaction was not successfull',
                        $this->trans(Config::LANG_PAYMENT_PROCESS_EXCEPTION),
                        'transactionAborted',
                        null,
                        static::class
                    );
                    return;
                }

                // Accept successful payment and clean up session
                $this->handler->acceptPayment($order, $hash, $transaction);
                $this->sessionHelper->clear();
                $this->sessionHelper->clear(SessionHelper::KEY_CUSTOMER_ID);
                $this->sessionHelper->getFrontendSession()->cleanUp();
                return;
            }

            // If the payment is neither successful nor pending, something went wrong.
            $this->sessionHelper->clear();
            $this->sessionHelper->clear(SessionHelper::KEY_CUSTOMER_ID);
            // $this->handler->revokePayment($order, $hash, $transaction);
            $this->sessionHelper->getFrontendSession()->cleanUp();

            $this->errorLog(Text::convertUTF8($transaction->getMessage()->getMerchant()), static::class);
            $this->sessionHelper->getAlertService()->addAlert(
                Alert::TYPE_ERROR,
                Text::convertUTF8($transaction->getMessage()->getCustomer()),
                'transactionError',
                ['saveInSession' => true]
            );
        } catch (UnzerApiException $exc) {
            $key = $this->adapter->getCurrentConnection()->getKey();
            $key = substr($key, 0, -16) . str_repeat('&bull;', 16);
            $merchant = $exc->getMerchantMessage() . ' | Id: ' . $exc->getErrorId() . ' | Code: ' . $exc->getCode() . ' | API Key: ' . $key;
            $this->errorLog($merchant, static::class);
            $this->sessionHelper->getAlertService()->addAlert(
                Alert::TYPE_ERROR,
                Text::convertUTF8($exc->getClientMessage()),
                'UnzerApiException',
                ['saveInSession' => true]
            );
        } catch (RuntimeException $exc) {
            $key = $this->adapter->getCurrentConnection()->getKey();
            $key = substr($key, 0, -16) . str_repeat('&bull;', 16);
            $merchant = 'An exception was thrown while using the Heidelpay SDK: ';
            $merchant .= Text::convertUTF8($exc->getMessage());
            $merchant .= "\n | API Key: " . $key;

            $this->errorLog($merchant, static::class);
            $this->sessionHelper->getAlertService()->addAlert(
                Alert::TYPE_ERROR,
                $this->trans(Config::LANG_PAYMENT_PROCESS_RUNTIME_EXCEPTION),
                'paymentRuntimeException',
                ['saveInSession' => true]
            );
        } catch (Throwable $exc) {
            $key = $this->adapter->getCurrentConnection()->getKey();
            $key = substr($key, 0, -16) . str_repeat('&bull;', 16);
            $merchant = 'An error occured in the payment process: ' . $exc->getMessage() . "\nAPI Key: " . $key;
            $merchant .= "\n" . $exc->getTraceAsString();

            $this->errorLog($merchant, static::class);
            $this->sessionHelper->getAlertService()->addAlert(
                Alert::TYPE_ERROR,
                $this->trans(Config::LANG_PAYMENT_PROCESS_EXCEPTION),
                'paymentRuntimeException',
                ['saveInSession' => true]
            );
        }
    }

    /**
     * @inheritDoc
     */
    public function preparePaymentProcess(Bestellung $order): void
    {
        $this->expressMethod = ExpressCheckoutService::getActiveExpressMethod($this->sessionHelper, $this);
        $this->adapter->getConnectionForOrder($order);
        $transaction = null;
        $redirectError = null;
        $hashes = $this->getPaymentHashes((int) $order->kBestellung ?? -1);

        // check if the payment type id was posted instead of being saved in the session
        if (Request::postVar('unzer-payment-type-id')) {
            $this->sessionHelper->setCheckoutSession(Request::postVar('unzer-payment-type-id'));
        }

        // We already processes this order, we just need to finish the payment process
        if (isset($hashes) && !empty($hashes->cId)) {
            $this->handler->finishPayment($hashes->cId);
            return;
        }

        // Preorder State (Preorder = 1), order not finalized
        if ($this->duringCheckout) {
            if (Compatibility::isShopAtLeast54()) {
                // for some reason JTL decided to remove the getOrderHandler() function...
                $order->cBestellNr = (new \JTL\Checkout\OrderHandler(
                        Shop::Container()->getDB(),
                        Frontend::getCustomer(),
                        Frontend::getCart()
                    ))->createOrderNo();
            } else if (Compatibility::isShopAtLeast52()) {
                $order->cBestellNr = getOrderHandler()->createOrderNo();
            } else {
                $order->cBestellNr = \baueBestellnummer();
            }

            $redirectError = PaymentHandler::REDIRECT_TO_PAYMENT_SELECTION_URL;
            $this->state = self::STATE_DURING_CHECKOUT;

            // Save the generated order id in the session so that we can use it later
            // instead of generating a new one due to redirects etc.
            $this->sessionHelper->set(SessionHelper::KEY_ORDER_ID, $order->cBestellNr);
        }

        try {
            $this->hash  = $this->generateHash($order);
            $paymentType = $this->adapter->fetchPaymentType();
            $transaction = $this->performTransaction($paymentType, $order);

            $this->handler->preparePayment($transaction, $order, $redirectError);
        } catch (UnzerApiException $exc) {
            $this->saveFailedTransaction($transaction, $order);
            $key = $this->adapter->getCurrentConnection()->getKey();
            $key = substr($key, 0, -16) . str_repeat('&bull;', 16);
            $merchant = $exc->getMerchantMessage() . ' | Id: ' . $exc->getErrorId() . ' | Code: ' . $exc->getCode() . ' | API-Key: ' . $key;

            $this->sessionHelper->addErrorAlert(
                Text::convertUTF8($merchant),
                Text::convertUTF8($exc->getClientMessage()),
                'UnzerApiException',
                $redirectError,
                static::class
            );
        } catch (RuntimeException $exc) {
            $this->saveFailedTransaction($transaction, $order);
            $key = $this->adapter->getCurrentConnection()->getKey();
            $key = substr($key, 0, -16) . str_repeat('&bull;', 16);
            $merchant = 'An exception was thrown while using the Heidelpay SDK: ';
            $merchant .= Text::convertUTF8($exc->getMessage());
            $merchant .= ' | API-Key: ' . $key;

            $this->sessionHelper->addErrorAlert(
                $merchant,
                $this->trans(Config::LANG_PAYMENT_PROCESS_RUNTIME_EXCEPTION),
                'paymentRuntimeException',
                $redirectError,
                static::class
            );
        } catch (Throwable $exc) {
            $this->saveFailedTransaction($transaction, $order);
            $key = $this->adapter->getCurrentConnection()->getKey();
            $key = substr($key, 0, -16) . str_repeat('&bull;', 16);
            $merchant = 'An error occured in the payment process: ' . $exc->getMessage() . ' | API-Key: ' . $key;

            $this->sessionHelper->addErrorAlert(
                $merchant,
                $this->trans(Config::LANG_PAYMENT_PROCESS_EXCEPTION),
                'paymentRuntimeException',
                $redirectError,
                static::class
            );
        }
    }

    /**
     *  If performing the transaction failed, save the order mapping because the order is still created!
     *
     * @param BasePaymentTyp|null $transaction
     * @param Bestellung $order
     * @return void
     */
    private function saveFailedTransaction($transaction, Bestellung $order): void
    {
        // Keep track of express checkout orders even if the payment failed (the order still exists if it was created before payment)
        $this->handler->saveExpressCheckoutAttribute($order, $this->getExpressMethod());

        // Express checkout data (payment type ids, paypal express payment) must not be reused after a failed payment
        ExpressCheckoutService::clearExpressSessionData($this->sessionHelper);

        if (is_null($transaction) && !empty($order->cBestellNr)) {
            try {
                $payment = $this->adapter->getConnectionForOrder($order)->fetchPaymentByOrderId($order->cBestellNr);
                $this->handler->saveOrderMapping($payment, $order);
            } catch (Throwable $err) {
                $key = $this->adapter->getCurrentConnection()->getKey();
                $key = substr($key, 0, -16) . str_repeat('&bull;', 16);
                $this->errorLog('An error occured in the payment process: ' . $err->getMessage() . "\nCurrent API Connection: " . $key, static::class);
            }

            $this->sessionHelper->clearCheckoutSession();
            $this->sessionHelper->clear(SessionHelper::KEY_CUSTOMER_ID);
            $this->sessionHelper->clear(SessionHelper::KEY_ORDER_ID);
        }
    }
}
