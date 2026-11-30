<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Unit;

use Override;
use PHPUnit\Framework\TestCase;
use Voyanara\Rekvizit\Rekvizit;

final class RekvizitTest extends TestCase
{
    #[Override]
    protected function tearDown(): void
    {
        putenv(Rekvizit::PATH_VARIABLE);
        unset($_ENV[Rekvizit::PATH_VARIABLE], $_SERVER[Rekvizit::PATH_VARIABLE]);
    }

    public function test_the_default_path_is_in_the_project_var_directory(): void
    {
        self::assertStringEndsWith('/var/rekvizit/bik.json', Rekvizit::defaultPath());
    }

    public function test_the_path_can_come_from_the_process_environment(): void
    {
        putenv(Rekvizit::PATH_VARIABLE . '=/srv/from-putenv.json');

        self::assertSame('/srv/from-putenv.json', Rekvizit::defaultPath());
    }

    /**
     * Symfony Dotenv fills $_ENV and $_SERVER without calling putenv().
     */
    public function test_the_path_can_come_from_dotenv_variables(): void
    {
        $_ENV[Rekvizit::PATH_VARIABLE] = '/srv/from-env.json';
        self::assertSame('/srv/from-env.json', Rekvizit::defaultPath());

        unset($_ENV[Rekvizit::PATH_VARIABLE]);
        $_SERVER[Rekvizit::PATH_VARIABLE] = '/srv/from-server.json';
        self::assertSame('/srv/from-server.json', Rekvizit::defaultPath());
    }
}
