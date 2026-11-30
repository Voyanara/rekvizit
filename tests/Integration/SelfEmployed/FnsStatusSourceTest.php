<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Integration\SelfEmployed;

use DateTimeImmutable;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientExceptionInterface;
use RuntimeException;
use Voyanara\Rekvizit\Requisites\Domain\Inn;
use Voyanara\Rekvizit\SelfEmployed\Application\Exception\RateLimitExceeded;
use Voyanara\Rekvizit\SelfEmployed\Application\Exception\StatusCheckFailed;
use Voyanara\Rekvizit\SelfEmployed\Infrastructure\FnsStatusSource;
use Voyanara\Rekvizit\Tests\Support\FakeHttpClient;

/**
 * Responses follow "Описание API публичного сервиса ФНС России «Проверка статуса налогоплательщика налога
 * на профессиональный доход (самозанятого)»", npd.nalog.ru/check-status.
 */
final class FnsStatusSourceTest extends TestCase
{
    private const string INN = '500100732259';

    public function test_posts_the_inn_and_the_date_as_json(): void
    {
        $client = new FakeHttpClient($this->json(200, ['status' => true, 'message' => self::INN . ' является плательщиком налога на профессиональный доход']));

        $this->fetch($client, '2026-11-30');

        $request = $client->requests[0];
        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://statusnpd.nalog.ru/api/v1/tracker/taxpayer_status', (string) $request->getUri());
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        self::assertStringContainsString('rekvizit', $request->getHeaderLine('User-Agent'));
        self::assertSame('{"inn":"500100732259","requestDate":"2026-11-30"}', (string) $request->getBody());
    }

    public function test_reads_a_positive_answer(): void
    {
        $message = self::INN . ' является плательщиком налога на профессиональный доход';

        $status = $this->fetch(new FakeHttpClient($this->json(200, ['status' => true, 'message' => $message])), '2026-11-30');

        self::assertTrue($status->isSelfEmployed);
        self::assertSame($message, $status->message);
        self::assertSame(self::INN, $status->inn->value);
        self::assertSame('2026-11-30', $status->date->format('Y-m-d'));
    }

    public function test_reads_a_negative_answer_and_ignores_new_fields(): void
    {
        $status = $this->fetch(new FakeHttpClient($this->json(200, ['status' => false, 'message' => 'не является', 'extra' => [1, 2]])), '2026-11-30');

        self::assertFalse($status->isSelfEmployed);
        self::assertSame('не является', $status->message);
    }

    public function test_a_missing_message_is_empty(): void
    {
        self::assertSame('', $this->fetch(new FakeHttpClient($this->json(200, ['status' => false])), '2026-11-30')->message);
    }

    public function test_the_rate_limit_has_its_own_exception(): void
    {
        $client = new FakeHttpClient($this->json(422, [
            'code' => 'taxpayer.status.service.limited.error',
            'message' => 'Превышено количество запросов к сервису с одного ip-адреса в единицу времени',
        ]));

        $this->expectException(RateLimitExceeded::class);
        $this->expectExceptionMessage('2 requests a minute');

        $this->fetch($client, '2026-11-30');
    }

    /**
     * @return iterable<string, array{Response, string}>
     */
    public static function failures(): iterable
    {
        yield 'service unavailable' => [
            self::response(422, '{"code":"taxpayer.status.service.unavailable.error","message":"Сервис временно недоступен"}'),
            'temporarily unavailable',
        ];
        yield 'validation failed' => [
            self::response(422, '{"code":"validation.failed","message":"Указан некорректный ИНН"}'),
            'Указан некорректный ИНН',
        ];
        yield 'unknown business error' => [self::response(422, '{"code":"something.new"}'), 'something.new'];
        yield 'service unavailable behind a proxy' => [self::response(503, '<html>503</html>'), 'temporarily unavailable'];
        yield 'gateway timeout' => [self::response(504, ''), 'temporarily unavailable'];
        yield 'unknown business error as a list' => [self::response(422, '["x"]'), 'not a JSON object'];
        yield 'bad request' => [self::response(400, ''), 'HTTP 400'];
        yield 'internal error' => [self::response(500, '<html>error</html>'), 'HTTP 500'];
        yield 'redirect' => [self::response(302, ''), 'HTTP 302'];
        yield 'not json' => [self::response(200, '<html>maintenance</html>'), 'not valid JSON'];
        yield 'no status' => [self::response(200, '{"message":"?"}'), 'no "status"'];
        yield 'status is not boolean' => [self::response(200, '{"status":"true"}'), 'no "status"'];
        yield 'json list' => [self::response(200, '[true]'), 'not a JSON object'];
    }

