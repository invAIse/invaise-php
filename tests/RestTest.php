<?php

declare(strict_types=1);

namespace Invaise\Tests;

use Invaise\Rest;

/** Rest::OPERATIONS and the methods describe exactly the operations of the spec snapshot (openapi.json). */
final class RestTest extends TestCase
{
    public function testOperationsMatchTheSpec(): void
    {
        $spec = json_decode((string) file_get_contents(__DIR__ . '/../openapi.json'), true, 512, JSON_THROW_ON_ERROR);
        $fromSpec = [];
        foreach ($spec['paths'] as $path => $item) {
            foreach ($item as $method => $op) {
                $fromSpec[$op['operationId']] = [strtoupper($method), $path, $op['x-scope'] ?? null];
            }
        }
        ksort($fromSpec);
        $ours = Rest::OPERATIONS;
        ksort($ours);
        self::assertSame($fromSpec, $ours);
        foreach (array_keys($fromSpec) as $operationId) {
            self::assertTrue(method_exists(Rest::class, $operationId), "Rest::{$operationId}() is missing");
        }
    }
}
