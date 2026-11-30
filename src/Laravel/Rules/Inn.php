<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Laravel\Rules;

use InvalidArgumentException;
use Override;
use Voyanara\Rekvizit\Requisites\Domain\Inn as InnValue;

/**
 * 'inn' => ['required', new Inn()], Inn::legalEntity(), Inn::individual() or the string rule "inn", "inn:legal", "inn:individual".
 */
final class Inn extends RequisiteRule
{
    public const string LEGAL_ENTITY = 'legal';
    public const string INDIVIDUAL = 'individual';

    /**
     * @throws InvalidArgumentException for a kind other than "legal" or "individual"
     */
    public function __construct(
        private readonly ?string $kind = null,
    ) {
        if (!\in_array($kind, [null, self::LEGAL_ENTITY, self::INDIVIDUAL], true)) {
            throw new InvalidArgumentException(\sprintf(
                'Unknown INN kind "%s": use "%s" or "%s".',
                $kind,
                self::LEGAL_ENTITY,
                self::INDIVIDUAL,
            ));
        }
    }

    public static function legalEntity(): self
    {
        return new self(self::LEGAL_ENTITY);
    }

    public static function individual(): self
    {
        return new self(self::INDIVIDUAL);
    }

    #[Override]
    protected function failure(string $value, string $attribute): ?string
    {
        $inn = InnValue::tryFrom($value);

        return match (true) {
            !$inn instanceof InnValue => $this->formatMessage(),
            $this->kind === self::LEGAL_ENTITY && !$inn->isLegalEntity() => $this->formatMessage(),
            $this->kind === self::INDIVIDUAL && !$inn->isIndividual() => $this->formatMessage(),
            default => null,
        };
    }

    #[Override]
    protected function formatMessage(): string
    {
        return match ($this->kind) {
            self::LEGAL_ENTITY => 'inn_legal_entity',
            self::INDIVIDUAL => 'inn_individual',
            default => 'inn',
        };
    }
}
