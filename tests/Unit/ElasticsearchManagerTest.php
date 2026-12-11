<?php

declare(strict_types=1);

use RefactorCircus\Stretch\Domains\Connection\Services\ElasticsearchClient;
use RefactorCircus\Stretch\Domains\Connection\Services\ElasticsearchManager;
use RefactorCircus\Stretch\Exceptions\StretchException;

it('returns the default connection name from config', function () {
    config(['stretch.default' => 'default']);

    $manager = new ElasticsearchManager(app());

    expect($manager->getDefaultConnection())->toBe('default');
});

it('returns all configured connection names', function () {
    config([
        'stretch.connections' => [
            'default' => ['hosts' => ['localhost:9200'], 'ssl_verification' => true],
            'analytics' => ['hosts' => ['analytics:9200'], 'ssl_verification' => true],
        ],
    ]);

    $manager = new ElasticsearchManager(app());

    expect($manager->getConnections())->toBe(['default', 'analytics']);
});

it('throws exception for unconfigured connection', function () {
    config([
        'stretch.connections' => [
            'default' => ['hosts' => ['localhost:9200'], 'ssl_verification' => true],
        ],
    ]);

    $manager = new ElasticsearchManager(app());

    expect(fn () => $manager->connection('nonexistent'))
        ->toThrow(InvalidArgumentException::class, 'Elasticsearch connection [nonexistent] not configured.');
});

it('can purge a cached connection', function () {
    config([
        'stretch.default' => 'default',
        'stretch.logging.enabled' => false,
        'stretch.connections' => [
            'default' => [
                'hosts' => ['localhost:9200'],
                'username' => null,
                'password' => null,
                'cloud_id' => null,
                'api_key' => null,
                'ssl_verification' => true,
            ],
        ],
    ]);

    $manager = new ElasticsearchManager(app());

    // Create a connection to cache it
    $firstConnection = $manager->connection('default');
    // Purge it
    $manager->purge('default');
    // Getting again should create a new instance
    $secondConnection = $manager->connection('default');

    // They should be different instances since purge forces recreation
    expect($firstConnection)->not->toBe($secondConnection);
});

it('can disconnect all cached connections', function () {
    config([
        'stretch.default' => 'default',
        'stretch.logging.enabled' => false,
        'stretch.connections' => [
            'default' => [
                'hosts' => ['localhost:9200'],
                'username' => null,
                'password' => null,
                'cloud_id' => null,
                'api_key' => null,
                'ssl_verification' => true,
            ],
        ],
    ]);

    $manager = new ElasticsearchManager(app());

    // Create a connection
    $firstConnection = $manager->connection('default');
    // Disconnect all
    $manager->disconnect();
    // Getting again should create a new instance
    $secondConnection = $manager->connection('default');

    expect($firstConnection)->not->toBe($secondConnection);
});

it('caches connections and returns same instance', function () {
    config([
        'stretch.default' => 'default',
        'stretch.logging.enabled' => false,
        'stretch.connections' => [
            'default' => [
                'hosts' => ['localhost:9200'],
                'username' => null,
                'password' => null,
                'cloud_id' => null,
                'api_key' => null,
                'ssl_verification' => true,
            ],
        ],
    ]);

    $manager = new ElasticsearchManager(app());

    $first = $manager->connection('default');
    $second = $manager->connection('default');

    expect($first)->toBe($second);
});

it('uses default connection when null is passed', function () {
    config([
        'stretch.default' => 'default',
        'stretch.logging.enabled' => false,
        'stretch.connections' => [
            'default' => [
                'hosts' => ['localhost:9200'],
                'username' => null,
                'password' => null,
                'cloud_id' => null,
                'api_key' => null,
                'ssl_verification' => true,
            ],
        ],
    ]);

    $manager = new ElasticsearchManager(app());

    $defaultConn = $manager->connection();
    $explicitConn = $manager->connection('default');

    expect($defaultConn)->toBe($explicitConn);
});

/**
 * A connection to a port nothing listens on, so every request fails at the
 * network level, the way a timeout does.
 */
function unreachableConnection(array $overrides = []): ElasticsearchClient
{
    config([
        'stretch.logging.enabled' => false,
        'stretch.connections.unreachable' => [
            'hosts' => ['http://127.0.0.1:1'],
            'ssl_verification' => true,
            'connect_timeout' => 1,
            'timeout' => 1,
            ...$overrides,
        ],
    ]);

    return new ElasticsearchClient((new ElasticsearchManager(app()))->connection('unreachable'));
}

function searchFailure(ElasticsearchClient $client): ?StretchException
{
    try {
        $client->search(['index' => 'posts']);
    } catch (StretchException $exception) {
        return $exception;
    }

    return null;
}

it('keeps a node reachable after a network failure instead of failing every later request', function () {
    $client = unreachableConnection();

    $first = searchFailure($client);
    $second = searchFailure($client);

    expect($first)->toBeInstanceOf(StretchException::class)
        ->and($second)->toBeInstanceOf(StretchException::class)
        ->and($second->getMessage())->not->toContain('No alive nodes')
        ->and($second->getMessage())->toContain('127.0.0.1');
});

it('names the network error behind a request that ran out of retries', function () {
    expect(fn () => unreachableConnection()->search(['index' => 'posts']))
        ->toThrow(StretchException::class, 'Exceeded maximum number of retries (1): ');
});

it('applies the retries a connection declares', function () {
    expect(fn () => unreachableConnection(['retries' => 0])->search(['index' => 'posts']))
        ->toThrow(StretchException::class, 'Exceeded maximum number of retries (0): ');
});
