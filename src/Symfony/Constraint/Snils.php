<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Symfony\Constraint;

use Attribute;
use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final class Snils extends Constraint
{
    public const string INVALID_ERROR = '5c6d7e8f-9a0b-4c1d-8e2f-3a4b5c6d7e05';

    protected const array ERROR_NAMES = [self::INVALID_ERROR => 'INVALID_ERROR'];

    public string $message = 'This value is not a valid SNILS.';

    /**
     * @param list<string>|null $groups
     */
    #[HasNamedArguments]
    public function __construct(?string $message = null, ?array $groups = null, mixed $payload = null)
    {
        parent::__construct(null, $groups, $payload);

        $this->message = $message ?? $this->message;
    }
}
