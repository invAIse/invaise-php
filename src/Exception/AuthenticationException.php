<?php

declare(strict_types=1);

namespace Invaise\Exception;

/** 401: the credentials are missing, wrong, revoked or expired. */
class AuthenticationException extends ApiException
{
}
