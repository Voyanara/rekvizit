<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Laravel\Console;

use Illuminate\Console\Command;
use Voyanara\Rekvizit\Banking\Application\DirectoryUpdater;
use Voyanara\Rekvizit\Banking\Application\Exception\DirectoryUpdateFailed;
use Voyanara\Rekvizit\Banking\Domain\BankRepository;
use Voyanara\Rekvizit\Banking\Infrastructure\Ed807Parser;
use Voyanara\Rekvizit\Banking\Infrastructure\LocalFileDirectorySource;

final class UpdateCommand extends Command
{
    /** @var string */
    protected $signature = 'rekvizit:update
        {--from= : Import a downloaded archive or XML file instead of downloading from cbr.ru}
        {--force : Install the directory even if it is older or much smaller than the installed one}';

    /** @var string */
    protected $description = 'Download the Bank of Russia BIC directory and replace the installed copy';

    public function handle(DirectoryUpdater $updater, BankRepository $repository): int
    {
        $from = $this->option('from');

        if (\is_string($from) && $from !== '') {
            $updater = new DirectoryUpdater(new LocalFileDirectorySource($from), new Ed807Parser(), $repository);
        }

        try {
            $metadata = $updater->update(force: (bool) $this->option('force'));
        } catch (DirectoryUpdateFailed $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info(\sprintf(
            'BIC directory of %s installed: %d participants.',
            $metadata->directoryDate->format('Y-m-d'),
            $metadata->bankCount,
        ));

        return self::SUCCESS;
    }
}
