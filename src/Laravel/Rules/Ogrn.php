<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Laravel\Rules;

use Override;
use Voyanara\Rekvizit\Requisites\Domain\Ogrn as OgrnValue;

final class Ogrn extends RequisiteRule
{
    #[Override]
    protected function failure(string $value, string $attribute): ?string
    {
        return OgrnValue::isValid($value) ? null : $this->formatMessage();
    }

    #[Override]
    protected function formatMessage(): string
    {
        return 'ogrn';
    }
}
