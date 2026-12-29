<?php

declare(strict_types=1);

namespace Rasuvaeff\Yii3AbTesting\Tests;

use Nyholm\Psr7\ServerRequest;
use Psr\Http\Message\ServerRequestInterface;
use Rasuvaeff\AbTesting\AbTesting;
use Rasuvaeff\AbTesting\AssignmentContext;
use Rasuvaeff\AbTesting\AssignmentStore;
use Rasuvaeff\AbTesting\ConfigExperimentProvider;
use Rasuvaeff\AbTesting\ExperimentProvider;
use Rasuvaeff\AbTesting\InMemoryAssignmentStore;
use Rasuvaeff\AbTesting\Tracking\EventTracker;
use Rasuvaeff\AbTesting\Web\AbTestingMiddleware;
use Rasuvaeff\AbTesting\Web\ConsentPolicy;
use Rasuvaeff\AbTesting\Web\ContextProvider;
use Rasuvaeff\AbTesting\Web\Experiments;
use Rasuvaeff\AbTesting\Web\ReceiptCodec;
use Rasuvaeff\AbTesting\Web\UserIdProvider;
use Rasuvaeff\Yii3AbTesting\ServiceFactory;
use Rasuvaeff\Yii3AbTesting\Tests\Support\Page;
use Rasuvaeff\Yii3AbTesting\Tests\Support\RecordingTracker;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Expect;
use Testo\Test;
use Yiisoft\Di\BuildingException;
use Yiisoft\Di\Container;
use Yiisoft\Di\ContainerConfig;
use Yiisoft\Di\NotFoundException;
use Yiisoft\Di\StateResetter;

/**
 * `config/` in a real container, with the bindings the README tells to add. Nothing
 * else looks at these files.
 */
#[Test]
#[Covers(ServiceFactory::class)]
final class ConfigWiringTest
{
    private const array PARAMS = [
        'experiments' => [
            'checkout' => [
                'variants' => ['control' => 50, 'green' => 50],
                'fallbackVariant' => 'control',
                'targeting' => ['type' => 'attribute', 'attribute' => 'device', 'value' => 'phone'],
            ],
        ],
        'dimensions' => ['device'],
        'signingKeys' => ['0123456789abcdef0123456789abcdef'],
    ];

    public function aVisitorKeepsTheVariantAndTheOrderComesBackToIt(): void
    {
        $tracker = new RecordingTracker();
        $container = $this->container(self::PARAMS, [
            EventTracker::class => $tracker,
            ContextProvider::class => new class implements ContextProvider {
                #[\Override]
                public function getContext(ServerRequestInterface $request): AssignmentContext
                {
                    return new AssignmentContext(attributes: ['device' => $request->getHeaderLine('X-Device')]);
                }
            },
        ]);
        $receipts = $container->get(ReceiptCodec::class);
        $signed = '';
        $page = new Page(static function (Experiments $experiments) use ($receipts, &$signed): void {
            $receipt = $experiments->expose($experiments->assign('checkout'))?->receipt();
            Assert::notNull($receipt);
            $signed = $receipts->encode($receipt);
        });
        $middleware = $container->get(AbTestingMiddleware::class);
        $response = $middleware->process(new ServerRequest('GET', '/', ['X-Device' => 'phone']), $page);

        Assert::same(
            array_map(static fn(string $cookie): string => strstr($cookie, '=', before_needle: true), $response->getHeader('Set-Cookie')),
            ['ab_id', 'ab_variants'],
        );

        $receipt = $receipts->decode($signed);
        Assert::notNull($receipt);
        $container->get(AbTesting::class)->convert($receipt, 'purchase', key: 'order-1');

        Assert::same($tracker->exposures[0]->dimensions, ['device' => 'phone']);
        Assert::same($tracker->conversions[0]->exposureEventId, $tracker->exposures[0]->eventId);
        Assert::same($tracker->conversions[0]->variant, $tracker->exposures[0]->variant);
    }

    public function aBoundStoreReplacesTheCookieAndNeedsNoKey(): void
    {
        $store = new InMemoryAssignmentStore();
        $container = $this->container(
            ['signingKeys' => [], 'experiments' => ['checkout' => ['targeting' => null] + self::PARAMS['experiments']['checkout']]] + self::PARAMS,
            [
                AssignmentStore::class => $store,
                UserIdProvider::class => new class implements UserIdProvider {
                    #[\Override]
                    public function getUserId(ServerRequestInterface $request): string
                    {
                        return 'user-7';
                    }
                },
            ],
        );
        $variant = '';
        $response = $container->get(AbTestingMiddleware::class)->process(
            new ServerRequest('GET', '/'),
            new Page(static function (Experiments $experiments) use (&$variant): void {
                $variant = $experiments->assign('checkout')->variant;
            }),
        );

        Assert::same($store->get('checkout', 'user-7')?->variant, $variant);
        Assert::same($response->getHeader('Set-Cookie'), []);
    }

    public function withoutConsentThereIsNoCookie(): void
    {
        $container = $this->container(self::PARAMS, [
            ConsentPolicy::class => new class implements ConsentPolicy {
                #[\Override]
                public function allowsCookies(ServerRequestInterface $request): bool
                {
                    return false;
                }
            },
        ]);
        $response = $container->get(AbTestingMiddleware::class)->process(
            new ServerRequest('GET', '/'),
            new Page(static function (Experiments $experiments): void {
                Assert::null($experiments->assign('checkout')->subjectId);
            }),
        );

        Assert::same($response->getHeader('Set-Cookie'), []);
    }

