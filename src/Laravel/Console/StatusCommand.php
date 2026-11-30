<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Laravel\Console;

use Illuminate\Console\Command;
use Voyanara\Rekvizit\Banking\Application\BankDirectory;
use Voyanara\Rekvizit\Banking\Domain\DirectoryMetadata;

final class StatusCommand extends Command
{
    /** @var string */
    protected $signature = 'rekvizit:status';

    /** @var string */
    protected $description = 'Show the date and size of the installed Bank of Russia BIC directory';

    public function handle(BankDirectory $directory): int
    {
        $metadata = $directory->metadata();

        if (!$metadata instanceof DirectoryMetadata) {
            $this->components->warn('The BIC directory is not installed. Run "php artisan rekvizit:update".');

            return self::FAILURE;
        }

        $this->components->twoColumnDetail('Directory date', $metadata->directoryDate->format('Y-m-d'));
        $this->components->twoColumnDetail('Participants', \sprintf('%d participants', $metadata->bankCount));
        $this->components->twoColumnDetail('Downloaded', $metadata->updatedAt->format('Y-m-d H:i'));

        if ($directory->isStale()) {
            $this->components->warn('The directory is older than a week. Is the scheduler running?');
        }

        return self::SUCCESS;
    }
}
