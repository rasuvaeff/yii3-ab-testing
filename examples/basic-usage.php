<?php

declare(strict_types=1);

/**
 * A visitor opens a page, gets a variant and buys: the wiring of config/ in a container,
 * with what an application adds to it. Run: php examples/basic-usage.php
 */

use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Rasuvaeff\AbTesting\AbTesting;
use Rasuvaeff\AbTesting\AssignmentContext;
use Rasuvaeff\AbTesting\ConfigExperimentProvider;
use Rasuvaeff\AbTesting\Event\ConversionEvent;
use Rasuvaeff\AbTesting\Event\ExposureEvent;
use Rasuvaeff\AbTesting\Event\RefundEvent;
use Rasuvaeff\AbTesting\ExperimentProvider;
use Rasuvaeff\AbTesting\Tracking\EventTracker;
use Rasuvaeff\AbTesting\Web\AbTestingMiddleware;
use Rasuvaeff\AbTesting\Web\ContextProvider;
use Rasuvaeff\AbTesting\Web\Experiments;
use Rasuvaeff\AbTesting\Web\ReceiptCodec;
use Yiisoft\Di\Container;
use Yiisoft\Di\ContainerConfig;

require __DIR__ . '/../vendor/autoload.php';

// config/common/params.php of the application
$params = require __DIR__ . '/../config/params.php';
$params['rasuvaeff/yii3-ab-testing'] = array_replace_recursive($params['rasuvaeff/yii3-ab-testing'], [
    'experiments' => [
        'checkout' => [
            'variants' => ['control' => 50, 'green' => 50],
            'fallbackVariant' => 'control',
            'targeting' => ['type' => 'attribute', 'attribute' => 'device', 'value' => 'phone'],
        ],
    ],
    'dimensions' => ['device'],
    'signingKeys' => ['0123456789abcdef0123456789abcdef'], // from the environment in an application
]);

// config/common/di/ab-testing.php of the application
$application = [
    ExperimentProvider::class => ConfigExperimentProvider::class,
    ContextProvider::class => new class implements ContextProvider {
        #[\Override]
        public function getContext(ServerRequestInterface $request): AssignmentContext
        {
            $isPhone = str_contains($request->getHeaderLine('User-Agent'), 'Mobile');

            return new AssignmentContext(attributes: ['device' => $isPhone ? 'phone' : 'desktop']);
        }
    },
    EventTracker::class => new class implements EventTracker {
        #[\Override]
        public function trackExposure(ExposureEvent $event): ExposureEvent
        {
            printf("  exposure    %s %s %s\n", $event->experiment, $event->variant, json_encode($event->dimensions));

            return $event;
        }

        #[\Override]
        public function trackConversion(ConversionEvent $event): void
        {
            printf("  conversion  %s %s %s\n", $event->experiment, $event->variant, $event->goal);
        }

        #[\Override]
        public function trackRefund(RefundEvent $event): void
        {
            echo "  refund\n";
        }
    },
];

$container = new Container(ContainerConfig::create()->withDefinitions([
    ...require __DIR__ . '/../config/di.php',
    ...$application,
]));

$page = new class ($container->get(ReceiptCodec::class)) implements RequestHandlerInterface {
    public function __construct(private readonly ReceiptCodec $receipts) {}

    #[\Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $experiments = Experiments::of($request);
        $assignment = $experiments->assign('checkout');
        $exposure = $experiments->expose($assignment);
        printf("  page        %s (%s)\n", $assignment->variant, $assignment->reason->value);

        return new Response(200, ['X-Receipt' => $exposure === null ? '' : $this->receipts->encode($exposure->receipt())]);
    }
};
$middleware = $container->get(AbTestingMiddleware::class);

echo "Desktop: outside the targeting, recorded as such and not counted by the report\n";
$middleware->process(new ServerRequest('GET', '/', ['User-Agent' => 'Desktop']), $page);

echo "Phone: takes part\n";
$response = $middleware->process(new ServerRequest('GET', '/', ['User-Agent' => 'Mobile']), $page);

echo "The order arrives later, without the browser\n";
$receipt = $container->get(ReceiptCodec::class)->decode($response->getHeaderLine('X-Receipt'));

if ($receipt !== null) {
    $container->get(AbTesting::class)->convert($receipt, 'purchase', key: 'order-1');
}
