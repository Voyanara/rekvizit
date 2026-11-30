<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Unit\PaymentQr;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Voyanara\Rekvizit\PaymentQr\Domain\Amount;
use Voyanara\Rekvizit\PaymentQr\Domain\InvalidPaymentDetails;

/**
 * ГОСТ Р 56042-2014, приложение В: Sum — сумма платежа в копейках, не более 18 знаков.
 */
final class AmountTest extends TestCase
{
    public function test_keeps_kopecks(): void
    {
        self::assertSame(150_000, Amount::kopecks(150_000)->kopecks);
    }

    /**
     * @return iterable<string, array{int|string, int}>
     */
    public static function rubles(): iterable
    {
        yield 'whole roubles as a string' => ['1500', 150_000];
        yield 'whole roubles as an integer' => [1500, 150_000];
        yield 'one decimal place' => ['1500.5', 150_050];
        yield 'two decimal places' => ['1500.05', 150_005];
        yield 'decimal comma and spaces' => [' 1 500,50 ', 150_050];
        yield 'non-breaking spaces between thousands' => ["1\u{00A0}500.50", 150_050];
        yield 'kopecks only' => ['0.01', 1];
    }

    #[DataProvider('rubles')]
    public function test_converts_roubles_to_kopecks_without_floats(int|string $rubles, int $kopecks): void
    {
        self::assertSame($kopecks, Amount::rubles($rubles)->kopecks);
    }

    /**
     * @return iterable<string, array{int|string}>
     */
    public static function invalidRubles(): iterable
    {
        yield 'empty' => [''];
        yield 'zero' => ['0.00'];
        yield 'negative' => ['-10'];
        yield 'three decimal places' => ['10.005'];
        yield 'letters' => ['10 руб.'];
        yield 'two separators' => ['1.000.50'];
        yield 'exponent' => ['1e3'];
        yield 'zero integer' => [0];
        yield 'negative integer' => [-5];
        yield 'more than 18 digits in kopecks' => ['10000000000000000'];
    }

    #[DataProvider('invalidRubles')]
    public function test_rejects_amounts_that_are_not_positive_roubles(int|string $rubles): void
    {
        $this->expectException(InvalidPaymentDetails::class);

        Amount::rubles($rubles);
    }

    public function test_the_message_does_not_repeat_the_input(): void
    {
        // The input may come from a form; terminal escape sequences must not reach logs or consoles.
        try {
            Amount::rubles("\e[31m10");
            self::fail('The amount was accepted.');
        } catch (InvalidPaymentDetails $error) {
            self::assertStringNotContainsString("\e", $error->getMessage());
        }
    }

    public function test_rejects_zero_and_negative_kopecks(): void
    {
        $this->expectException(InvalidPaymentDetails::class);
        $this->expectExceptionMessage('Sum');

        Amount::kopecks(0);
    }

    public function test_the_largest_amount_has_18_digits(): void
    {
        self::assertSame(999_999_999_999_999_999, Amount::kopecks(999_999_999_999_999_999)->kopecks);

        $this->expectException(InvalidPaymentDetails::class);

        Amount::kopecks(1_000_000_000_000_000_000);
    }

    public function test_formats_roubles_for_people(): void
    {
        self::assertSame('1500.05', Amount::kopecks(150_005)->format());
        self::assertSame('0.01', Amount::kopecks(1)->format());
    }
}
