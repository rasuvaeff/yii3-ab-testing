<?php

declare(strict_types=1);

namespace Rasuvaeff\Yii3AbTesting\Tests;

use ArrayObject;
use DateTimeImmutable;
use LogicException;
use Psr\Clock\ClockInterface;
use Rasuvaeff\AbTesting\AbTesting;
use Rasuvaeff\AbTesting\AssignmentContext;
use Rasuvaeff\AbTesting\AssignmentStore;
use Rasuvaeff\AbTesting\ConfigExperimentProvider;
use Rasuvaeff\AbTesting\Event\AssignmentReceipt;
use Rasuvaeff\AbTesting\Event\EventIdGenerator;
use Rasuvaeff\AbTesting\ExperimentProvider;
use Rasuvaeff\AbTesting\InMemoryAssignmentStore;
use Rasuvaeff\AbTesting\StoredAssignment;
use Rasuvaeff\AbTesting\Targeting\RuleParser;
use Rasuvaeff\AbTesting\Tracking\EventTracker;
use Rasuvaeff\AbTesting\TransferableAssignmentStore;
use Rasuvaeff\AbTesting\Web\ReceiptCodec;
use Rasuvaeff\AbTesting\Web\UserIdProvider;
use Rasuvaeff\AbTesting\Web\ValueSigner;
use Rasuvaeff\Yii3AbTesting\ServiceFactory;
use Rasuvaeff\Yii3AbTesting\Settings;
use Rasuvaeff\Yii3AbTesting\Tests\Support\EveryRule;
use Rasuvaeff\Yii3AbTesting\Tests\Support\RecordingTracker;
use Rasuvaeff\Yii3AbTesting\Tests\Support\SignedInUser;
use RuntimeException;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Test;
use Yiisoft\Test\Support\Clock\StaticClock;
use Yiisoft\Test\Support\Container\SimpleContainer;

#[Test]
#[Covers(ServiceFactory::class)]
final class ServiceFactoryTest
{
    private const array EXPERIMENTS = [
        'checkout' => ['variants' => ['control' => 0, 'green' => 1], 'fallbackVariant' => 'control'],
    ];

    public function usesWhatTheApplicationHasBound(): void
    {
        $tracker = new RecordingTracker();
        $store = new InMemoryAssignmentStore();
        $abTesting = $this->factory(
            [
                ExperimentProvider::class => new ConfigExperimentProvider(self::EXPERIMENTS),
                EventTracker::class => $tracker,
                AssignmentStore::class => $store,
                ClockInterface::class => new StaticClock(new DateTimeImmutable('2026-12-29 12:00:00 UTC')),
                EventIdGenerator::class => new class implements EventIdGenerator {
                    #[\Override]
                    public function generate(): string
                    {
                        return 'event-1';
                    }
                },
            ],
            ['dimensions' => ['country']],
        )->abTesting();
        $context = new AssignmentContext(attributes: ['country' => 'DE', 'email' => 'a@example.com']);
        $event = $abTesting->expose($abTesting->assign('checkout', 'user-1', $context));

        Assert::same($tracker->exposures, [$event]);
        Assert::same($event?->eventId, 'event-1');
        Assert::same($event->occurredAt->format('c'), '2026-12-29T12:00:00+00:00');
        Assert::same($event->dimensions, ['country' => 'DE']);
        Assert::same($abTesting->store(), $store);
        Assert::same($store->get('checkout', 'user-1')?->variant, 'green');
    }

    public function whatIsNotBoundIsLeftOut(): void
    {
        $abTesting = $this->factory([ExperimentProvider::class => new ConfigExperimentProvider(self::EXPERIMENTS)])->abTesting();

        Assert::null($abTesting->store());
        Assert::same($abTesting->assign('checkout', 'user-1')->variant, 'green');
    }

    public function saysWhatToBindForExperiments(): void
    {
        Expect::exception(LogicException::class)->withMessage(
            ExperimentProvider::class . ' is not bound: bind it to ' . \Rasuvaeff\AbTesting\ConfigExperimentProvider::class . ' '
            . 'to take the experiments from the params, or install rasuvaeff/yii3-ab-testing-db',
        );

        $this->factory([])->abTesting();
    }

    /**
     * Events that go nowhere without a word would cost a whole test.
     */
    public function aTrackerThatCannotBeCreatedIsAnError(): void
    {
        $container = new SimpleContainer(
            [ExperimentProvider::class => new ConfigExperimentProvider(self::EXPERIMENTS)],
            static fn(string $id): never => throw new RuntimeException('No database'),
            static fn(string $id): bool => $id === EventTracker::class,
        );
        Expect::exception(RuntimeException::class)->withMessage('No database');

        (new ServiceFactory($container, new Settings([])))->abTesting();
    }

