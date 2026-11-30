<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Symfony\Constraint;

use Attribute;
use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint;

/**
 * Checks the account number and its control key against the BIK from another property of the same object:
 * #[BankAccount(bikProperty: 'bik')]. The property is read directly or through a getter (getBik()).
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final class BankAccount extends Constraint
{
    public const string INVALID_ERROR = 'c0d1e2f3-a4b5-4c6d-9e7f-8a9b0c1d2e09';

    protected const array ERROR_NAMES = [self::INVALID_ERROR => 'INVALID_ERROR'];

    public string $message = 'This value is not a valid account number for the given BIK.';

    /**
     * @param list<string>|null $groups
     */
    #[HasNamedArguments]
    public function __construct(
        public readonly string $bikProperty = 'bik',
        ?string $message = null,
        ?array $groups = null,
        mixed $payload = null,
    ) {
        parent::__construct(null, $groups, $payload);

        $this->message = $message ?? $this->message;
    }
}
