<?php

declare(strict_types=1);

namespace Invaise\Tests\Fixtures;

use Nyholm\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/** A PSR-18 client that answers from a queue and records the requests (no network). */
final class MockClient implements ClientInterface
{
    /** @var RequestInterface[] */
    public array $requests = [];
    /** @var array<int, ResponseInterface|\Throwable> */
    private array $queue = [];

    /** @param array<string, mixed>|string $body */
    public function push(int $status, array|string $body = [], array $headers = []): self
    {
        $this->queue[] = new Response($status, ['Content-Type' => 'application/json'] + $headers, is_string($body) ? $body : json_encode($body));
        return $this;
    }

    public function pushNetworkError(string $message): self
    {
        $this->queue[] = new class($message) extends \RuntimeException implements NetworkExceptionInterface {
            public function getRequest(): RequestInterface
            {
                return new \Nyholm\Psr7\Request('GET', 'http://x');
            }
        };
        return $this;
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;
        $next = array_shift($this->queue) ?? new Response(500);
        if ($next instanceof \Throwable) {
            throw $next;
        }
        return $next;
    }

    /** @return array<string, mixed>|null */
    public function lastBody(): ?array
    {
        $r = end($this->requests);
        $text = (string) $r->getBody();
        return $text === '' ? null : json_decode($text, true);
    }
}
