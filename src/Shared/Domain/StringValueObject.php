<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Shared\Domain;

/**
 * Shared behaviour of requisite value objects: safe creation, validation shortcut, comparison and string cast.
 *
 * The using class must declare `public string $value` and a static `fromString(string): static`
 * that throws {@see InvalidRequisite}.
 *
 * @internal
 */
trait StringValueObject
{
    /**
     * Same as fromString(), but returns null instead of throwing.
     */
    public static function tryFrom(string $value): ?static
    {
        try {
            return static::fromString($value);
        } catch (InvalidRequisite) {
            return null;
        }
    }

    public static function isValid(string $value): bool
    {
        return static::tryFrom($value) instanceof static;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
