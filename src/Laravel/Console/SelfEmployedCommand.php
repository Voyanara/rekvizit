<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Laravel\Console;

use Illuminate\Console\Command;
use InvalidArgumentException;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Voyanara\Rekvizit\Console\TerminalText;
use Voyanara\Rekvizit\SelfEmployed\Application\Exception\StatusCheckFailed;
use Voyanara\Rekvizit\SelfEmployed\Application\SelfEmployedChecker;

/**
 * Exit codes: 0 self-employed, 1 not self-employed, 2 invalid arguments, 3 the status is unknown
 * (the service failed or the limit was hit).
 */
final class SelfEmployedCommand extends Command
{
    private const int UNKNOWN = 3;

    /** @var string */
    protected $signature = 'rekvizit:self-employed
        {inn : INN of the person, 12 digits}
        {--date= : The day to check, YYYY-MM-DD (default: today in Moscow)}';

    /** @var string */
    protected $description = 'Check with the FNS service whether a person is self-employed (НПД)';

    public function handle(SelfEmployedChecker $checker): int
    {
        $inn = $this->argument('inn');
        $date = $this->option('date');

        try {
            $status = $checker->check(\is_string($inn) ? $inn : '', \is_string($date) ? $date : null);
        } catch (InvalidArgumentException $exception) {
            $this->components->error($this->safe($exception->getMessage()));

            return self::INVALID;
        } catch (StatusCheckFailed $exception) {
            $this->components->error($this->safe($exception->getMessage()));

            return self::UNKNOWN;
        }

        $verdict = \sprintf(
            '%s %s self-employed on %s.',
            $status->inn->value,
            $status->isSelfEmployed ? 'is' : 'is not',
            $status->date->format('Y-m-d'),
        );

        $status->isSelfEmployed ? $this->components->info($verdict) : $this->components->warn($verdict);

        if ($status->message !== '') {
            $this->line($this->safe($status->message));
        }

        return $status->isSelfEmployed ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Text of the service: no control characters, and "<tag>" is printed as is, not as console markup.
     */
    private function safe(string $text): string
    {
        return OutputFormatter::escape(TerminalText::clean($text));
    }
}
