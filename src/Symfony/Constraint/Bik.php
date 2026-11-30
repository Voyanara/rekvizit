<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Symfony\Constraint;

use Attribute;
use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Exception\ConstraintDefinitionException;

/**
 * #[Bik] checks the format; #[Bik(check: Bik::EXISTS)] also looks the BIK up in the downloaded directory;
 * #[Bik(check: Bik::ACTIVE)] also requires an operating bank.
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final class Bik extends Constraint
{
    public const string INVALID_ERROR = '1d2e3f4a-5b6c-4d7e-8f9a-0b1c2d3e4f06';
    public const string NOT_FOUND_ERROR = '6a7b8c9d-0e1f-4a2b-9c3d-4e5f6a7b8c07';
    public const string INACTIVE_ERROR = 'b8c9d0e1-f2a3-4b4c-8d5e-6f7a8b9c0d08';

    public const string EXISTS = 'exists';
    public const string ACTIVE = 'active';

    protected const array ERROR_NAMES = [
        self::INVALID_ERROR => 'INVALID_ERROR',
        self::NOT_FOUND_ERROR => 'NOT_FOUND_ERROR',
        self::INACTIVE_ERROR => 'INACTIVE_ERROR',
    ];

    public string $message = 'This value is not a valid BIK.';
    public string $notFoundMessage = 'This BIK is not in the Bank of Russia directory.';
    public string $inactiveMessage = 'This BIK does not belong to an operating bank.';

    /**
     * @param self::EXISTS|self::ACTIVE|null $check
     * @param list<string>|null              $groups
     */
    #[HasNamedArguments]
    public function __construct(
        public readonly ?string $check = null,
        ?string $message = null,
        ?string $notFoundMessage = null,
        ?string $inactiveMessage = null,
        ?array $groups = null,
        mixed $payload = null,
    ) {
        if (!\in_array($check, [null, self::EXISTS, self::ACTIVE], true)) {
            throw new ConstraintDefinitionException(\sprintf('Unknown BIK check "%s".', $check));
        }

        parent::__construct(null, $groups, $payload);

        $this->message = $message ?? $this->message;
        $this->notFoundMessage = $notFoundMessage ?? $this->notFoundMessage;
        $this->inactiveMessage = $inactiveMessage ?? $this->inactiveMessage;
    }
}
