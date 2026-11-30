<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Laravel\Console;

use Illuminate\Console\Command;
use InvalidArgumentException;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Voyanara\Rekvizit\Banking\Application\BankDirectory;
use Voyanara\Rekvizit\Banking\Application\Exception\BankDirectoryNotInstalled;
use Voyanara\Rekvizit\Banking\Domain\Bank;
use Voyanara\Rekvizit\Console\TerminalText;

final class SearchCommand extends Command
{
    /** @var string */
    protected $signature = 'rekvizit:search
        {query : Bank name or a part of it, for example "сбер" or "альфа екатеринбург"}
        {--limit=20 : How many banks to show}
        {--all : Also show banks that cannot work (deleted, licence revoked)}';

    /** @var string */
    protected $description = 'Find banks by name in the installed Bank of Russia BIC directory';

    public function handle(BankDirectory $directory): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if (!\is_int($limit)) {
            $this->components->error('The limit must be a positive integer.');

            return self::INVALID;
        }

        $query = $this->argument('query');

        try {
            $banks = $directory->search(\is_string($query) ? $query : '', $limit, (bool) $this->option('all'));
        } catch (InvalidArgumentException $exception) {
            $this->components->error(OutputFormatter::escape($exception->getMessage()));

            return self::INVALID;
        } catch (BankDirectoryNotInstalled $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        if ($banks === []) {
            $this->components->warn('Nothing found.');

            return self::FAILURE;
        }

        $this->table(
            ['BIK', 'Name', 'Correspondent account', 'Settlement'],
            // Names come from a file: no control characters, and "<tag>" is not console markup.
            array_map(static fn(Bank $bank): array => array_map(
                static fn(string $cell): string => OutputFormatter::escape(TerminalText::clean($cell)),
                [
                    $bank->bik->value,
                    $bank->name,
                    $bank->correspondentAccount()->number->value ?? '',
                    $bank->address->settlement ?? '',
                ],
            ), $banks),
        );

        return self::SUCCESS;
    }
}
