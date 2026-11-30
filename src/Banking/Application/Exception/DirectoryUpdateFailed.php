<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Banking\Application\Exception;

use RuntimeException;
use Throwable;

/**
 * The directory could not be downloaded, read or saved. The installed copy, if any, is left untouched.
 */
final class DirectoryUpdateFailed extends RuntimeException
{
    public static function download(string $reason, ?Throwable $previous = null): self
    {
        return new self('Could not download the Bank of Russia BIC directory: ' . $reason, 0, $previous);
    }

    public static function invalidFile(string $reason): self
    {
        return new self('The Bank of Russia BIC directory file is invalid: ' . $reason);
    }

    public static function rejected(string $reason): self
    {
        return new self(\sprintf(
            'The downloaded Bank of Russia BIC directory was not installed: %s. '
            . 'If this is intended, run the update with --force (DirectoryUpdater::update(force: true)).',
            $reason,
        ));
    }

    public static function storage(string $reason): self
    {
        return new self('Could not save the Bank of Russia BIC directory: ' . $reason);
    }
}
