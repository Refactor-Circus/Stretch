<?php

declare(strict_types=1);

use Mockery as m;
use RefactorCircus\Stretch\Domains\Connection\Contracts\ClientContract;
use RefactorCircus\Stretch\Domains\Connection\Services\ElasticsearchClient;
use RefactorCircus\Stretch\Exceptions\StretchException;
use RefactorCircus\Stretch\Stretch;

/**
 * The real esql() logic over stubbed transport: the native client is final
 * and cannot be mocked.
 */
class EsqlTestClient extends ElasticsearchClient
{
    public ?Closure $query = null;

    public ?Closure $asyncQuery = null;

    public ?Closure $asyncDelete = null;

    /** @var list<string> */
    public array $deleted = [];

    public function __construct() {}

    protected function esqlQuery(array $body): array
    {
        return ($this->query ?? fn () => throw new RuntimeException('sync query not expected'))($body);
    }

    protected function esqlAsyncQuery(array $body): array
    {
        return ($this->asyncQuery ?? fn () => throw new RuntimeException('async query not expected'))($body);
    }

    protected function esqlAsyncDelete(string $id): void
    {
        $this->deleted[] = $id;

        if ($this->asyncDelete) {
            ($this->asyncDelete)($id);
        }
    }
}

it('runs an ES|QL query and returns its columns and values', function () {
    $client = new EsqlTestClient;
    $client->query = function (array $body) {
        expect($body)->toBe(['query' => 'FROM orders | LIMIT 1', 'params' => ['paid']]);

        return ['columns' => [['name' => 'total', 'type' => 'double']], 'values' => [[12.5]]];
    };

    expect($client->esql('FROM orders | LIMIT 1', ['params' => ['paid']]))
        ->toBe(['columns' => [['name' => 'total', 'type' => 'double']], 'values' => [[12.5]]]);
});

it('keeps the query when an option tries to replace it', function () {
    $client = new EsqlTestClient;
    $client->query = fn (array $body) => ['query' => $body['query']];

    expect($client->esql('FROM orders', ['query' => 'FROM secrets']))->toBe(['query' => 'FROM orders']);
});

it('runs through the async api when a timeout is given', function () {
    $client = new EsqlTestClient;
    $client->asyncQuery = function (array $body) {
        expect($body)->toBe([
            'query' => 'FROM orders',
            'wait_for_completion_timeout' => '1500ms',
            'keep_on_completion' => false,
        ]);

        return ['is_running' => false, 'columns' => [], 'values' => []];
    };

    expect($client->esql('FROM orders', [], 1500))->toHaveKey('values')
        ->and($client->deleted)->toBe([]);
});

it('cancels a query that overruns its timeout', function () {
    $client = new EsqlTestClient;
    $client->asyncQuery = fn () => ['id' => 'abc=', 'is_running' => true];

    expect(fn () => $client->esql('FROM orders', [], 200))
        ->toThrow(StretchException::class, 'ES|QL query timed out after 200ms and was cancelled');

    expect($client->deleted)->toBe(['abc=']);
});

it('still reports the timeout when cancelling fails', function () {
    $client = new EsqlTestClient;
    $client->asyncQuery = fn () => ['id' => 'abc=', 'is_running' => true];
    $client->asyncDelete = fn () => throw new RuntimeException('gone');

    expect(fn () => $client->esql('FROM orders', [], 200))
        ->toThrow(StretchException::class, 'timed out after 200ms');
});

it('wraps ES|QL failures in StretchException', function () {
    $client = new EsqlTestClient;
    $client->query = fn () => throw new RuntimeException('Unknown column [nope]');

    expect(fn () => $client->esql('FROM orders | KEEP nope'))
        ->toThrow(StretchException::class, 'ES|QL query failed: Unknown column [nope]');
});

it('reports a client without ES|QL support as a StretchException', function () {
    $client = new EsqlTestClient;
    $client->query = fn () => throw new Error('Call to undefined method Client::esql()');

    expect(fn () => $client->esql('FROM orders'))->toThrow(StretchException::class, 'ES|QL query failed');
});

it('passes esql through stretch to the client', function () {
    $mock = m::mock(ClientContract::class);
    $mock->shouldReceive('esql')->with('FROM orders', ['params' => [1]], 5000)->once()->andReturn(['values' => []]);

    expect((new Stretch($mock))->esql('FROM orders', ['params' => [1]], 5000))->toBe(['values' => []]);
});
