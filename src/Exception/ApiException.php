<?php

declare(strict_types=1);

namespace Invaise\Exception;

/** invAIse answered with an HTTP error status (4xx). */
class ApiException extends InvaiseException
{
    /** @param mixed $body the parsed JSON body (or the raw text) */
    public function __construct(
        public readonly int $status,
        public readonly ?string $errorCode,
        public readonly mixed $body,
        public readonly ?int $retryAfter = null,
        string $message = '',
    ) {
        parent::__construct($message !== '' ? $message : "invAIse answered HTTP {$status}", $status);
    }

    /** @param mixed $body */
    public static function fromResponse(int $status, mixed $body, ?int $retryAfter = null): self
    {
        $b = is_array($body) ? $body : [];
        $code = is_string($b['code'] ?? null) ? $b['code'] : (is_string($b['error'] ?? null) ? $b['error'] : null);
        $text = is_string($b['message'] ?? null) ? $b['message'] : ($code ?? "invAIse answered HTTP {$status}");
        $message = $text . " (HTTP {$status}" . ($code !== null && $code !== $text ? ", {$code}" : '') . ')';

        return match (true) {
            $status === 401 => new AuthenticationException($status, $code, $body, $retryAfter, $message),
            $status === 429 => new RateLimitException($status, $code, $body, $retryAfter, $message),
            default => new self($status, $code, $body, $retryAfter, $message),
        };
    }
}
