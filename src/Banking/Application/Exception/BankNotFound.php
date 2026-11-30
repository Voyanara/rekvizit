<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Banking\Application\Exception;

use RuntimeException;

final class BankNotFound extends RuntimeException
{
    public static function forBik(string $bik): self
    {
        return new self(\sprintf('BIK "%s" is not in the Bank of Russia directory.', $bik));
    }
}
