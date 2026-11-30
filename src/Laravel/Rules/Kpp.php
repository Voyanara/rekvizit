<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Laravel\Rules;

use Override;
use Voyanara\Rekvizit\Requisites\Domain\Kpp as KppValue;

final class Kpp extends RequisiteRule
{
    #[Override]
    protected function failure(string $value, string $attribute): ?string
    {
        return KppValue::isValid($value) ? null : $this->formatMessage();
    }

    #[Override]
    protected function formatMessage(): string
    {
        return 'kpp';
    }
}
