<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Banking\Application\Port;

use Voyanara\Rekvizit\Banking\Application\Exception\DirectoryUpdateFailed;

/**
 * Where the published directory comes from: the Bank of Russia website, a local file, a mirror.
 */
interface DirectorySource
{
    /**
     * Returns the ED807 XML document.
     *
     * @throws DirectoryUpdateFailed
     */
    public function fetch(): string;
}
