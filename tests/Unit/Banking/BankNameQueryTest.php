<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Unit\Banking;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Voyanara\Rekvizit\Banking\Domain\BankNameQuery;

final class BankNameQueryTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function names(): iterable
    {
        yield 'cyrillic upper case' => ['ПАО СБЕРБАНК', 'пао сбербанк'];
        yield 'yo is e' => ['Ёлки-Палки Банк', 'елки палки банк'];
        yield 'quotes and dashes' => ['ГК "АСВ" - КУ «АНКОР БАНК» (АО)', 'гк асв ку анкор банк ао'];
        yield 'latin' => ['SBERBANK of Russia', 'sberbank of russia'];
        yield 'digits and number sign' => ['ОКЦ № 1 ГУ Банка России', 'окц 1 гу банка россии'];
        yield 'extra spaces' => ["  Альфа\t\nБанк  ", 'альфа банк'];
        yield 'invalid utf-8' => ["\xFF\xFE", ''];
        yield 'decomposed short i and yo, as copied from a PDF' => ["Раи\u{0306}ффаи\u{0306}зенбанк Е\u{0308}", 'райффайзенбанк е'];
        yield 'other Cyrillic capitals' => ['ҚАЗАҚСТАН ЄВРО ІНВЕСТ ҐРУНТ ЎЗБЕК', 'қазақстан євро інвест ґрунт ўзбек'];
        yield 'combining marks stay inside the word' => ["cafe\u{0301} bank", "cafe\u{0301} bank"];
    }

    #[DataProvider('names')]
    public function test_normalizes_names(string $name, string $expected): void
    {
        self::assertSame($expected, BankNameQuery::normalize($name));
    }

    public function test_every_word_of_the_query_must_be_in_the_name(): void
    {
        $query = BankNameQuery::fromString('Сбер  москов');

        self::assertSame(['сбер', 'москов'], $query->words);
        self::assertTrue($query->matches(BankNameQuery::normalize('Московский банк ПАО Сбербанк')));
        self::assertFalse($query->matches(BankNameQuery::normalize('ПАО Сбербанк')));
    }

    public function test_matching_ignores_case_quotes_and_yo(): void
    {
        $query = BankNameQuery::fromString('«ТБАНК»');

        self::assertTrue($query->matches(BankNameQuery::normalize('АО "ТБанк"')));
        self::assertTrue(BankNameQuery::fromString('елка')->matches(BankNameQuery::normalize('Банк Ёлка')));
    }

    public function test_repeated_words_are_counted_once(): void
    {
        self::assertSame(['банк'], BankNameQuery::fromString('банк Банк БАНК')->words);
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function relevance(): iterable
    {
        yield 'the name starts with the query' => ['ПАО Сбербанк', 0];
        yield 'a word of the name starts with the query' => ['Московский банк ПАО Сбербанк', 1];
        yield 'the query is inside a word' => ['Банк Мойпао', 2];
    }

    #[DataProvider('relevance')]
    public function test_ranks_names(string $name, int $expected): void
    {
        self::assertSame($expected, BankNameQuery::fromString('пао')->relevance(BankNameQuery::normalize($name)));
    }

    public function test_every_word_counts_for_relevance(): void
    {
        $query = BankNameQuery::fromString('сбер москов');

        self::assertSame(1, $query->relevance(BankNameQuery::normalize('Московский банк ПАО Сбербанк')));
        self::assertSame(2, $query->relevance(BankNameQuery::normalize('Подмосковный банк ПАО Сбербанк')));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function emptyQueries(): iterable
    {
        yield 'empty' => [''];
        yield 'spaces' => ['   '];
        yield 'punctuation' => ['«» - ()'];
    }

    #[DataProvider('emptyQueries')]
    public function test_an_empty_query_is_rejected(string $query): void
    {
        $this->expectException(InvalidArgumentException::class);

        BankNameQuery::fromString($query);
    }

    public function test_a_very_long_query_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('longer than');

        BankNameQuery::fromString(str_repeat('банк ', 50));
    }

    public function test_a_huge_input_is_rejected_before_it_is_normalized(): void
    {
        $huge = str_repeat('Банк «Ё» ', 1_000_000);
        $started = hrtime(true);

        try {
            BankNameQuery::fromString($huge);
            self::fail('A huge query must be rejected.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('longer than', $exception->getMessage());
        }

        // Normalizing 14 MB takes about 90 ms; checking the length first takes microseconds.
        self::assertLessThan(30_000_000, hrtime(true) - $started);
    }

    public function test_invalid_utf8_is_reported_as_such(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('UTF-8');

        BankNameQuery::fromString("\xFF\xFE");
    }

    public function test_ranks_by_relevance_then_head_office_then_name_then_bik(): void
    {
        $query = BankNameQuery::fromString('сбербанк');

        self::assertSame([1, 0, 'пао сбербанк', '044525225'], $query->rank('пао сбербанк', 'sberbank', true, '044525225'));
        self::assertSame([1, 1, 'байкальский банк пао сбербанк', '042520607'], $query->rank('байкальский банк пао сбербанк', '', false, '042520607'));
        self::assertSame(0, BankNameQuery::fromString('sber')->rank('пао сбербанк', 'sberbank', true, '1')[0], 'the better of the name and the English name');
    }
}