    #[DataProvider('failures')]
    public function test_reports_failures(Response $response, string $message): void
    {
        $this->expectException(StatusCheckFailed::class);
        $this->expectExceptionMessage($message);

        $this->fetch(new FakeHttpClient($response), '2026-11-30');
    }

    public function test_http_429_is_the_rate_limit(): void
    {
        $this->expectException(RateLimitExceeded::class);

        $this->fetch(new FakeHttpClient(self::response(429, '')), '2026-11-30');
    }

    public function test_the_inn_is_masked_in_the_messages_of_the_service(): void
    {
        $client = new FakeHttpClient(self::response(422, '{"code":"validation.failed","message":"ИНН ' . self::INN . ' не найден"}'));

        try {
            $this->fetch($client, '2026-11-30');
            self::fail('Expected a failure.');
        } catch (StatusCheckFailed $exception) {
            self::assertStringNotContainsString(self::INN, $exception->getMessage(), 'exception messages end up in logs');
            self::assertStringContainsString('5001******59', $exception->getMessage());
        }
    }

    public function test_reads_a_body_that_a_middleware_has_already_read(): void
    {
        $response = $this->json(200, ['status' => true, 'message' => 'ok']);
        $response->getBody()->getContents();

        self::assertTrue($this->fetch(new FakeHttpClient($response), '2026-11-30')->isSelfEmployed);
    }

    public function test_refuses_a_response_announced_as_too_large_without_reading_it(): void
    {
        $response = new Response(200, ['Content-Length' => '10000000'], '{"status":true}');

        $this->expectException(StatusCheckFailed::class);
        $this->expectExceptionMessage('larger than');

        $this->fetch(new FakeHttpClient($response), '2026-11-30');
    }

    public function test_the_response_limit_must_be_positive(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new FnsStatusSource(new FakeHttpClient(), maxResponseBytes: 0);
    }

    public function test_only_the_rate_limit_is_a_rate_limit(): void
    {
        try {
            $this->fetch(new FakeHttpClient(self::response(422, '{"code":"validation.failed","message":"x"}')), '2026-11-30');
            self::fail('Expected a failure.');
        } catch (StatusCheckFailed $exception) {
            self::assertNotInstanceOf(RateLimitExceeded::class, $exception);
        }
    }

    public function test_reports_a_network_error(): void
    {
        $error = new class ('Connection timed out') extends RuntimeException implements ClientExceptionInterface {};

        $this->expectException(StatusCheckFailed::class);
        $this->expectExceptionMessage('Connection timed out');

        $this->fetch(new FakeHttpClient($error), '2026-11-30');
    }

    public function test_refuses_a_response_larger_than_the_limit(): void
    {
        $client = new FakeHttpClient(self::response(200, '{"status":true,"message":"' . str_repeat('x', 70_000) . '"}'));

        $this->expectException(StatusCheckFailed::class);
        $this->expectExceptionMessage('larger than');

        $this->fetch($client, '2026-11-30');
    }

    public function test_the_address_can_be_changed(): void
    {
        $client = new FakeHttpClient($this->json(200, ['status' => true]));
        $factory = new HttpFactory();

        (new FnsStatusSource($client, $factory, $factory, 'https://npd-proxy.test/status'))
            ->fetch(Inn::fromString(self::INN), new DateTimeImmutable('2026-11-30'));

        self::assertSame('https://npd-proxy.test/status', (string) $client->requests[0]->getUri());
    }

    private function fetch(FakeHttpClient $client, string $date): \Voyanara\Rekvizit\SelfEmployed\Domain\TaxpayerStatus
    {
        $factory = new HttpFactory();

        return (new FnsStatusSource($client, $factory, $factory))->fetch(Inn::fromString(self::INN), new DateTimeImmutable($date));
    }

    /**
     * @param array<string, mixed> $body
     */
    private function json(int $status, array $body): Response
    {
        return self::response($status, json_encode($body, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    private static function response(int $status, string $body): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], $body);
    }
}
