<?php

declare(strict_types=1);

namespace Plugin\s360_unzer_shop5\src\Services\ExpressCheckout;

use JTL\Checkout\Adresse;
use JTL\Checkout\Lieferadresse;
use JTL\Checkout\Rechnungsadresse;
use JTL\Session\Frontend;
use Plugin\s360_unzer_shop5\src\Data\ExpressCustomer;

final class ApplePayAddressService
{
    public function __construct(public readonly AddressService $addressService)
    {
    }

    public function getCustomerFromProvider(?array $shippingContact, ?array $billingContact): ExpressCustomer
    {
        $firstName = empty($shippingContact['givenName']) ? AddressService::ADDRESS_PART_PLACEHOLDER : $shippingContact['givenName'];
        $lastName = empty($shippingContact['familyName']) ? AddressService::ADDRESS_PART_PLACEHOLDER : $shippingContact['familyName'];

        $shippingAddress = $this->getAddressFromProvider($shippingContact ?? [], AddressService::ADDRESS_TYPE_SHIPPING);
        $billingAddress = $this->getAddressFromProvider($billingContact ?? []);

        if (!$this->addressService->isAddressComplete($billingAddress)) {
            $billingAddress = (new Rechnungsadresse())->fromObject($shippingAddress);
        }

        return ExpressCustomer::from( [
            'firstName' => $firstName,
            'lastName' => $lastName,
            'email' => $shippingContact['emailAddress'] ?? '',
            'billingAddress' => $billingAddress,
            'shippingAddress' => $shippingAddress,
        ]);
    }

    private function getAddressFromProvider(array $addressData, string $type = AddressService::ADDRESS_TYPE_BILLING): Adresse
    {
        $streetParts = $this->addressService->splitStreetName(
            $addressData['addressLines'][0] ?? null,
            $addressData['countryCode'] ?? null
        );

        $address = Lieferadresse::createFromPost([
            'email' => $addressData['emailAddress'] ?? null,
            'vorname' => empty($addressData['givenName']) ? AddressService::ADDRESS_PART_PLACEHOLDER : $addressData['givenName'],
            'nachname' => empty($addressData['familyName']) ? AddressService::ADDRESS_PART_PLACEHOLDER : $addressData['familyName'],
            'ort' => $addressData['locality'] ?? AddressService::ADDRESS_PART_PLACEHOLDER,
            'land' => $addressData['countryCode'] ?? AddressService::ADDRESS_PART_PLACEHOLDER,
            'strasse' => $streetParts['street'],
            'hausnummer' => $streetParts['houseNumber'],
            'adresszusatz' => $addressData['addressLines'][1] ?? null,
            'plz' => $addressData['postalCode'] ?? AddressService::ADDRESS_PART_PLACEHOLDER,
            'tel' => $addressData['phoneNumber'] ?? '',
            'firma' => $addressData['addressLines'][2] ?? null,
        ]);

        $address->kKunde = Frontend::getCustomer()->getID();

        if ($type === AddressService::ADDRESS_TYPE_BILLING) {
            return (new Rechnungsadresse())->fromObject($address);
        }

        return $address;
    }
}
