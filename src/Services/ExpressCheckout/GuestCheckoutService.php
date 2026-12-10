<?php

declare(strict_types=1);

namespace Plugin\s360_unzer_shop5\src\Services\ExpressCheckout;

use JTL\CheckBox;
use JTL\Customer\Customer;
use JTL\Helpers\Form;
use JTL\Helpers\Tax;
use JTL\Helpers\Text;
use JTL\Language\LanguageHelper;
use JTL\Session\Frontend;
use JTL\Shop;
use Plugin\s360_unzer_shop5\src\Data\ExpressCustomer;
use Plugin\s360_unzer_shop5\src\Exceptions\ExpressCheckoutError;
use Plugin\s360_unzer_shop5\src\Utils\Compatibility;
use function array_key_exists;

final class GuestCheckoutService
{
    /**
     * @throws ExpressCheckoutError
     */
    public function createGuestAccount(ExpressCustomer $expressCustomer): void
    {
        require_once PFAD_ROOT . PFAD_INCLUDES . 'bestellvorgang_inc.php';

        $customerGroupId = Frontend::getCustomerGroup()->getID();
        [$data, $customer] = $this->validateCustomer($expressCustomer);

        // customer data is valid, we can login the guest account
        $customer->kKundengruppe = $customerGroupId;
        $oCheckBox = new CheckBox();
        $cart = Frontend::getCart();
        $cart->loescheSpezialPos(C_WARENKORBPOS_TYP_VERSANDPOS)->loescheSpezialPos(C_WARENKORBPOS_TYP_ZAHLUNGSART);

        if(Compatibility::isShopAtLeast52()) {
            $customerAttributes = (new \JTL\Customer\Registration\Form())->getCustomerAttributes($data);
        } else {
            /** @noinspection PhpUndefinedFunctionInspection */
            $customerAttributes = getKundenattribute($data);
        }

        // execute checkbox functionality and log checkbox info
        $oCheckBox->triggerSpecialFunction(CHECKBOX_ORT_REGISTRIERUNG, $customerGroupId, true, $data, ['oKunde' => $customer]);
        $oCheckBox->checkLogging(CHECKBOX_ORT_REGISTRIERUNG, $customerGroupId, $data, true);

        $customer->kKundengruppe = $customerGroupId; // overwrite customer group id in case it was changed
        $customer->kSprache = Shop::getLanguage();
        $customer->cAbgeholt = 'N';
        $customer->cSperre = 'N';
        $customer->cAktiv = 'Y'; // may be overridden for full customers
        $customer->angezeigtesLand = LanguageHelper::getCountryCodeByCountryName($customer->cLand);
        $customer->nRegistriert = 0;

        // guest login, the customer is not created in the database, additional data is only set on completion of the order
        $_SESSION['Kunde'] = $customer;

        // Save customer attributes for later - this will be read by bestellungInDB for guest orders
        Frontend::set('customerAttributes', $customerAttributes);

        // Refresh tax rates and the basket.
        if (isset($cart->kWarenkorb) && $cart->gibAnzahlArtikelExt([C_WARENKORBPOS_TYP_ARTIKEL]) > 0) {
            Tax::setTaxRates();
            $cart->gibGesamtsummeWarenLocalized();
        }
    }

