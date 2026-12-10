<?php

declare(strict_types=1);

namespace Plugin\s360_unzer_shop5\src\Services\ExpressCheckout;

use JTL\Checkout\Adresse;
use JTL\Checkout\Lieferadresse;
use JTL\Checkout\Rechnungsadresse;
use JTL\DB\DbInterface;
use JTL\Session\Frontend;
use Plugin\s360_unzer_shop5\src\Data\ExpressCustomer;
use Plugin\s360_unzer_shop5\src\Exceptions\ExpressCheckoutError;
use UnzerSDK\Resources\Customer;
use UnzerSDK\Resources\Payment;

final class AddressService
{
    public const ADDRESS_PART_PLACEHOLDER = '-----';
    public const ADDRESS_TYPE_BILLING = 'billing';
    public const ADDRESS_TYPE_SHIPPING = 'shipping';

    /** Countries where the house number is written before the street name (e.g. "1600 Amphitheatre Pkwy") */
    private const NUMBER_FIRST_COUNTRIES = [
        'US', 'CA', 'GB', 'IE', 'AU', 'NZ', 'FR', 'BE', 'LU', 'MC', 'IL', 'TH', 'PH', 'SG', 'MY', 'ZA',
    ];
    private const PATTERN_NUMBER_LAST = '/^(?<street>.+?)[\s,]+(?<number>\d+\s?[a-z]?(?:\s?[-\/]\s?\d+\s?[a-z]?)*)$/iu';
    private const PATTERN_NUMBER_FIRST = '/^(?<number>\d+[a-z]?(?:[-\/]\d+[a-z]?)?)[\s,]+(?<street>.+)$/iu';

    public function __construct(public readonly DbInterface $database)
    {
    }


    public function getCustomerFromProvider(Payment $payment): ExpressCustomer
    {
        $customer = $payment->getCustomer();

        if ($customer === null) {
            throw new ExpressCheckoutError('Could not get customer from gateway');
        }

        $shippingAddress = $this->getAddressFromUnzer($customer, self::ADDRESS_TYPE_SHIPPING);
        $billingAddress = $this->getAddressFromUnzer($customer);

        // PayPal only provides name and country for the billing address -> use the shipping address instead
        if (!$this->isAddressComplete($billingAddress)) {
            $billingAddress = (new Rechnungsadresse())->fromObject($shippingAddress);
        }

        return ExpressCustomer::from([
            'firstName' => $customer->getFirstname() ?? '',
            'lastName' => $customer->getLastname() ?? '',
            'email' => $customer->getEmail(),
            'billingAddress' => $billingAddress,
            'shippingAddress' => $shippingAddress,
        ]);
    }

    /**
     * @return array{firstName: string, lastName: string}
     */
    public function splitName(string $fullName): array
    {
        $parts = mb_split('\s+', $fullName, 2);
        if (empty($parts) || \count($parts) === 1) {
            return ['firstName' => '', 'lastName' => $fullName];
        }
        return ['firstName' => $parts[0], 'lastName' => $parts[1]];
    }

    /**
     * Split an address line into street and house number.
     *
     * Supports both "Street Number" (e.g. DE: "Hauptstr. 12a") and "Number Street" (e.g. US: "1600 Amphitheatre Pkwy")
     * layouts. The country is used as a hint which layout to try first.
     *
     * @return array{street: string, houseNumber: string}
     */
    public function splitStreetName(?string $addressLine, ?string $countryIso = null): array
    {
        $line = trim((string) preg_replace('/\s+/u', ' ', $addressLine ?? ''));
        if ($line === '' || $line === self::ADDRESS_PART_PLACEHOLDER) {
            return ['street' => self::ADDRESS_PART_PLACEHOLDER, 'houseNumber' => self::ADDRESS_PART_PLACEHOLDER];
        }

        $patterns = [self::PATTERN_NUMBER_LAST, self::PATTERN_NUMBER_FIRST];
        if (in_array(mb_strtoupper((string) $countryIso), self::NUMBER_FIRST_COUNTRIES, true)) {
            $patterns = array_reverse($patterns);
        }

        foreach ($patterns as $pattern) {
            $parts = $this->matchStreetPattern($line, $pattern);
            if ($parts !== null) {
                return $parts;
            }
        }

        return ['street' => $line, 'houseNumber' => self::ADDRESS_PART_PLACEHOLDER];
    }

    /**
     * @return array{street: string, houseNumber: string}|null
     */
    private function matchStreetPattern(string $line, string $pattern): ?array
    {
        if (!preg_match($pattern, $line, $matches)) {
            return null;
        }

        $street = trim($matches['street'], " \t,");
        $houseNumber = trim($matches['number']);
        if ($street === '' || $houseNumber === '') {
            return null;
        }

        return ['street' => $street, 'houseNumber' => $houseNumber];
    }

    public function isAddressComplete(Adresse $address): bool
    {
        return !in_array(self::ADDRESS_PART_PLACEHOLDER, $address->toArray(), true);
    }

    private function getAddressFromUnzer(Customer $customer, string $type = self::ADDRESS_TYPE_BILLING): Adresse
    {
        $address = ($type === self::ADDRESS_TYPE_BILLING) ? $customer->getBillingAddress() : $customer->getShippingAddress();

        if (empty($address->getZip())) {
            $address->setZip(self::ADDRESS_PART_PLACEHOLDER);
        }
        if (empty($address->getCity())) {
            $address->setCity(self::ADDRESS_PART_PLACEHOLDER);
        }
        if (empty($address->getName())) {
            $address->setName(self::ADDRESS_PART_PLACEHOLDER . ' ' . self::ADDRESS_PART_PLACEHOLDER);
        }

        $nameParts = $this->splitName($address->getName());
        $streetParts = $this->splitStreetName($address->getStreet(), $address->getCountry());

        $shopAddress = Lieferadresse::createFromPost([
            'vorname' => $nameParts['firstName'],
            'nachname' => $nameParts['lastName'],
            'ort' => $address->getCity(),
            'land' => $address->getCountry(),
            'strasse' => $streetParts['street'],
            'hausnummer' => $streetParts['houseNumber'],
            'plz' => $address->getZip(),
            'tel' => null,
            'firma' => $address->getCompany(),
        ]);

        $shopAddress->kKunde = Frontend::getCustomer()->getID();

        if ($type === self::ADDRESS_TYPE_BILLING) {
            return (new Rechnungsadresse())->fromObject($shopAddress);
        }

        return $shopAddress;
    }
}
