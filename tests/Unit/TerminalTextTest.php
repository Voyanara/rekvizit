<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Voyanara\Rekvizit\Console\TerminalText;

/**
 * Text from the directory file or from the FNS service is printed to a terminal: it must not carry
 * escape sequences or characters that reorder the line.
 */
final class TerminalTextTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function texts(): iterable
    {
        yield 'plain Cyrillic' => ['ПАО Сбербанк, Москва', 'ПАО Сбербанк, Москва'];
        yield 'escape sequence' => ["ПАО \e[31mСбербанк\e[0m", 'ПАО [31mСбербанк [0m'];
        yield 'new lines and tabs' => ["a\nb\tc\r", 'a b c'];
        yield 'delete' => ["a\x7Fb", 'a b'];
        yield 'C1 control sequence introducer' => ["a\u{009B}31mb", 'a 31mb'];
        yield 'next line' => ["a\u{0085}b", 'a b'];
        yield 'right-to-left override' => ["a\u{202E}cba", 'a cba'];
        yield 'isolates' => ["a\u{2066}b\u{2069}", 'a b'];
        yield 'invalid UTF-8 keeps the readable part' => ["Банк\xFF\e[2J", "Банк\u{FFFD} [2J"];
    }

    #[DataProvider('texts')]
    public function test_removes_control_characters(string $text, string $expected): void
    {
        self::assertSame($expected, TerminalText::clean($text));
    }
}
