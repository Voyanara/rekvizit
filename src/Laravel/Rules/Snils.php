<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Laravel\Rules;

use Override;
use Voyanara\Rekvizit\Requisites\Domain\Snils as SnilsValue;

final class Snils extends RequisiteRule
{
    #[Override]
    protected function failure(string $value, string $attribute): ?string
    {
        return SnilsValue::isValid($value) ? null : $this->formatMessage();
    }

    #[Override]
    protected function formatMessage(): string
    {
        return 'snils';
    }
}