    /**
     * @throws ExpressCheckoutError if we cannot create a guest account
     * @return array{0: array, 1: Customer}
     */
    private function validateCustomer(ExpressCustomer $expressCustomer): array
    {
        // We may need a fix here - JTL does not recognize missing MANDATORY data if it is absent from the request completely, so we have to set those values empty
        $data = Text::filterXSS($this->addMissingRequiredFields($expressCustomer->toRegisterArray()));
        $customerGroupId = Frontend::getCustomerGroup()->getID();

        if (Compatibility::isShopAtLeast52()) {
            $registration = new \JTL\Customer\Registration\Form();
            $customer = $registration->getCustomerData($data, false, false); // get a customer object from the data array, without pass, not as htmlentities
            $missingOrInvalidInputs = $registration->checkKundenFormularArray($data, false, false);
        } else {
            /** @noinspection PhpUndefinedFunctionInspection */
            $customer = getKundendaten($data, 0, 0); // get a customer object from the data array, without pass, not as htmlentities

            /** @noinspection PhpUndefinedFunctionInspection */
            $missingOrInvalidInputs = checkKundenFormularArray($data, 0, 0);
        }

        $oCheckBox = new CheckBox();
        $missingOrInvalidInputs = array_merge($missingOrInvalidInputs, $oCheckBox->validateCheckBox(
            CHECKBOX_ORT_REGISTRIERUNG,
            $customerGroupId,
            $data,
            true
        ));

        // override captcha stuff - we don't need this here
        if (isset($missingOrInvalidInputs['captcha'])) {
            unset($missingOrInvalidInputs['captcha']);
        }

        if (Compatibility::isShopAtLeast52()) {
            $checkResult = Form::hasNoMissingData($missingOrInvalidInputs);
        } else {
            /** @noinspection PhpUndefinedFunctionInspection */
            $checkResult = angabenKorrekt($missingOrInvalidInputs);
        }

        executeHook(HOOK_BESTELLVORGANG_INC_UNREGISTRIERTBESTELLEN_PLAUSI, [
            'nReturnValue' => &$checkResult,
            'fehlendeAngaben' => &$missingOrInvalidInputs,
            'Kunde' => &$customer,
            'cPost_arr' => &$data
        ]);

        if ($expressCustomer->hasDifferentShippingAddress()) {
            Frontend::setDeliveryAddress($expressCustomer->shippingAddress);

            if (!isset($_SESSION['Bestellung'])) {
                $_SESSION['Bestellung'] = new \stdClass();
            }

            $_SESSION['Bestellung']->kLieferadresse = -1;
        }

        // Guest Account could not be created -> redirect them to the checkout account creation step with the missing data
        if ($checkResult === 0) {
            $_SESSION['checkout.register']        = 1;
            $_SESSION['checkout.fehlendeAngaben'] = $missingOrInvalidInputs;
            $_SESSION['checkout.cPost_arr']       = $data;

            throw ExpressCheckoutError::withRedirect(
                'Could not create guest account',
                Shop::Container()->getLinkService()->getStaticRoute('bestellvorgang.php') . '?reg=1'
            );
        }

        return [$data, $customer];
    }

    private function addMissingRequiredFields(array $data): array
    {
        $requiredFieldsToAdd  = ['nachname', 'strasse', 'hausnummer', 'plz', 'ort', 'land', 'email']; // these are always required
        $conf = Shop::getSettings([CONF_KUNDEN, CONF_KUNDENFELD, CONF_GLOBAL]);
        foreach ([
                     'kundenregistrierung_abfragen_anrede' => 'anrede',
                     'kundenregistrierung_pflicht_vorname' => 'vorname',
                     'kundenregistrierung_abfragen_firma' => 'firma',
                     'kundenregistrierung_abfragen_firmazusatz' => 'firmazusatz',
                     'kundenregistrierung_abfragen_titel' => 'titel',
                     'kundenregistrierung_abfragen_adresszusatz' => 'adresszusatz',
                     'kundenregistrierung_abfragen_www' => 'www',
                     'kundenregistrierung_abfragen_bundesland' => 'bundesland',
                     'kundenregistrierung_abfragen_tel' => 'tel',
                     'kundenregistrierung_abfragen_mobil' => 'mobil',
                     'kundenregistrierung_abfragen_fax' => 'fax',
                     'kundenregistrierung_abfragen_ustid' => 'ustid',
                     'kundenregistrierung_abfragen_geburtstag' => 'geburtstag'
                 ] as $confKey => $dataKey) {
            if ($conf['kunden'][$confKey] === 'Y') {
                $requiredFieldsToAdd[] = $dataKey;
            }
        }

        // Add all required but not yet existing request fields as empty string.
        foreach($requiredFieldsToAdd as $req) {
            if(!array_key_exists($req, $data)) {
                $data[$req] = '';
            }
        }

        // Remove placeholders to avoid validation issues
        foreach ($data as $key => $value) {
            if ($value === AddressService::ADDRESS_PART_PLACEHOLDER) {
                $data[$key] = '';
            }
        }

        return $data;
    }
}
