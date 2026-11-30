<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Symfony\Constraint;

use Attribute;
use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Exception\ConstraintDefinitionException;

/**
 * #[Inn], #[Inn(kind: Inn::LEGAL_ENTITY)] or #[Inn(kind: Inn::INDIVIDUAL)].
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final class Inn extends Constraint
{
    public const string INVALID_ERROR = '7b0e1e4c-8d4a-4f3b-9a51-3d6c2b1e9f01';

    public const string LEGAL_ENTITY = 'legal';
    public const string INDIVIDUAL = 'individual';

    protected const array ERROR_NAMES = [self::INVALID_ERROR => 'INVALID_ERROR'];

    public string $message;

    /**
     * @param self::LEGAL_ENTITY|self::INDIVIDUAL|null $kind
     * @param list<string>|null                        $groups
     */
    #[HasNamedArguments]
    public function __construct(
        public readonly ?string $kind = null,
        ?string $message = null,
        ?array $groups = null,
        mixed $payload = null,
    ) {
        if (!\in_array($kind, [null, self::LEGAL_ENTITY, self::INDIVIDUAL], true)) {
            throw new ConstraintDefinitionException(\sprintf('Unknown INN kind "%s".', $kind));
        }

        parent::__construct(null, $groups, $payload);

        $this->message = $message ?? match ($kind) {
            self::LEGAL_ENTITY => 'This value is not a valid INN of an organisation.',
            self::INDIVIDUAL => 'This value is not a valid INN of an individual.',
            default => 'This value is not a valid INN.',
        };
    }
}
