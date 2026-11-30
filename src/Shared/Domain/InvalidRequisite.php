<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Shared\Domain;

use InvalidArgumentException;

/**
 * Thrown when a string is not a valid requisite. Carries the type, the original value and the reason,
 * so that applications and framework bridges can show their own messages.
 */
final class InvalidRequisite extends InvalidArgumentException
{
    public function __construct(
        public readonly RequisiteType $type,
        public readonly string $value,
        public readonly InvalidReason $reason,
        string $detail,
    ) {
        parent::__construct(\sprintf('Invalid %s "%s": %s.', $type->label(), $value, $detail));
    }

    public static function empty(RequisiteType $type, string $value): self
    {
        return new self($type, $value, InvalidReason::Empty, 'the value is empty');
    }

    public static function characters(RequisiteType $type, string $value, string $allowed): self
    {
        return new self($type, $value, InvalidReason::Characters, 'only ' . $allowed . ' are allowed');
    }

    /**
     * @param non-empty-list<int> $expected
     */
    public static function length(
        RequisiteType $type,
        string $value,
        array $expected,
        int $actual,
        string $unit = 'digits',
    ): self {
        $detail = \sprintf('expected %s %s, got %d', implode(' or ', $expected), $unit, $actual);

        return new self($type, $value, InvalidReason::Length, $detail);
    }

    public static function format(RequisiteType $type, string $value, string $detail): self
    {
        return new self($type, $value, InvalidReason::Format, $detail);
    }

    public static function checksum(RequisiteType $type, string $value): self
    {
        return new self($type, $value, InvalidReason::Checksum, 'the control digits do not match');
    }
}
