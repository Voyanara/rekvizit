<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Laravel\Rules;

use Override;
use Voyanara\Rekvizit\Requisites\Domain\Ogrnip as OgrnipValue;

final class Ogrnip extends RequisiteRule
{
    #[Override]
    protected function failure(string $value, string $attribute): ?string
    {
        return OgrnipValue::isValid($value) ? null : $this->formatMessage();
    }

    #[Override]
    protected function formatMessage(): string
    {
        return 'ogrnip';
    }
}
