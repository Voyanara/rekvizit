<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Console;

use InvalidArgumentException;
use Voyanara\Rekvizit\Banking\Application\Exception\BankDirectoryNotInstalled;
use Voyanara\Rekvizit\Banking\Application\Exception\DirectoryUpdateFailed;
use Voyanara\Rekvizit\Banking\Domain\Bank;
use Voyanara\Rekvizit\Banking\Domain\DirectoryMetadata;
use Voyanara\Rekvizit\Banking\Infrastructure\LocalFileDirectorySource;
use Voyanara\Rekvizit\Rekvizit;
use Voyanara\Rekvizit\SelfEmployed\Application\Exception\StatusCheckFailed;
use Voyanara\Rekvizit\SelfEmployed\Application\SelfEmployedChecker;

/**
 * vendor/bin/rekvizit: the BIC directory, bank search and the self-employed check without a framework.
 */
final readonly class Console
{
    private const int SUCCESS = 0;
    private const int FAILURE = 1;
    private const int INVALID = 2;
    /** The self-employed status is unknown: the service failed or the limit was hit. */
    private const int UNKNOWN = 3;

    private const array VALUE_OPTIONS = ['path', 'from', 'limit', 'date'];
    private const array FLAGS = ['force', 'all'];

    public function __construct(
        /** For tests; by default Rekvizit::selfEmployed() is used. */
        private ?SelfEmployedChecker $selfEmployed = null,
    ) {}

    /**
     * @param list<string> $argv
     * @param resource     $output
     */
    public function run(array $argv, $output): int
    {
        $command = $argv[1] ?? 'help';

        try {
            [$options, $words] = $this->parse(\array_slice($argv, 2));
        } catch (InvalidArgumentException $exception) {
            $this->write($output, $exception->getMessage() . ' Run "vendor/bin/rekvizit help".');

            return self::INVALID;
        }

        $path = $options['path'] ?? Rekvizit::defaultPath();

        return match ($command) {
            'update' => $this->update($path, $options['from'] ?? null, isset($options['force']), $output),
            'status' => $this->status($path, $output),
            'search' => $this->search($path, $words, $options, $output),
            'self-employed' => $this->selfEmployed($words[0] ?? null, $options['date'] ?? null, $output),
            'help', '--help', '-h' => $this->help($output),
            default => $this->unknown($command, $output),
        };
    }

    /**
     * @param resource $output
     */
    private function update(string $path, ?string $from, bool $force, $output): int
    {
        $this->write($output, $from === null
            ? 'Downloading the Bank of Russia BIC directory...'
            : \sprintf('Importing the directory from %s...', $from));

        try {
            $source = $from === null ? null : new LocalFileDirectorySource($from);
            $metadata = Rekvizit::updater($path, $source)->update(force: $force);
        } catch (DirectoryUpdateFailed $exception) {
            $this->write($output, 'Error: ' . $exception->getMessage());

            return self::FAILURE;
        }

        $this->write($output, \sprintf('Done: %s, saved to %s', $this->describe($metadata), $path));

        return self::SUCCESS;
    }

    /**
     * @param resource $output
     */
    private function status(string $path, $output): int
    {
        $metadata = Rekvizit::banks($path)->metadata();

        if (!$metadata instanceof DirectoryMetadata) {
            $this->write($output, \sprintf('The directory is not installed (%s). Run "vendor/bin/rekvizit update".', $path));

            return self::FAILURE;
        }

        $this->write($output, \sprintf(
            '%s, downloaded %s, stored in %s',
            $this->describe($metadata),
            $metadata->updatedAt->format('Y-m-d H:i'),
            $path,
        ));

        return self::SUCCESS;
    }

    /**
     * @param list<string>          $words
     * @param array<string, string> $options
     * @param resource              $output
     */
    private function search(string $path, array $words, array $options, $output): int
    {
        $limit = filter_var($options['limit'] ?? '20', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if ($words === [] || !\is_int($limit)) {
            $this->write($output, 'Usage: vendor/bin/rekvizit search <name> [--limit=20] [--all]');

            return self::INVALID;
        }

        try {
            $banks = Rekvizit::banks($path)->search(implode(' ', $words), $limit, isset($options['all']));
        } catch (InvalidArgumentException $exception) {
            $this->write($output, 'Error: ' . TerminalText::clean($exception->getMessage()));

            return self::INVALID;
        } catch (BankDirectoryNotInstalled $exception) {
            $this->write($output, $exception->getMessage());

            return self::FAILURE;
        }

        if ($banks === []) {
            $this->write($output, 'Nothing found.');

            return self::FAILURE;
        }

        foreach ($banks as $bank) {
            $this->write($output, $this->line($bank));
        }

        return self::SUCCESS;
    }

    /**
     * @param resource $output
     */
    private function selfEmployed(?string $inn, ?string $date, $output): int
    {
        if ($inn === null) {
            $this->write($output, 'Usage: vendor/bin/rekvizit self-employed <inn> [--date=YYYY-MM-DD]');

            return self::INVALID;
        }

        try {
            $status = ($this->selfEmployed ?? Rekvizit::selfEmployed())->check($inn, $date);
        } catch (InvalidArgumentException $exception) {
            $this->write($output, 'Error: ' . TerminalText::clean($exception->getMessage()));

            return self::INVALID;
        } catch (StatusCheckFailed $exception) {
            $this->write($output, 'Error: ' . TerminalText::clean($exception->getMessage()));

            return self::UNKNOWN;
        }

        $this->write($output, \sprintf(
            '%s %s self-employed on %s.',
            $status->inn->value,
            $status->isSelfEmployed ? 'is' : 'is not',
            $status->date->format('Y-m-d'),
        ));

        if ($status->message !== '') {
            $this->write($output, TerminalText::clean($status->message));
        }

        return $status->isSelfEmployed ? self::SUCCESS : self::FAILURE;
    }

    /**
     * One bank per line: BIK, name, correspondent account and settlement. Control characters from the
     * directory file are removed, so a damaged file cannot inject terminal escape sequences.
     */
    private function line(Bank $bank): string
    {
        $line = implode('  ', array_filter([
            $bank->bik->value,
            $bank->name,
            $bank->correspondentAccount()->number->value ?? null,
            $bank->address->settlement,
        ], static fn(?string $part): bool => $part !== null && $part !== ''));

        return TerminalText::clean($line);
    }

    /**
     * @param resource $output
     */
    private function help($output): int
    {
        $this->write($output, <<<'TEXT'
            Usage: vendor/bin/rekvizit <command> [options]

            Commands:
              update   Download the Bank of Russia BIC directory and replace the installed copy
              status   Show the date and size of the installed directory
              search   Find banks by name: search <name> [--limit=20] [--all]
              self-employed
                       Ask the FNS service whether a person is self-employed: self-employed <inn> [--date=YYYY-MM-DD]
                       (the service allows 2 requests a minute)

            Options:
              --path=<file>   Where the directory is stored (default: $REKVIZIT_DIRECTORY_PATH
                              or var/rekvizit/bik.json in the project root)
              --from=<file>   update: import a downloaded archive or XML file instead of downloading
              --force         update: install even if the directory is older or much smaller than the installed one
              --limit=<n>     search: how many banks to show (default: 20)
              --all           search: also show banks that cannot work (deleted, licence revoked)
              --date=<date>   self-employed: the day to check, YYYY-MM-DD (default: today in Moscow)

            Options take a value as --limit=5 or --limit 5.

            Exit codes:
              0  done; self-employed: the person is self-employed
              1  failed, nothing found; self-employed: the person is not self-employed
              2  invalid command, option or argument
              3  self-employed: the status is unknown (the service failed or the limit was hit)
            TEXT);

        return self::SUCCESS;
    }

    /**
     * @param resource $output
     */
    private function unknown(string $command, $output): int
    {
        $this->write($output, \sprintf('Unknown command "%s". Run "vendor/bin/rekvizit help".', $command));

        return self::INVALID;
    }

    private function describe(DirectoryMetadata $metadata): string
    {
        return \sprintf(
            'directory of %s, %d participants',
            $metadata->directoryDate->format('Y-m-d'),
            $metadata->bankCount,
        );
    }

    /**
     * Splits arguments into options ("--limit=5", "--limit 5", "--force") and words (the query, the INN).
     *
     * @param list<string> $arguments
     *
     * @return array{array<string, string>, list<string>}
     *
     * @throws InvalidArgumentException on an unknown option, a missing value or a value given to a flag
     */
    private function parse(array $arguments): array
    {
        $options = [];
        $words = [];

        for ($i = 0, $count = \count($arguments); $i < $count; $i++) {
            $argument = $arguments[$i];

            if (!str_starts_with($argument, '--')) {
                $words[] = $argument;

                continue;
            }

            $parts = explode('=', substr($argument, 2), 2);
            $name = $parts[0];
            $value = $parts[1] ?? null;

            if (\in_array($name, self::FLAGS, true)) {
                $options[$name] = $value === null ? '1' : throw new InvalidArgumentException(\sprintf('"--%s" takes no value.', $name));

                continue;
            }

            if (!\in_array($name, self::VALUE_OPTIONS, true)) {
                throw new InvalidArgumentException(\sprintf('Unknown option "--%s".', $name));
            }

            if ($value === null) {
                $next = $arguments[$i + 1] ?? null;
                $value = $next === null || str_starts_with($next, '--')
                    ? throw new InvalidArgumentException(\sprintf('"--%s" needs a value.', $name))
                    : $next;
                $i++;
            }

            $options[$name] = $value;
        }

        return [$options, $words];
    }

    /**
     * @param resource $output
     */
    private function write($output, string $line): void
    {
        fwrite($output, $line . PHP_EOL);
    }
}
