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
use Rasuvaeff\AbTesting\Web\ValueSigner;
use Rasuvaeff\Yii3AbTesting\ServiceFactory;
use Rasuvaeff\Yii3AbTesting\Tests\Support\Page;
use Rasuvaeff\Yii3AbTesting\Tests\Support\RecordingTracker;
use Rasuvaeff\Yii3AbTesting\Tests\Support\SignedInUser;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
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
        'signingKey' => '0123456789abcdef0123456789abcdef',
    ];

    private const array WITHOUT_TARGETING = [
        'experiments' => ['checkout' => ['variants' => ['control' => 50, 'green' => 50], 'fallbackVariant' => 'control']],
        'signingKey' => '0123456789abcdef0123456789abcdef',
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

    /**
     * The other line of the README recipe: events into the log.
     */
    public function eventsGoToTheLoggerOfTheApplication(): void
    {
        $logger = new \Yiisoft\Test\Support\Log\SimpleLogger();
        $abTesting = $this->container(self::WITHOUT_TARGETING, [
            EventTracker::class => \Rasuvaeff\AbTesting\Tracking\LoggerTracker::class,
            \Psr\Log\LoggerInterface::class => $logger,
        ])->get(AbTesting::class);
        $abTesting->expose($abTesting->assign('checkout', 'user-1'));

        Assert::same(array_column($logger->getMessages(), 'message'), ['ab.exposure.v1']);
    }

    public function aBoundStoreReplacesTheCookieWithTheVariants(): void
    {
        $store = new InMemoryAssignmentStore();
        $container = $this->container(self::WITHOUT_TARGETING, [AssignmentStore::class => $store]);
        $subject = $variant = '';
        $response = $container->get(AbTestingMiddleware::class)->process(
            new ServerRequest('GET', '/'),
            new Page(static function (Experiments $experiments) use (&$subject, &$variant): void {
                $assignment = $experiments->assign('checkout');
                $subject = (string) $assignment->subjectId;
                $variant = $assignment->variant;
            }),
        );

        Assert::same($store->get('checkout', $subject)?->variant, $variant);
        Assert::same(\count($response->getHeader('Set-Cookie')), 1);
        Assert::string($response->getHeaderLine('Set-Cookie'))->startsWith('ab_id=');
    }

    /**
     * The guest's variant goes to the user in the bound store and stays theirs: a page
     * seen as a guest between two sign-ins changes nothing.
     */
    public function aVisitorWhoSignsInKeepsTheVariantInTheBoundStore(): void
    {
        $store = new InMemoryAssignmentStore();
        $middleware = $this->container(
            ['transferOnSignIn' => true] + self::WITHOUT_TARGETING,
            [AssignmentStore::class => $store, UserIdProvider::class => new SignedInUser()],
        )->get(AbTestingMiddleware::class);
        $variants = [];
        $page = new Page(static function (Experiments $experiments) use (&$variants): void {
            $variants[] = $experiments->assign('checkout')->variant;
        });
        $visit = static function (array $headers, array $cookies) use ($middleware, $page): array {
            $response = $middleware->process((new ServerRequest('GET', '/', $headers))->withCookieParams($cookies), $page);

            return $response->getHeader('Set-Cookie');
        };
        $user = ['X-User' => 'user-7'];

        $guest = $visit([], []);
        $signedIn = $visit($user, ['ab_id' => self::value($guest[0])]);

        Assert::same($variants[1], $variants[0]);
        Assert::same(\count($signedIn), 1);
        Assert::string($signedIn[0])->startsWith('ab_id=; Max-Age=0');

        // guests until one is drawn the other variant, each followed by a sign-in
        do {
            $next = $visit([], []);
            $last = \count($variants) - 1;
            $visit($user, ['ab_id' => self::value($next[0])]);

            Assert::same($variants[$last + 1], $variants[0]);
        } while ($variants[$last] === $variants[0]);

        Assert::same($store->get('checkout', 'user-7')?->variant, $variants[0]);
    }

    public function transferOnSignInNeedsABoundStore(): void
    {
        Expect::exception(BuildingException::class)->withMessageContaining(
            'Param "rasuvaeff/yii3-ab-testing.transferOnSignIn" needs a store shared by all requests',
        );

        $this->container(['transferOnSignIn' => true] + self::PARAMS, [UserIdProvider::class => new SignedInUser()])
            ->get(AbTestingMiddleware::class);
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
        $container = $this->container(['keepVariants' => false] + self::PARAMS, []);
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
        $container = $this->container(['signingKey' => null] + self::PARAMS, []);

        Assert::same($container->get(AbTesting::class)->assign('checkout', 'user-1')->variant, 'control');
    }

    /**
     * The id of a visitor is signed, so a bound store does not make the key optional.
     */
    #[DataProvider('storeProvider')]
    public function theMiddlewareAsksForTheKey(array $bindings): void
    {
        Expect::exception(BuildingException::class)
            ->withMessageContaining('Invalid param "rasuvaeff/yii3-ab-testing.signingKey": A signing key is required');

        $this->container(['signingKey' => null] + self::PARAMS, $bindings)->get(AbTestingMiddleware::class);
    }

    public static function storeProvider(): iterable
    {
        yield 'variants in a cookie' => [[]];
        yield 'variants in a bound store' => [[AssignmentStore::class => new InMemoryAssignmentStore()]];
    }

    /**
     * Whoever has the previous key in a cookie stays the same visitor while the key
     * is being changed.
     */
    public function aVisitorSignedWithThePreviousKeyIsStillKnown(): void
    {
        $key = 'new-key-new-key-new-key-new-key-';
        $subjects = [];
        $page = new Page(static function (Experiments $experiments) use (&$subjects): void {
            $subjects[] = $experiments->subjectId();
        });
        $before = $this->container(self::PARAMS, [])->get(AbTestingMiddleware::class);
        $during = $this->container(
            ['signingKey' => $key, 'previousSigningKeys' => [self::PARAMS['signingKey']]] + self::PARAMS,
            [],
        )->get(AbTestingMiddleware::class);
        $after = $this->container(['signingKey' => $key] + self::PARAMS, [])->get(AbTestingMiddleware::class);

        $cookies = ['ab_id' => self::value($before->process(new ServerRequest('GET', '/'), $page)->getHeaderLine('Set-Cookie'))];
        $request = (new ServerRequest('GET', '/'))->withCookieParams($cookies);

        Assert::same($during->process($request, $page)->getHeader('Set-Cookie'), []);
        Assert::same($subjects[1], $subjects[0]);

        Assert::string($after->process($request, $page)->getHeaderLine('Set-Cookie'))->startsWith('ab_id=');
        Assert::notSame($subjects[2], $subjects[0]);
    }

    public function theCookiesAreTheOnesOfTheParams(): void
    {
        $container = $this->container(
            ['cookies' => ['secure' => false, 'subject' => 'visitor', 'variants' => 'tests']] + self::WITHOUT_TARGETING,
            [],
        );
        $response = $container->get(AbTestingMiddleware::class)->process(
            new ServerRequest('GET', '/'),
            new Page(static function (Experiments $experiments): void {
                $experiments->assign('checkout');
            }),
        );
        [$subject, $variants] = $response->getHeader('Set-Cookie');

        Assert::string($subject)->startsWith('visitor=')->notContains('Secure');
        Assert::string($variants)->startsWith('tests=')->notContains('Secure');

        // both are signed with the key of the params, each for its own name
        $signer = new ValueSigner([self::PARAMS['signingKey']]);

        Assert::notNull($signer->verify('ab-testing.subject.v1:visitor', self::value($subject)));
        Assert::notNull($signer->verify('ab-testing.assignments.v1:tests', self::value($variants)));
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
     * The value of a cookie out of its `Set-Cookie` header.
     */
    private static function value(string $header): string
    {
        return substr((string) strstr($header, ';', before_needle: true), \strlen((string) strstr($header, '=', before_needle: true)) + 1);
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
