<?php

declare(strict_types=1);

namespace Invaise\Http;

use Http\Discovery\Psr17FactoryDiscovery;
use Http\Discovery\Psr18ClientDiscovery;
use Invaise\Exception\ApiException;
use Invaise\Exception\ConnectionException;
use Invaise\Invaise;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * One small HTTP layer on any PSR-18 client (invaise #764). Without a client, php-http/discovery finds the one
 * installed (Guzzle, Symfony HttpClient, ...).
 */
final class Transport
{
    private readonly ClientInterface $client;
    private readonly RequestFactoryInterface $requestFactory;
    private readonly StreamFactoryInterface $streamFactory;
    public readonly string $baseUrl;

    public function __construct(
        string $baseUrl,
        ?ClientInterface $client = null,
        ?RequestFactoryInterface $requestFactory = null,
        ?StreamFactoryInterface $streamFactory = null,
    ) {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->client = $client ?? Psr18ClientDiscovery::find();
        $this->requestFactory = $requestFactory ?? Psr17FactoryDiscovery::findRequestFactory();
        $this->streamFactory = $streamFactory ?? Psr17FactoryDiscovery::findStreamFactory();
    }

    /**
     * @param string|\Closure():string|null $bearer "key:secret", "ivk_..." (or a closure giving it), null for public endpoints
     * @param array<string, mixed> $query
     * @param array<string, mixed>|null $body
     * @param int[] $passStatuses HTTP statuses whose JSON body is returned instead of thrown (e.g. 404 of a licence check)
     * @return array<string, mixed>
     */
    public function request(string $method, string $path, string|\Closure|null $bearer, array $query = [], ?array $body = null, array $passStatuses = []): array
    {
        $url = $this->baseUrl . $path . self::queryString($query);
        $request = $this->requestFactory->createRequest($method, $url)
            ->withHeader('Accept', 'application/json')
            ->withHeader('User-Agent', 'invaise-php/' . Invaise::VERSION);
        $token = $bearer instanceof \Closure ? $bearer() : $bearer;
        if ($token !== null && $token !== '') {
            $request = $request->withHeader('Authorization', 'Bearer ' . $token);
        }
        if ($body !== null) {
            $json = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $request = $request->withHeader('Content-Type', 'application/json')->withBody($this->streamFactory->createStream($json));
        }

        try {
            $response = $this->client->sendRequest($request);
        } catch (ClientExceptionInterface $e) {
            throw new ConnectionException('Could not reach invAIse: ' . $e->getMessage(), 0, $e);
        }

        $status = $response->getStatusCode();
        $text = (string) $response->getBody();
        $parsed = $text === '' ? [] : json_decode($text, true);
        $isJson = $text === '' || json_last_error() === JSON_ERROR_NONE;

        if (($status >= 200 && $status < 300) || in_array($status, $passStatuses, true)) {
            if (!$isJson || !is_array($parsed)) {
                throw new ConnectionException("invAIse answered HTTP {$status} without JSON (is the base URL right? {$this->baseUrl})");
            }
            return $parsed;
        }
        if ($status >= 500) {
            throw new ConnectionException("invAIse answered HTTP {$status}", $status);
        }
        $retry = $response->getHeaderLine('Retry-After');
        throw ApiException::fromResponse($status, $isJson ? $parsed : $text, ctype_digit($retry) ? (int) $retry : null);
    }

    /** @param array<string, mixed> $query */
    private static function queryString(array $query): string
    {
        $pairs = [];
        foreach ($query as $k => $v) {
            if ($v === null) {
                continue;
            }
            if (is_array($v)) {
                $v = implode(',', $v);
            } elseif (is_bool($v)) {
                $v = $v ? 'true' : 'false';
            }
            $pairs[$k] = (string) $v;
        }
        return $pairs ? '?' . http_build_query($pairs, '', '&', PHP_QUERY_RFC3986) : '';
    }
}
