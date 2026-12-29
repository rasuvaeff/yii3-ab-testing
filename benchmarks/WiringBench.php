<?php

declare(strict_types=1);

namespace Rasuvaeff\Yii3AbTesting\Benchmarks;

use Rasuvaeff\AbTesting\ConfigExperimentProvider;
use Rasuvaeff\AbTesting\ExperimentProvider;
use Rasuvaeff\Yii3AbTesting\ServiceFactory;
use Rasuvaeff\Yii3AbTesting\Settings;
use Testo\Bench;
use Yiisoft\Test\Support\Container\SimpleContainer;

/**
 * What reading the params costs once per request in PHP-FPM, next to building the facade.
 */
final class WiringBench
{
    #[Bench(callables: ['with the facade' => [self::class, 'facade']], calls: 1_000, iterations: 10)]
    public static function settings(): bool
    {
        return self::settingsOf()->keepVariants();
    }

    public static function facade(): bool
    {
        return self::factory()->abTesting()->experiments()->has('checkout');
    }

    private static function factory(): ServiceFactory
    {
        static $container = null;

        return new ServiceFactory(
            $container ??= new SimpleContainer([
                ExperimentProvider::class => new ConfigExperimentProvider(self::settingsOf()->experiments()),
            ]),
            self::settingsOf(),
        );
    }

    private static function settingsOf(): Settings
    {
        return new Settings([
            'experiments' => [
                'checkout' => ['variants' => ['control' => 50, 'green' => 50], 'fallbackVariant' => 'control'],
            ],
            'signingKeys' => ['0123456789abcdef0123456789abcdef'],
        ]);
    }
}
