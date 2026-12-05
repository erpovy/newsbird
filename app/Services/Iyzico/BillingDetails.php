<?php

namespace App\Services\Iyzico;

/**
 * Buyer details iyzico requires to open a subscription. Passed through, never stored.
 */
final readonly class BillingDetails
{
    public function __construct(
        public string $name,
        public string $surname,
        public string $identityNumber,
        public string $email,
        public string $gsmNumber,
        public string $city,
        public string $address,
    ) {}

    /**
     * @param  array{name: string, surname: string, identity_number: string, email: string, gsm_number: string, city: string, address: string}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            name: $data['name'],
            surname: $data['surname'],
            identityNumber: $data['identity_number'],
            email: $data['email'],
            gsmNumber: $data['gsm_number'],
            city: $data['city'],
            address: $data['address'],
        );
    }
}
