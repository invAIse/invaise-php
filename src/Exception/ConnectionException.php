<?php

declare(strict_types=1);

namespace Invaise\Exception;

/**
 * invAIse could not be reached (network error, timeout) or answered with a 5xx.
 * For licence checks: let the user in and log it; do not lock out a paying customer because of a hiccup.
 */
class ConnectionException extends InvaiseException
{
}
