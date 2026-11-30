<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\SelfEmployed\Infrastructure;

use DateTimeImmutable;
use Exception;
use Override;
use Psr\SimpleCache\CacheInterface;
use Voyanara\Rekvizit\Requisites\Domain\Inn;
use Voyanara\Rekvizit\SelfEmployed\Application\Port\StatusCache;
use Voyanara\Rekvizit\SelfEmployed\Domain\TaxpayerStatus;

/**
 * Keeps answers in any PSR-16 cache: the Laravel cache, Symfony Cache (Psr16Cache) and others.
 *
 * The INN is personal data, so it is not stored as is: the key is an HMAC of the INN and the date with
 * the application secret, and the INN in the service's message is replaced by a placeholder. Without
 * the secret, a guessed INN cannot be matched to a key. A cache that fails (Redis is down) behaves as empty.
 */
final readonly class Psr16StatusCache implements StatusCache
{
    private const string PREFIX = 'rekvizit.npd.';
    private const string INN_PLACEHOLDER = '{inn}';

    public function __construct(
        private CacheInterface $cache,
        /** The application secret (Laravel APP_KEY, Symfony kernel.secret). */
        private string $secret = '',
    ) {}

    #[Override]
    public function get(Inn $inn, DateTimeImmutable $date): ?TaxpayerStatus
    {
        try {
            $value = $this->cache->get($this->key($inn, $date));
        } catch (Exception) {
            return null;
        }

        if (!\is_array($value) || !\is_bool($value['selfEmployed'] ?? null) || !\is_string($value['message'] ?? null)) {
            return null;
        }

        $message = str_replace(self::INN_PLACEHOLDER, $inn->value, $value['message']);

        return new TaxpayerStatus($inn, $date, $value['selfEmployed'], $message);
    }

    #[Override]
    public function put(TaxpayerStatus $status, int $ttl): void
    {
        $value = [
            'selfEmployed' => $status->isSelfEmployed,
            'message' => str_replace($status->inn->value, self::INN_PLACEHOLDER, $status->message),
        ];

        try {
            $this->cache->set($this->key($status->inn, $status->date), $value, $ttl);
        } catch (Exception) {
            // A cache that does not work must not break the check.
        }
    }

    private function key(Inn $inn, DateTimeImmutable $date): string
    {
        return self::PREFIX . hash_hmac('sha1', $inn->value . '|' . $date->format('Y-m-d'), $this->secret);
    }
}
