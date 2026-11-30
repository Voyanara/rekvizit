<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Banking\Application\Exception;

use RuntimeException;

/**
 * The directory has not been downloaded yet. The message tells how to download it.
 */
final class BankDirectoryNotInstalled extends RuntimeException
{
    public static function withHint(string $updateCommand): self
    {
        return new self(\sprintf(
            'The Bank of Russia BIC directory is not installed yet. Download it with "%s".',
            $updateCommand,
        ));
    }
}
