<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Integration;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Voyanara\Rekvizit\Console\Console;
use Voyanara\Rekvizit\SelfEmployed\Application\Exception\StatusCheckFailed;
use Voyanara\Rekvizit\SelfEmployed\Application\SelfEmployedChecker;
use Voyanara\Rekvizit\Tests\Support\FakeStatusSource;
use Voyanara\Rekvizit\Tests\Support\ZipFixture;

/**
 * The command behind vendor/bin/rekvizit.
 */
final class ConsoleTest extends TestCase
{
    private string $directory;

    private string $archive;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/rekvizit-cli-' . bin2hex(random_bytes(6)) . '/bik.json';
        $this->archive = tempnam(sys_get_temp_dir(), 'rekvizit-') . '.zip';
        file_put_contents($this->archive, ZipFixture::directory());
    }

    protected function tearDown(): void
    {
        @unlink($this->archive);
        @unlink($this->directory);
        @rmdir(\dirname($this->directory));
    }

    public function test_status_says_that_the_directory_is_not_installed(): void
    {
        [$code, $output] = $this->execute('status', '--path=' . $this->directory);

        self::assertSame(1, $code);
        self::assertStringContainsString('not installed', $output);
        self::assertStringContainsString('rekvizit update', $output);
    }

    public function test_update_imports_a_local_archive_and_status_reports_it(): void
    {
        [$code, $output] = $this->execute('update', '--path=' . $this->directory, '--from=' . $this->archive);

        self::assertSame(0, $code, $output);
        self::assertStringContainsString('8 participants', $output);
        self::assertStringContainsString('2026-11-29', $output);
        self::assertFileExists($this->directory);

        [$code, $output] = $this->execute('status', '--path=' . $this->directory);

        self::assertSame(0, $code);
        self::assertStringContainsString('2026-11-29', $output);
        self::assertStringContainsString('8 participants', $output);
    }

    public function test_update_refuses_a_suspicious_directory_unless_forced(): void
    {
        $smaller = ZipFixture::singleBankFile();
        $this->execute('update', '--path=' . $this->directory, '--from=' . $this->archive);

        [$code, $output] = $this->execute('update', '--path=' . $this->directory, '--from=' . $smaller);
        self::assertSame(1, $code);
        self::assertStringContainsString('only 1 participants instead of 8', $output);

        [$code] = $this->execute('update', '--path=' . $this->directory, '--from=' . $smaller, '--force');
        unlink($smaller);
        self::assertSame(0, $code);
        self::assertStringContainsString('1 participants', $this->execute('status', '--path=' . $this->directory)[1]);
    }

    public function test_update_reports_a_failure(): void
    {
        [$code, $output] = $this->execute('update', '--path=' . $this->directory, '--from=/missing.zip');

        self::assertSame(1, $code);
        self::assertStringContainsString('/missing.zip', $output);
    }

    public function test_search_lists_matching_banks(): void
    {
        $this->execute('update', '--path=' . $this->directory, '--from=' . $this->archive);

        [$code, $output] = $this->execute('search', 'сбербанк', '--path=' . $this->directory);

        self::assertSame(0, $code, $output);
        self::assertStringContainsString('044525225', $output);
        self::assertStringContainsString('ПАО Сбербанк', $output);
        self::assertStringContainsString('30101810400000000225', $output);
        self::assertStringContainsString('Москва', $output);
    }

    public function test_search_accepts_several_words_limit_and_inactive_banks(): void
    {
        $this->execute('update', '--path=' . $this->directory, '--from=' . $this->archive);

        [, $output] = $this->execute('search', 'АСВ', '--limit=1', '--path=' . $this->directory);
        self::assertSame(1, substr_count($output, PHP_EOL));

        [$code] = $this->execute('search', 'тайдон', '--path=' . $this->directory);
        self::assertSame(1, $code, 'licence revoked: hidden by default');

        [$code, $output] = $this->execute('search', 'нко', 'тайдон', '--all', '--path=' . $this->directory);
        self::assertSame(0, $code);
        self::assertStringContainsString('043207777', $output);
    }

    public function test_search_reports_nothing_found(): void
    {
        $this->execute('update', '--path=' . $this->directory, '--from=' . $this->archive);

        [$code, $output] = $this->execute('search', 'альфа', '--path=' . $this->directory);

        self::assertSame(1, $code);
        self::assertStringContainsString('Nothing found', $output);
    }

    public function test_search_needs_a_query_and_a_valid_limit(): void
    {
        self::assertSame(2, $this->execute('search', '--path=' . $this->directory)[0]);
        self::assertSame(2, $this->execute('search', '«»', '--path=' . $this->directory)[0]);
        self::assertSame(2, $this->execute('search', 'банк', '--limit=abc', '--path=' . $this->directory)[0]);
    }

    public function test_search_without_the_directory_explains_how_to_install_it(): void
    {
        [$code, $output] = $this->execute('search', 'банк', '--path=' . $this->directory);

        self::assertSame(1, $code);
        self::assertStringContainsString('rekvizit update', $output);
    }

    public function test_self_employed_reports_a_positive_answer(): void
    {
        $source = new FakeStatusSource(true);

        [$code, $output] = $this->execute(new Console($this->checker($source)), 'self-employed', '500100732259', '--date=2026-11-20');

        self::assertSame(0, $code, $output);
        self::assertStringContainsString('500100732259 is self-employed on 2026-11-20', $output);
        self::assertStringContainsString('является плательщиком', $output);
        self::assertSame([['500100732259', '2026-11-20']], $source->calls);
    }

    public function test_self_employed_reports_a_negative_answer_and_failures(): void
    {
        $checker = $this->checker(new FakeStatusSource(false, StatusCheckFailed::rateLimited()));

        [$code, $output] = $this->execute(new Console($checker), 'self-employed', '500100732259');
        self::assertSame(1, $code);
        self::assertStringContainsString('500100732259 is not self-employed', $output);

        [$code, $output] = $this->execute(new Console($checker), 'self-employed', '500100732259');
        self::assertSame(3, $code, 'unknown status is not "not self-employed"');
        self::assertStringContainsString('2 requests a minute', $output);
    }

    public function test_options_can_be_given_with_a_space(): void
    {
        $this->execute('update', '--path', $this->directory, '--from', $this->archive);

        [$code, $output] = $this->execute('search', '--limit', '1', 'асв', '--path', $this->directory);

        self::assertSame(0, $code, $output);
        self::assertSame(1, substr_count($output, PHP_EOL));

        $source = new FakeStatusSource(true);
        $this->execute(new Console($this->checker($source)), 'self-employed', '--date', '2026-11-20', '500100732259');
        self::assertSame([['500100732259', '2026-11-20']], $source->calls);
    }

    public function test_unknown_or_incomplete_options_are_errors(): void
    {
        [$code, $output] = $this->execute('search', 'банк', '--limt=5', '--path=' . $this->directory);
        self::assertSame(2, $code);
        self::assertStringContainsString('Unknown option "--limt"', $output);

        [$code, $output] = $this->execute('search', 'банк', '--path=' . $this->directory, '--limit');
        self::assertSame(2, $code);
        self::assertStringContainsString('"--limit" needs a value', $output);

        self::assertSame(2, $this->execute('status', '--force=yes')[0], 'a flag takes no value');
    }

    public function test_help_explains_the_exit_codes(): void
    {
        self::assertStringContainsString('Exit codes', $this->execute('help')[1]);
    }

    public function test_self_employed_needs_a_valid_inn_and_date(): void
    {
        $console = new Console($this->checker(new FakeStatusSource()));

        self::assertSame(2, $this->execute($console, 'self-employed')[0]);
        self::assertSame(2, $this->execute($console, 'self-employed', '7707083893')[0], 'an organisation');
        self::assertSame(2, $this->execute($console, 'self-employed', '500100732250')[0], 'wrong control digits');
        self::assertSame(2, $this->execute($console, 'self-employed', '500100732259', '--date=30.11.2026')[0]);
        self::assertSame(2, $this->execute($console, 'self-employed', '500100732259', '--date=2018-12-31')[0]);
    }

    public function test_help_lists_the_commands(): void
    {
        [$code, $output] = $this->execute();

        self::assertSame(0, $code);
        self::assertStringContainsString('update', $output);
        self::assertStringContainsString('status', $output);
        self::assertStringContainsString('search', $output);
        self::assertStringContainsString('self-employed', $output);
    }

    public function test_unknown_command_is_an_error(): void
    {
        [$code, $output] = $this->execute('deploy');

        self::assertSame(2, $code);
        self::assertStringContainsString('Unknown command "deploy"', $output);
    }

    private function checker(FakeStatusSource $source): SelfEmployedChecker
    {
        return new SelfEmployedChecker($source, static fn(): DateTimeImmutable => new DateTimeImmutable('2026-11-30 12:00'));
    }

    /**
     * @return array{int, string}
     */
    private function execute(Console|string ...$arguments): array
    {
        $console = new Console();
        $words = [];

        foreach ($arguments as $argument) {
            if ($argument instanceof Console) {
                $console = $argument;

                continue;
            }

            $words[] = $argument;
        }

        $output = fopen('php://memory', 'w+');
        self::assertIsResource($output);

        $code = $console->run(['rekvizit', ...$words], $output);
        rewind($output);

        return [$code, (string) stream_get_contents($output)];
    }
}
