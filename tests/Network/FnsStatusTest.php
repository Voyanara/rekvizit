<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Network;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Voyanara\Rekvizit\Rekvizit;
use Voyanara\Rekvizit\SelfEmployed\Application\Exception\RateLimitExceeded;

/**
 * One real request to the FNS self-employed service. Not part of the default run: composer test:network.
 * The service allows 2 requests a minute from one IP address; when the limit is hit the test is skipped.
 */
#[Group('network')]
final class FnsStatusTest extends TestCase
{
    public function test_the_service_answers_in_the_documented_format(): void
    {
        try {
            $status = Rekvizit::selfEmployed(cacheTtl: 0)->check('500100732259');
        } catch (RateLimitExceeded $exception) {
            self::markTestSkipped($exception->getMessage());
        }

        self::assertSame('500100732259', $status->inn->value);
        self::assertNotSame('', $status->message, 'the service explains its answer');
    }
}
