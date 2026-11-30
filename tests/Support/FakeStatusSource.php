<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Support;

use DateTimeImmutable;
use Override;
use RuntimeException;
use Throwable;
use Voyanara\Rekvizit\Requisites\Domain\Inn;
use Voyanara\Rekvizit\SelfEmployed\Application\Port\StatusSource;
use Voyanara\Rekvizit\SelfEmployed\Domain\TaxpayerStatus;

/**
 * Answers "self-employed" or "not self-employed" (or throws) in the given order and remembers the questions.
 */
final class FakeStatusSource implements StatusSource
{
    /** @var list<array{string, string}> INN and date of every call */
    public array $calls = [];

    /** @var list<bool|Throwable> */
    private array $answers;

    public function __construct(bool|Throwable ...$answers)
    {
        $this->answers = array_values($answers);
    }

    #[Override]
    public function fetch(Inn $inn, DateTimeImmutable $date): TaxpayerStatus
    {
        $this->calls[] = [$inn->value, $date->format('Y-m-d')];
        $answer = array_shift($this->answers) ?? throw new RuntimeException('No more prepared answers.');

        if ($answer instanceof Throwable) {
            throw $answer;
        }

        return new TaxpayerStatus($inn, $date, $answer, $answer ? 'является плательщиком' : 'не является плательщиком');
    }
}
