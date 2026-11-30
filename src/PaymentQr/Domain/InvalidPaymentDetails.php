<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\PaymentQr\Domain;

use InvalidArgumentException;

/**
 * Thrown when payment details cannot be put into a payment QR code by ГОСТ Р 56042-2014.
 * The field is the alias of the standard ("Name", "PersonalAcc", "Sum", ...), null when the problem is not
 * about one field.
 */
final class InvalidPaymentDetails extends InvalidArgumentException
{
    public function __construct(
        public readonly ?string $field,
        string $detail,
    ) {
        parent::__construct($field === null
            ? \sprintf('Invalid payment details: %s.', $detail)
            : \sprintf('Invalid payment field "%s": %s.', $field, $detail));
    }

    public static function field(string $field, string $detail): self
    {
        return new self($field, $detail);
    }
}
