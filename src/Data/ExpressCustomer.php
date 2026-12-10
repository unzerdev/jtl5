<?php

declare(strict_types=1);

namespace Plugin\s360_unzer_shop5\src\Data;

use JTL\Checkout\Lieferadresse;
use JTL\Checkout\Rechnungsadresse;

final class ExpressCustomer
{
    public function __construct(
        public readonly string $email,
        public readonly string $firstName,
        public readonly string $lastName,
        public readonly ?string $company,
        public readonly ?Lieferadresse $shippingAddress,
        public readonly ?Rechnungsadresse $billingAddress,
        public readonly bool $guest = true,
    ) {
    }

    public static function from(array $data): self
    {
        return new self(
            email: $data['email'] ?? '',
            firstName: $data['firstName'],
            lastName: $data['lastName'],
            company: $data['company'] ?? null,
            shippingAddress: $data['shippingAddress'] ?? null,
            billingAddress: $data['billingAddress'] ?? null,
            guest: $data['guest'] ?? false,
        );
    }

    public function hasDifferentShippingAddress(): bool
    {
        // no shipping address -> use billing as shipping
        if (empty($this->shippingAddress)) {
            return false;
        }

        $properties = ['cAnrede', 'cVorname', 'cNachname', 'cTitel', 'cFirma', 'cStrasse', 'cAdressZusatz', 'cPLZ', 'cOrt', 'cBundesland', 'cLand', 'cTel', 'cMobil', 'cFax', 'cMail', 'cHausnummer', 'cZusatz'];
        foreach ($properties as $property) {
            if ($this->shippingAddress?->{$property} !== $this->billingAddress?->{$property}) {
                return true;
            }
        }

        return false;
    }

    public function toRegisterArray(): array
    {
        $address = [
            'email' => $this->email,
            'vorname' => $this->billingAddress->cVorname,
            'nachname' => $this->billingAddress->cNachname,
            'firma' => $this->billingAddress->cFirma,
            'strasse' => $this->billingAddress->cStrasse,
            'hausnummer' => $this->billingAddress->cHausnummer,
            'plz' => $this->billingAddress->cPLZ,
            'ort' => $this->billingAddress->cOrt,
            'land' => $this->billingAddress->cLand,
            'firmazusatz' => $this->billingAddress->cZusatz,
            'tel' => $this->billingAddress->cTel,
            'mobil' => $this->billingAddress->cMobil,
            'fax' => $this->billingAddress->cFax,
            'ustid' => $this->billingAddress->cUSTID,
            'titel' => $this->billingAddress->cTitel,
            'adresszusatz' => $this->billingAddress->cAdressZusatz
        ];

        if ($this->hasDifferentShippingAddress()) {
            $address['shipping_address'] = [
                'vorname' => $this->shippingAddress->cVorname,
                'nachname' => $this->shippingAddress->cNachname,
                'firma' => $this->shippingAddress->cFirma,
                'strasse' => $this->shippingAddress->cStrasse,
                'hausnummer' => $this->shippingAddress->cHausnummer,
                'plz' => $this->shippingAddress->cPLZ,
                'ort' => $this->shippingAddress->cOrt,
                'land' => $this->shippingAddress->cLand,
                'firmazusatz' => $this->shippingAddress->cZusatz,
                'tel' => $this->shippingAddress->cTel,
                'mobil' => $this->shippingAddress->cMobil,
                'fax' => $this->shippingAddress->cFax,
                'ustid' => $this->shippingAddress->cUSTID,
                'titel' => $this->shippingAddress->cTitel,
                'adresszusatz' => $this->shippingAddress->cAdressZusatz,
            ];
        }

        return $address;
    }

}
