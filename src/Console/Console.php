<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Console;

use Voyanara\Rekvizit\Banking\Application\Exception\DirectoryUpdateFailed;
use Voyanara\Rekvizit\Banking\Domain\DirectoryMetadata;
use Voyanara\Rekvizit\Banking\Infrastructure\LocalFileDirectorySource;
use Voyanara\Rekvizit\Rekvizit;

/**
 * vendor/bin/rekvizit: manage the Bank of Russia BIC directory without a framework.
 */
final class Console
{
    private const int SUCCESS = 0;
    private const int FAILURE = 1;
    private const int INVALID = 2;

    /**
     * @param list<string> $argv
     * @param resource     $output
     */
    public function run(array $argv, $output): int
    {
        $command = $argv[1] ?? 'help';
        $options = $this->options(\array_slice($argv, 2));
        $path = $options['path'] ?? Rekvizit::defaultPath();

        return match ($command) {
            'update' => $this->update($path, $options['from'] ?? null, isset($options['force']), $output),
            'status' => $this->status($path, $output),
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
     * @param resource $output
     */
    private function help($output): int
    {
        $this->write($output, <<<'TEXT'
            Usage: vendor/bin/rekvizit <command> [options]

            Commands:
              update   Download the Bank of Russia BIC directory and replace the installed copy
              status   Show the date and size of the installed directory

            Options:
              --path=<file>   Where the directory is stored (default: $REKVIZIT_DIRECTORY_PATH
                              or var/rekvizit/bik.json in the project root)
              --from=<file>   update: import a downloaded archive or XML file instead of downloading
              --force         update: install even if the directory is older or much smaller than the installed one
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
     * @param list<string> $arguments
     *
     * @return array<string, string>
     */
    private function options(array $arguments): array
    {
        $options = [];

        foreach ($arguments as $argument) {
            if (preg_match('/^--([a-z]+)=(.*)$/', $argument, $match) === 1) {
                $options[$match[1]] = $match[2];

                continue;
            }

            if (preg_match('/^--([a-z]+)$/', $argument, $match) === 1) {
                $options[$match[1]] = '1';
            }
        }

        return $options;
    }

    /**
     * @param resource $output
     */
    private function write($output, string $line): void
    {
        fwrite($output, $line . PHP_EOL);
    }
}