    public function variantsAreNotKeptWhenToldSo(): void
    {
        $container = $this->container(['keepVariants' => false, 'signingKeys' => []] + self::PARAMS, []);
        $response = $container->get(AbTestingMiddleware::class)->process(
            new ServerRequest('GET', '/'),
            new Page(static function (Experiments $experiments): void {
                $experiments->assign('checkout');
            }),
        );

        Assert::same(\count($response->getHeader('Set-Cookie')), 1);
        Assert::string($response->getHeaderLine('Set-Cookie'))->startsWith('ab_id=');
    }

    /**
     * A console command records refunds and has no use for a signing key.
     */
    public function theFacadeNeedsNoKey(): void
    {
        $container = $this->container(['signingKeys' => []] + self::PARAMS, []);

        Assert::same($container->get(AbTesting::class)->assign('checkout', 'user-1')->variant, 'control');
    }

    public function theMiddlewareAsksForTheKey(): void
    {
        Expect::exception(BuildingException::class)
            ->withMessageContaining('Invalid param "rasuvaeff/yii3-ab-testing.signingKeys": A signing key is required');

        $this->container(['signingKeys' => []] + self::PARAMS, [])->get(AbTestingMiddleware::class);
    }

    public function theCookiesAreTheOnesOfTheParams(): void
    {
        $container = $this->container(
            ['transferOnSignIn' => true, 'cookies' => ['secure' => false, 'subject' => 'visitor', 'variants' => 'tests']] + self::PARAMS,
            [
                ContextProvider::class => new class implements ContextProvider {
                    #[\Override]
                    public function getContext(ServerRequestInterface $request): AssignmentContext
                    {
                        return new AssignmentContext(attributes: ['device' => 'phone']);
                    }
                },
                UserIdProvider::class => new class implements UserIdProvider {
                    #[\Override]
                    public function getUserId(ServerRequestInterface $request): ?string
                    {
                        return $request->getHeaderLine('X-User') ?: null;
                    }
                },
            ],
        );
        $page = new Page(static function (Experiments $experiments): void {
            $experiments->assign('checkout');
        });
        $response = $container->get(AbTestingMiddleware::class)->process(new ServerRequest('GET', '/'), $page);
        [$subject, $variants] = $response->getHeader('Set-Cookie');

        Assert::string($subject)->startsWith('visitor=')->notContains('Secure');
        Assert::string($variants)->startsWith('tests=')->notContains('Secure');

        $cookies = [
            'visitor' => substr((string) strstr($subject, ';', before_needle: true), \strlen('visitor=')),
            'tests' => substr((string) strstr($variants, ';', before_needle: true), \strlen('tests=')),
        ];
        $response = $container->get(AbTestingMiddleware::class)->process(
            (new ServerRequest('GET', '/', ['X-User' => 'user-7']))->withCookieParams($cookies),
            $page,
        );

        // the variant has moved to the user, the id of the guest is not needed any more
        Assert::string($response->getHeader('Set-Cookie')[0])->startsWith('visitor=; Max-Age=0');
    }

    /**
     * Another package binds each of them; a second binding of one key is an error of
     * `yiisoft/config`.
     */
    public function bindsNothingThatHasSeveralImplementations(): void
    {
        $definitions = $this->definitions(self::PARAMS);

        foreach ([ExperimentProvider::class, EventTracker::class, AssignmentStore::class] as $id) {
            Assert::false(\array_key_exists($id, $definitions), $id);
        }

        Expect::exception(NotFoundException::class);
        (new Container(ContainerConfig::create()->withDefinitions($definitions)))->get(ExperimentProvider::class);
    }

    /**
     * Without it an experiment that was switched off goes on until the worker restarts.
     */
    public function aLongRunningWorkerReadsTheExperimentsAgain(): void
    {
        $provider = new class implements ExperimentProvider {
            public int $reads = 0;

            #[\Override]
            public function getExperiments(): array
            {
                ++$this->reads;

                return [];
            }
        };
        $container = $this->container(self::PARAMS, [ExperimentProvider::class => $provider]);
        $abTesting = $container->get(AbTesting::class);
        $abTesting->tryAssign('checkout', 'user-1');
        $abTesting->tryAssign('checkout', 'user-1');
        Assert::same($provider->reads, 1);

        $container->get(StateResetter::class)->reset();
        $abTesting->tryAssign('checkout', 'user-1');

        Assert::same($provider->reads, 2);
    }

    /**
     * @param array<string, mixed> $params
     * @param array<class-string, mixed> $bindings of the application
     */
    private function container(array $params, array $bindings): Container
    {
        return new Container(ContainerConfig::create()->withDefinitions([
            ...$this->definitions($params),
            // the recipe of the README
            ExperimentProvider::class => ConfigExperimentProvider::class,
            ...$bindings,
        ]));
    }

    /**
     * @param array<string, mixed> $own
     *
     * @return array<string, mixed>
     */
    private function definitions(array $own): array
    {
        $params = require __DIR__ . '/../config/params.php';
        $params['rasuvaeff/yii3-ab-testing'] = array_replace_recursive($params['rasuvaeff/yii3-ab-testing'], $own);

        return (static fn(array $params): array => require __DIR__ . '/../config/di.php')($params);
    }
}
