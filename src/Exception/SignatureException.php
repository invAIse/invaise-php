<?php

declare(strict_types=1);

namespace Invaise\Exception;

/** A webhook signature is missing, malformed, wrong or too old. */
class SignatureException extends InvaiseException
{
}
