<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\SelfEmployed\Application\Exception;

/**
 * The FNS service allows 2 requests a minute from one IP address. Retry after a minute, for example
 * by releasing a queued job back with a delay.
 */
final class RateLimitExceeded extends StatusCheckFailed {}
