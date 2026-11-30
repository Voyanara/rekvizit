<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Banking\Application\Port;

use Voyanara\Rekvizit\Banking\Application\Exception\DirectoryUpdateFailed;
use Voyanara\Rekvizit\Banking\Domain\DirectorySnapshot;

/**
 * Turns the published directory file into domain objects.
 */
interface DirectoryParser
{
    /**
     * @throws DirectoryUpdateFailed when the content is not a valid full directory
     */
    public function parse(string $xml): DirectorySnapshot;
}
