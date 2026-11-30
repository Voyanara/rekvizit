<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Symfony\Constraint;

use Attribute;
use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final class Ogrnip extends Constraint
{
    public const string INVALID_ERROR = '9a1b2c3d-4e5f-4a6b-8c7d-0e1f2a3b4c04';

    protected const array ERROR_NAMES = [self::INVALID_ERROR => 'INVALID_ERROR'];

    public string $message = 'This value is not a valid OGRNIP.';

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
