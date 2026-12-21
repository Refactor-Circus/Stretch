<?php

declare(strict_types=1);

use Elastic\Elasticsearch\ClientBuilder;
use Nyholm\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RefactorCircus\Stretch\Domains\Connection\Services\ElasticsearchClient;
use RefactorCircus\Stretch\Exceptions\StretchException;

/**
 * A PSR-18 client that records every request and answers from a queue, so
 * the real ElasticsearchClient and native client run end to end without any
 * network traffic.
 */
final class RecordingHttpClient implements ClientInterface
{
    /** @var list<RequestInterface> */
    public array $requests = [];

    /** @param  list<array{int, array}>  $responses  status and JSON body */
    public function __construct(private array $responses) {}

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;
        [$status, $body] = array_shift($this->responses) ?? throw new RuntimeException('Unexpected request: '.$request->getUri());

        return new Response($status, ['Content-Type' => 'application/json', 'X-Elastic-Product' => 'Elasticsearch'], (string) json_encode($body));
    }
}

/**
 * @param  list<array{int, array}>  $responses
 * @return array{ElasticsearchClient, RecordingHttpClient}
 */
function recordingClient(array $responses): array
{
    $http = new RecordingHttpClient($responses);
    $native = ClientBuilder::create()->setHosts(['http://es.test:9200'])->setHttpClient($http)->setRetries(0)->build();

    return [new ElasticsearchClient($native), $http];
}

beforeEach(function () {
    config(['stretch.logging.enabled' => false]);
});

// ── inference() ─────────────────────────────────────────

it('runs an inference endpoint with its input', function () {
    [$client, $http] = recordingClient([[200, ['text_embedding' => [['embedding' => [0.1, 0.2]]]]]]);

    $response = $client->inference('my-embeddings', ['warm']);

    $request = $http->requests[0];
    expect($request->getMethod())->toBe('POST')
        ->and($request->getUri()->getPath())->toBe('/_inference/my-embeddings')
        ->and($request->getUri()->getQuery())->toBe('')
        ->and(json_decode((string) $request->getBody(), true))->toBe(['input' => ['warm']])
        ->and($response)->toBe(['text_embedding' => [['embedding' => [0.1, 0.2]]]]);
});

it('sends the task type in the path, the timeout as a query parameter and extra body fields', function () {
    [$client, $http] = recordingClient([[200, ['rerank' => []]]]);

    $client->inference('my-rerank', 'first passage', taskType: 'rerank', body: ['query' => 'locks'], timeout: '45s');

    $request = $http->requests[0];
    expect($request->getUri()->getPath())->toBe('/_inference/rerank/my-rerank')
        ->and($request->getUri()->getQuery())->toBe('timeout=45s')
        ->and(json_decode((string) $request->getBody(), true))->toBe(['input' => 'first passage', 'query' => 'locks']);
});

it('wraps an inference failure in a StretchException keeping code and previous', function () {
    [$client] = recordingClient([[408, ['error' => ['type' => 'timeout'], 'status' => 408]]]);

    $exception = null;

    try {
        $client->inference('my-embeddings', ['warm']);
    } catch (StretchException $caught) {
        $exception = $caught;
    }

    expect($exception)->toBeInstanceOf(StretchException::class)
        ->and($exception->getMessage())->toContain("inference endpoint 'my-embeddings'")
        ->and($exception->getCode())->toBe(408)
        ->and($exception->getPrevious())->not->toBeNull();
});

// ── aliasTargets() ──────────────────────────────────────

it('lists the concrete indices an alias points at', function () {
    [$client, $http] = recordingClient([[200, [
        'docs_v2' => ['aliases' => ['docs' => []]],
        'docs_v3' => ['aliases' => ['docs' => ['is_write_index' => true]]],
    ]]]);

    expect($client->aliasTargets('docs'))->toBe(['docs_v2', 'docs_v3'])
        ->and($http->requests[0]->getMethod())->toBe('GET')
        ->and($http->requests[0]->getUri()->getPath())->toBe('/_alias/docs');
});

it('returns no targets when the alias does not exist', function () {
    [$client] = recordingClient([[404, ['error' => 'alias [docs] missing', 'status' => 404]]]);

    expect($client->aliasTargets('docs'))->toBe([]);
});

it('rethrows any failure other than a 404 when reading alias targets', function () {
    [$client] = recordingClient([[403, ['error' => ['type' => 'security_exception'], 'status' => 403]]]);

    expect(fn () => $client->aliasTargets('docs'))
        ->toThrow(StretchException::class, "Failed to get the targets of alias 'docs'");
});
