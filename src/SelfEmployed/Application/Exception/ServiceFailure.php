<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\SelfEmployed\Application\Exception;

/**
 * Every failure of the self-employed check other than the rate limit: the service is down, refused
 * the request, answered an HTTP error or something unexpected, or could not be reached.
 */
final class ServiceFailure extends StatusCheckFailed {}
