<?php

declare(strict_types=1);

use Psr\Container\ContainerInterface;
use Rasuvaeff\AbTesting\AbTesting;
use Rasuvaeff\AbTesting\ConfigExperimentProvider;
use Rasuvaeff\AbTesting\Web\AbTestingMiddleware;
use Rasuvaeff\AbTesting\Web\ReceiptCodec;
use Rasuvaeff\AbTesting\Web\ValueSigner;
use Rasuvaeff\Yii3AbTesting\ServiceFactory;
use Rasuvaeff\Yii3AbTesting\Settings;

/** @var array $params */

$services = static fn (ContainerInterface $container): ServiceFactory => new ServiceFactory(
    container: $container,
    settings: new Settings($params['rasuvaeff/yii3-ab-testing'] ?? []),
);

// ExperimentProvider, EventTracker and AssignmentStore are not bound here: each has
// several implementations, and two packages must not bind one key.
return [
    AbTesting::class => [
        'definition' => static fn (ContainerInterface $container): AbTesting => $services($container)->abTesting(),
        // a console worker has no middleware to read the experiments again
        'reset' => function (): void {
            /** @var AbTesting $this */
            $this->experiments()->reset();
        },
    ],
    AbTestingMiddleware::class => static fn (ContainerInterface $container): AbTestingMiddleware => $services($container)->middleware(),
    ConfigExperimentProvider::class => static fn (ContainerInterface $container): ConfigExperimentProvider => $services($container)->configExperimentProvider(),
    ReceiptCodec::class => static fn (ContainerInterface $container): ReceiptCodec => $services($container)->receiptCodec(),
    ValueSigner::class => static fn (ContainerInterface $container): ValueSigner => $services($container)->valueSigner(),
];