    public function aWrongServiceIsNamed(): void
    {
        Expect::exception(LogicException::class)
            ->withMessage(EventTracker::class . ' is bound to ArrayObject');

        $this->factory([
            ExperimentProvider::class => new ConfigExperimentProvider(self::EXPERIMENTS),
            EventTracker::class => new ArrayObject(),
        ])->abTesting();
    }

    public function noStoreIsUsedWhenVariantsAreNotKept(): void
    {
        Assert::null($this->factory(
            [
                ExperimentProvider::class => new ConfigExperimentProvider(self::EXPERIMENTS),
                AssignmentStore::class => new InMemoryAssignmentStore(),
            ],
            ['keepVariants' => false],
        )->abTesting()->store());
    }

    public function takesExperimentsAndTheirOwnRulesFromTheParams(): void
    {
        $experiments = $this->factory(
            [RuleParser::class => new RuleParser(new EveryRule())],
            ['experiments' => ['checkout' => [...self::EXPERIMENTS['checkout'], 'targeting' => ['type' => 'every']]]],
        )->configExperimentProvider()->getExperiments();

        Assert::same($experiments[0]->targeting?->toArray(), ['type' => 'every']);
        Assert::same(
            \count($this->factory([], ['experiments' => self::EXPERIMENTS])->configExperimentProvider()->getExperiments()),
            1,
        );
    }

    public function theReceiptHasTheAgeOfTheParams(): void
    {
        $codec = fn(string $now): ReceiptCodec => $this->factory(
            [
                ValueSigner::class => new ValueSigner([str_repeat('k', 32)]),
                ClockInterface::class => new StaticClock(new DateTimeImmutable($now)),
            ],
            ['receiptMaxAge' => 60],
        )->receiptCodec();
        $abTesting = new AbTesting(
            experiments: new ConfigExperimentProvider(self::EXPERIMENTS),
            tracker: new RecordingTracker(),
            clock: new StaticClock(new DateTimeImmutable('2026-12-29 12:00:00 UTC')),
        );
        $receipt = $abTesting->expose($abTesting->assign('checkout', 'user-1'))?->receipt();
        Assert::instanceOf($receipt, AssignmentReceipt::class);
        $signed = $codec('2026-12-29 12:00:00 UTC')->encode($receipt);

        Assert::equals($codec('2026-12-29 12:00:59 UTC')->decode($signed), $receipt);
        Assert::null($codec('2026-12-29 12:01:01 UTC')->decode($signed));
    }

    public function theSignerHasTheKeysOfTheParams(): void
    {
        $key = str_repeat('k', 32);
        $signed = (new ValueSigner([$key]))->sign('test', 'document');

        Assert::same($this->factory([], ['signingKey' => $key])->valueSigner()->verify('test', $signed), 'document');
    }

    /**
     * Without a bound store the variants are in a cookie, and a cookie has room for
     * one subject: what it handed to a user would be gone with the next page seen as
     * a guest.
     */
    #[DataProvider('noSharedStoreProvider')]
    public function transferOnSignInNamesTheParamWithoutASharedStore(?AssignmentStore $store, array $params): void
    {
        Expect::exception(LogicException::class)->withMessage(
            'Param "rasuvaeff/yii3-ab-testing.transferOnSignIn" needs a store shared by all requests: '
            . 'bind ' . AssignmentStore::class . ' to a ' . TransferableAssignmentStore::class . ', '
            . 'such as DbAssignmentStore of rasuvaeff/yii3-ab-testing-db, and leave "keepVariants" on',
        );

        $services = [
            ExperimentProvider::class => new ConfigExperimentProvider(self::EXPERIMENTS),
            UserIdProvider::class => new SignedInUser(),
            ...($store instanceof AssignmentStore ? [AssignmentStore::class => $store] : []),
        ];
        $settings = ['transferOnSignIn' => true, 'signingKey' => str_repeat('k', 32)] + $params;
        $services[AbTesting::class] = $this->factory($services, $settings)->abTesting();
        $services[ValueSigner::class] = $this->factory($services, $settings)->valueSigner();

        $this->factory($services, $settings)->middleware();
    }

    public static function noSharedStoreProvider(): iterable
    {
        yield 'no store' => [null, []];
        yield 'a store that is not used' => [new InMemoryAssignmentStore(), ['keepVariants' => false]];
        yield 'a store that cannot transfer' => [
            new class implements AssignmentStore {
                #[\Override]
                public function get(string $experiment, string $subjectId): ?StoredAssignment
                {
                    return null;
                }

                #[\Override]
                public function put(string $experiment, string $subjectId, StoredAssignment $assignment): void {}
            },
            [],
        ];
    }

    /**
     * @param array<string, object> $services
     * @param array<string, mixed> $params
     */
    private function factory(array $services, array $params = []): ServiceFactory
    {
        return new ServiceFactory(new SimpleContainer($services), new Settings($params));
    }
}
