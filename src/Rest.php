<?php

declare(strict_types=1);

namespace Invaise;

use Invaise\Http\Transport;

/**
 * The REST API (Organisation -> API, Bearer ivk_...): one method per operation of the OpenAPI spec
 * (https://app.invaise.com/api/v1/public/openapi.json). tests/RestTest.php checks that OPERATIONS matches the
 * spec snapshot (openapi.json). Answers are the decoded JSON arrays. invaise #764
 */
final class Rest
{
    public const BASE_PATH = '/api/v1/public';

    /** operationId => [method, path, scope] */
    public const OPERATIONS = [
        'getMe' => ['GET', '/me', null],
        'listCustomers' => ['GET', '/customers', 'read'],
        'getCustomer' => ['GET', '/customers/{id}', 'read'],
        'listInvoices' => ['GET', '/invoices', 'read'],
        'createInvoice' => ['POST', '/invoices', 'write'],
        'getInvoice' => ['GET', '/invoices/{id}', 'read'],
        'sendInvoiceReminder' => ['POST', '/invoices/{id}/reminder', 'write'],
        'markInvoicePaid' => ['POST', '/invoices/{id}/mark-paid', 'write'],
        'writeOffInvoice' => ['POST', '/invoices/{id}/write-off', 'write'],
        'listSubscriptions' => ['GET', '/subscriptions', 'read'],
        'getSubscription' => ['GET', '/subscriptions/{id}', 'read'],
        'listProducts' => ['GET', '/products', 'read'],
        'getProduct' => ['GET', '/products/{id}', 'read'],
        'listBrands' => ['GET', '/brands', 'read'],
    ];

    public function __construct(private readonly Transport $transport, private readonly \Closure $bearer)
    {
    }

    /**
     * Calls any operation by its operationId.
     *
     * @param array<string, int|string> $path
     * @param array<string, mixed> $query
     * @param array<string, mixed>|null $body
     * @return array<string, mixed>
     */
    public function call(string $operationId, array $path = [], array $query = [], ?array $body = null): array
    {
        if (!isset(self::OPERATIONS[$operationId])) {
            throw new \InvalidArgumentException("Unknown REST operation {$operationId}");
        }
        [$method, $template] = self::OPERATIONS[$operationId];
        $url = preg_replace_callback('/\{(\w+)\}/', static function (array $m) use ($path, $operationId): string {
            if (!isset($path[$m[1]])) {
                throw new \InvalidArgumentException("{$operationId}: missing {$m[1]}");
            }
            return rawurlencode((string) $path[$m[1]]);
        }, $template);

        return $this->transport->request($method, self::BASE_PATH . $url, $this->bearer, $query, $body);
    }

    /** @return array<string, mixed> */
    public function getMe(): array { return $this->call('getMe'); }

    /** @param array<string, mixed> $query limit, offset, search, country, created_from, created_to @return array<string, mixed> */
    public function listCustomers(array $query = []): array { return $this->call('listCustomers', [], $query); }

    /** @return array<string, mixed> */
    public function getCustomer(int $id): array { return $this->call('getCustomer', ['id' => $id]); }

    /** @param array<string, mixed> $query limit, offset, status, customer_id, subscription_id, issue_date_from, issue_date_to @return array<string, mixed> */
    public function listInvoices(array $query = []): array { return $this->call('listInvoices', [], $query); }

    /** Creates a DRAFT invoice (no number, nothing sent). Scope write. @param array<string, mixed> $body @return array<string, mixed> */
    public function createInvoice(array $body): array { return $this->call('createInvoice', [], [], $body); }

    /** @return array<string, mixed> */
    public function getInvoice(int $id): array { return $this->call('getInvoice', ['id' => $id]); }

    /** Sends the next payment reminder by e-mail. Scope write. @param array<string, mixed>|null $body @return array<string, mixed> */
    public function sendInvoiceReminder(int $id, ?array $body = null): array { return $this->call('sendInvoiceReminder', ['id' => $id], [], $body); }

    /** Scope write. @param array<string, mixed>|null $body paid_date, note, notify_customer, ... @return array<string, mixed> */
    public function markInvoicePaid(int $id, ?array $body = null): array { return $this->call('markInvoicePaid', ['id' => $id], [], $body); }

    /** Scope write. @param array<string, mixed> $body reason, note, date, ... @return array<string, mixed> */
    public function writeOffInvoice(int $id, array $body): array { return $this->call('writeOffInvoice', ['id' => $id], [], $body); }

    /** @param array<string, mixed> $query limit, offset, status, customer_id, product_id @return array<string, mixed> */
    public function listSubscriptions(array $query = []): array { return $this->call('listSubscriptions', [], $query); }

    /** @return array<string, mixed> */
    public function getSubscription(int $id): array { return $this->call('getSubscription', ['id' => $id]); }

    /** @param array<string, mixed> $query limit, offset, brand_id, active @return array<string, mixed> */
    public function listProducts(array $query = []): array { return $this->call('listProducts', [], $query); }

    /** @return array<string, mixed> */
    public function getProduct(int $id): array { return $this->call('getProduct', ['id' => $id]); }

    /** @return array<string, mixed> */
    public function listBrands(): array { return $this->call('listBrands'); }

    /**
     * Walks every page of a list operation (listCustomers, listInvoices, listSubscriptions, listProducts):
     * foreach ($invaise->rest->paginate('listInvoices', ['status' => 'overdue']) as $invoice) { ... }
     *
     * @param array<string, mixed> $query
     * @return \Generator<int, array<string, mixed>>
     */
    public function paginate(string $operationId, array $query = []): \Generator
    {
        $offset = (int) ($query['offset'] ?? 0);
        while ($offset !== null) {
            $page = $this->call($operationId, [], ['offset' => $offset] + $query);
            foreach ($page['data'] ?? [] as $item) {
                yield $item;
            }
            $next = $page['paging']['next_offset'] ?? null;
            $offset = $next === null ? null : (int) $next;
        }
    }
}
