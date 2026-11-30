<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Symfony\Constraint;

use Attribute;
use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final class Kpp extends Constraint
{
    public const string INVALID_ERROR = 'e2d5a3c1-5b7f-4c6e-8a2d-1f9b3c7e4a02';

    protected const array ERROR_NAMES = [self::INVALID_ERROR => 'INVALID_ERROR'];

    public string $message = 'This value is not a valid KPP.';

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
