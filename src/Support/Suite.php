<?php

declare(strict_types=1);

namespace RefactorCircus\Stretch\Support;

use Illuminate\Container\Container;
use Illuminate\Contracts\Foundation\Application;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\KeystoneServiceProvider;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Packages\PackageRegistry;

/**
 * Stretch's place among the Refactor Circus packages, when the application has
 * refactor-circus/keystone 4.1 or later. Stretch does not require it: without
 * it there are no action events, and nothing here does anything.
 *
 * Keen audits the action events and Spotlight tracks them, each behind a
 * feature declared here. With Laravel Pennant the flag decides, without it
 * the config switch does.
 */
final class Suite
{
    public const string KEY = 'stretch';

    public static function register(Application $app): void
    {
        if (! self::installed()) {
            return;
        }

        $app->register(KeystoneServiceProvider::class);

        $app->make(PackageRegistry::class)->register(
            Package::make(self::KEY, 'RefactorCircus\Stretch')
                ->label('Stretch')
                ->feature('keen', config: 'audit.enabled', default: true, everyone: true)
                ->feature('spotlight', config: 'spotlight.enabled', default: true),
        );
    }

    /**
     * Whether to fire action events: only in an application Stretch is
     * registered with. Their classes need Keystone, so ask this before naming
     * one.
     */
    public static function announces(): bool
    {
        $container = Container::getInstance();

        return self::installed()
            && $container->bound(PackageRegistry::class)
            && $container->make(PackageRegistry::class)->find(self::KEY) !== null;
    }

    /**
     * Failed events came with Keystone 4.1, as did features.
     */
    private static function installed(): bool
    {
        return interface_exists(ActionFailedEvent::class);
    }
}
