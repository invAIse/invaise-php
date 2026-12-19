<?php

declare(strict_types=1);

namespace Invaise\Exception;

/** 429: too many requests; see $retryAfter. */
class RateLimitException extends ApiException
{
}
