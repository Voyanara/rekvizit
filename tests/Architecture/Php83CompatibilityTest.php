<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * The package supports PHP 8.3, but the tests also run with symfony/polyfill-php84 (through Laravel and Symfony),
 * and PHPStan sees the polyfill too. So neither notices array_find() in src/, which fails for users on PHP 8.3
 * without the polyfill. This test reads the code instead.
 */
final class Php83CompatibilityTest extends TestCase
{
    /** Functions added in PHP 8.4. */
    private const array PHP84_FUNCTIONS = [
        'array_find', 'array_find_key', 'array_any', 'array_all', 'mb_trim', 'mb_ltrim', 'mb_rtrim', 'mb_ucfirst',
        'mb_lcfirst', 'bcround', 'bcfloor', 'bcceil', 'bcdivmod', 'grapheme_str_split', 'fpow', 'request_parse_body',
        'http_get_last_response_headers', 'http_clear_last_response_headers',
    ];

    /** Classes and static methods added in PHP 8.4. */
    private const array PHP84_NAMES = ['RoundingMode', 'Dom\\', 'BcMath\\', 'XMLReader::fromString', 'XMLReader::fromUri', 'XMLReader::fromStream', 'XMLWriter::toMemory', 'XMLWriter::toUri', 'XMLWriter::toStream'];

    public function test_the_code_uses_nothing_from_php_8_4(): void
    {
        $found = [];

        foreach ($this->phpFiles(__DIR__ . '/../../src') as $file) {
            foreach ($this->php84Names((string) file_get_contents($file)) as $name) {
                $found[] = $file . ': ' . $name;
            }
        }

        self::assertSame([], $found);
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function snippets(): iterable
    {
        yield 'function call' => ['<?php $a = array_find($b, $c);', ['array_find']];
        yield 'fully qualified call' => ['<?php $a = \array_any($b, $c);', ['array_any']];
        yield 'static constructor' => ['<?php $r = XMLReader::fromString($x);', ['XMLReader::fromString']];
        yield 'enum' => ['<?php round(1.5, 0, RoundingMode::HalfUp);', ['RoundingMode']];
        yield 'method with the same name' => ['<?php $a->array_find(); A::array_all(); function array_any() {}', []];
        yield 'PHP 8.3 code' => ['<?php $a = array_filter($b); $r = new XMLReader(); $r->XML($x);', []];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('snippets')]
    public function test_finds_php_8_4_names(string $code, array $expected): void
    {
        self::assertSame($expected, $this->php84Names($code));
    }

    /**
     * @return list<string>
     */
    private function php84Names(string $code): array
    {
        $tokens = array_values(array_filter(
            token_get_all($code),
            static fn(array|string $token): bool => !\is_array($token) || !\in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true),
        ));
        $found = [];

        foreach ($tokens as $index => $token) {
            $found[] = $this->php84Name($tokens, $index);
        }

        return array_values(array_filter($found, static fn(?string $name): bool => $name !== null));
    }

    /**
     * @param list<array{int, string, int}|string> $tokens
     */
    private function php84Name(array $tokens, int $index): ?string
    {
        $token = $tokens[$index];

        if (!\is_array($token) || !\in_array($token[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)) {
            return null;
        }

        $name = ltrim($token[1], '\\');
        $previous = $tokens[$index - 1] ?? null;
        $next = $tokens[$index + 1] ?? null;
        $afterNext = $tokens[$index + 2] ?? null;

        $isStaticCall = \is_array($next) && $next[0] === T_DOUBLE_COLON && \is_array($afterNext);
        $qualifiedStatic = $isStaticCall ? $name . '::' . $afterNext[1] : null;

        if ($qualifiedStatic !== null && \in_array($qualifiedStatic, self::PHP84_NAMES, true)) {
            return $qualifiedStatic;
        }

        $isMember = \is_array($previous) && \in_array($previous[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION], true);
        $isCall = $next === '(';

        if ($isCall && !$isMember && \in_array(strtolower($name), self::PHP84_FUNCTIONS, true)) {
            return $name;
        }

        $prefixes = array_filter(self::PHP84_NAMES, static fn(string $prefix): bool => !str_contains($prefix, '::') && ($name === $prefix || str_starts_with($name . '\\', $prefix)));

        return $prefixes === [] ? null : $name;
    }

    /**
     * @return list<string>
     */
    private function phpFiles(string $directory): array
    {
        /** @var list<SplFileInfo> $files */
        $files = iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS)), false);
        $paths = array_map(static fn(SplFileInfo $file): string => $file->getPathname(), $files);

        return array_values(array_filter($paths, static fn(string $path): bool => str_ends_with($path, '.php')));
    }
}
