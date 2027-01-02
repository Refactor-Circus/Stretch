<?php

declare(strict_types=1);

use Elastic\Elasticsearch\ClientBuilder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Nyholm\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RefactorCircus\Keen\Domains\Audit\Models\AuditEntryModel;
use RefactorCircus\Keen\KeenServiceProvider;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Stretch\Domains\Connection\Enums\ClusterOperation;
use RefactorCircus\Stretch\Domains\Connection\Events\ClusterChangingFailedActionEvent;
use RefactorCircus\Stretch\Domains\Connection\Services\ElasticsearchClient;
use RefactorCircus\Stretch\Exceptions\StretchException;
use RefactorCircus\Stretch\Support\Suite;

/*
 * With Keystone, Keen and the package itself in the application. Skipped
 * where Keystone cannot be installed.
 */

beforeEach(function (): void {
    app()->register(KeenServiceProvider::class);
    Artisan::call('migrate', ['--path' => dirname((string) (new ReflectionClass(KeenServiceProvider::class))->getFileName(), 2).'/database/migrations', '--realpath' => true]);
})->skip(fn (): bool => ! class_exists(Package::class), 'Needs refactor-circus/keystone.');

it('declares its keen and spotlight features, on by default', function (): void {
    $package = app(PackageRegistry::class)->get('stretch');

    expect($package->active('keen'))->toBeTrue()
        ->and($package->active('spotlight'))->toBeTrue()
        ->and($package->features['keen']['everyone'])->toBeTrue();

    config()->set(['stretch.audit.enabled' => false, 'stretch.spotlight.enabled' => false]);

    expect($package->active('keen'))->toBeFalse()
        ->and($package->active('spotlight'))->toBeFalse();
});

it('names finished events of its own for spotlight', function (): void {
    foreach ((array) config('stretch.spotlight.events') as $class => $name) {
        expect(is_subclass_of((string) $class, ActionFinishedEvent::class))->toBeTrue()
            ->and(app(PackageRegistry::class)->for((string) $class)?->key)->toBe('stretch')
            ->and(is_string($name) && $name !== '')->toBeTrue();
    }
});

it('has keen record a change to the cluster, and no search or document write', function (): void {
    $client = suiteClient(200);

    $client->createIndex('products');
    $client->updateAliases([['add' => ['index' => 'products', 'alias' => 'catalog']]]);
    $client->search(['index' => 'products']);
    $client->index(['index' => 'products', 'body' => ['name' => 'Cog']]);

    $entries = AuditEntryModel::query()->orderBy('id')->get();

    expect($entries->pluck('source')->unique()->all())->toBe(['stretch'])
        ->and($entries->pluck('action')->all())->toBe(['cluster.changed', 'cluster.changed'])
        ->and($entries->pluck('context')->map(fn (mixed $context): array => [$context['change'], $context['target']])->all())
        ->toEqualCanonicalizing([['create_index', 'products'], ['update_aliases', 'catalog']]);
});

it('has keen record nothing while the audit is off', function (): void {
    config()->set('stretch.audit.enabled', false);

    suiteClient(200)->deleteIndex('products');

    expect(AuditEntryModel::query()->count())->toBe(0);
});

it('fires a failed event when a change fails, and lets the exception through', function (): void {
    Event::fake([ClusterChangingFailedActionEvent::class]);

    expect(fn (): array => suiteClient(400)->deleteIndex('products'))->toThrow(StretchException::class);

    Event::assertDispatched(
        ClusterChangingFailedActionEvent::class,
        fn (ClusterChangingFailedActionEvent $event): bool => $event->operation === ClusterOperation::DeleteIndex
            && $event->target === 'products'
            && $event->exception instanceof StretchException,
    );
});

it('announces nothing in an application that does not register it', function (): void {
    $started = 0;
    Event::listen(ActionStartingEvent::class, function () use (&$started): void {
        $started++;
    });
    app()->instance(PackageRegistry::class, new PackageRegistry);

    expect(Suite::announces())->toBeFalse()
        ->and(suiteClient(200)->createIndex('products'))->toBe(['acknowledged' => true])
        ->and($started)->toBe(0);
});

/**
 * Stretch's client over a cluster that answers every request with the status.
 */
function suiteClient(int $status): ElasticsearchClient
{
    $http = new class($status) implements ClientInterface
    {
        public function __construct(private readonly int $status) {}

        public function sendRequest(RequestInterface $request): ResponseInterface
        {
            return new Response($this->status, ['X-Elastic-Product' => 'Elasticsearch', 'Content-Type' => 'application/json'], '{"acknowledged":true}');
        }
    };

    return new ElasticsearchClient(ClientBuilder::create()->setHttpClient($http)->build());
}
