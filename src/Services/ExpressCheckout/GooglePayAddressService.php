<?php

declare(strict_types=1);

namespace Plugin\s360_unzer_shop5\src\Services\ExpressCheckout;

use JTL\Checkout\Adresse;
use JTL\Checkout\Lieferadresse;
use JTL\Checkout\Rechnungsadresse;
use JTL\Session\Frontend;
use Plugin\s360_unzer_shop5\src\Data\ExpressCustomer;

final class GooglePayAddressService
{
    public function __construct(public readonly AddressService $addressService)
    {
    }

    private function getAddressFromProvider(string $email, array $addressData, string $type = AddressService::ADDRESS_TYPE_BILLING): Adresse
    {
        $nameParts = $this->addressService->splitName($addressData['name'] ?? AddressService::ADDRESS_PART_PLACEHOLDER . ' ' . AddressService::ADDRESS_PART_PLACEHOLDER);
        $streetParts = $this->addressService->splitStreetName(
            $addressData['address1'] ?? null,
            $addressData['countryCode'] ?? null
        );

        $address = Lieferadresse::createFromPost([
            'email' => $email,
            'vorname' => $nameParts['firstName'],
            'nachname' => $nameParts['lastName'],
            'ort' => $addressData['locality'] ?? AddressService::ADDRESS_PART_PLACEHOLDER,
            'land' => $addressData['countryCode'] ?? AddressService::ADDRESS_PART_PLACEHOLDER,
            'strasse' => $streetParts['street'],
            'hausnummer' => $streetParts['houseNumber'],
            'adresszusatz' => $addressData['address2'] ?? null,
            'bundesland' => $addressData['administrativeArea'] ?? null,
            'plz' => $addressData['postalCode'] ?? AddressService::ADDRESS_PART_PLACEHOLDER,
            'tel' => null,
            'firma' =>  $addressData['address3'] ?? null,
        ]);

        $address->kKunde = Frontend::getCustomer()->getID();

        if ($type === AddressService::ADDRESS_TYPE_BILLING) {
            return (new Rechnungsadresse())->fromObject($address);
        }

        return $address;
    }

    public function getCustomerFromProvider(array $paymentData): ExpressCustomer
    {
        $name = $paymentData['paymentMethodData']['info']['billingAddress']['name'] ?? AddressService::ADDRESS_PART_PLACEHOLDER . ' ' . AddressService::ADDRESS_PART_PLACEHOLDER;
        $names = $this->addressService->splitName($name);
        $shippingAddress = $this->getAddressFromProvider($paymentData['email'] ?? '', $paymentData['shippingAddress'] ?? [], AddressService::ADDRESS_TYPE_SHIPPING);
        $billingAddress = $this->getAddressFromProvider($paymentData['email'] ?? '', $paymentData['paymentMethodData']['info']['billingAddress'] ?? []);

        if (!$this->addressService->isAddressComplete($billingAddress)) {
            $billingAddress = (new Rechnungsadresse())->fromObject($shippingAddress);
        }

        return ExpressCustomer::from([
            'firstName' => $names['firstName'],
            'lastName' => $names['lastName'],
            'email' => $paymentData['email'] ?? '',
            'billingAddress' => $billingAddress,
            'shippingAddress' => $shippingAddress,
        ]);
    }
}
