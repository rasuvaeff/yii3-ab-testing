<?php

declare(strict_types=1);

namespace Rasuvaeff\Yii3AbTesting;

use LogicException;
use Psr\Clock\ClockInterface;
use Psr\Container\ContainerInterface;
use Rasuvaeff\AbTesting\AbTesting;
use Rasuvaeff\AbTesting\AssignmentStore;
use Rasuvaeff\AbTesting\ConfigExperimentProvider;
use Rasuvaeff\AbTesting\Event\EventIdGenerator;
use Rasuvaeff\AbTesting\ExperimentProvider;
use Rasuvaeff\AbTesting\Targeting\RuleParser;
use Rasuvaeff\AbTesting\Tracking\EventTracker;
use Rasuvaeff\AbTesting\TransferableAssignmentStore;
use Rasuvaeff\AbTesting\Web\AbTestingMiddleware;
use Rasuvaeff\AbTesting\Web\AssignmentCookie;
use Rasuvaeff\AbTesting\Web\ConsentPolicy;
use Rasuvaeff\AbTesting\Web\ContextProvider;
use Rasuvaeff\AbTesting\Web\ReceiptCodec;
use Rasuvaeff\AbTesting\Web\UserIdProvider;
use Rasuvaeff\AbTesting\Web\ValueSigner;

/**
 * Builds the services of `config/di.php` from the params and from what the
 * application has bound. What is not bound is left out; what is bound and cannot
 * be created is an error, never a silent default.
 *
 * @internal
 */
final readonly class ServiceFactory
{
    public function __construct(
        private ContainerInterface $container,
        private Settings $settings,
    ) {}

    public function abTesting(): AbTesting
    {
        return new AbTesting(
            experiments: $this->find(ExperimentProvider::class) ?? throw new LogicException(sprintf(
                '%s is not bound: bind it to %s to take the experiments from the params, or install rasuvaeff/yii3-ab-testing-db',
                ExperimentProvider::class,
                ConfigExperimentProvider::class,
            )),
            tracker: $this->find(EventTracker::class),
            store: $this->settings->keepVariants() ? $this->find(AssignmentStore::class) : null,
            dimensions: $this->settings->dimensions(),
            clock: $this->find(ClockInterface::class),
            eventIds: $this->find(EventIdGenerator::class),
        );
    }

    public function middleware(): AbTestingMiddleware
    {
        $abTesting = $this->get(AbTesting::class);
        $store = $abTesting->store();
        $transferOnSignIn = $this->settings->transferOnSignIn();

        // the cookie that is used when no store is bound has room for one subject:
        // it cannot keep the variants of a user
        if ($transferOnSignIn && !$store instanceof TransferableAssignmentStore) {
            throw new LogicException(sprintf(
                'Param "rasuvaeff/yii3-ab-testing.transferOnSignIn" needs a store shared by all requests: bind %s to a %s, '
                . 'such as DbAssignmentStore of rasuvaeff/yii3-ab-testing-db, and leave "keepVariants" on',
                AssignmentStore::class,
                TransferableAssignmentStore::class,
            ));
        }

        $signer = $this->get(ValueSigner::class);

        return new AbTestingMiddleware(
            abTesting: $abTesting,
            signer: $signer,
            assignmentCookie: $this->settings->keepVariants() && !$store instanceof AssignmentStore
                ? new AssignmentCookie($signer, $this->settings->variantsCookieName())
                : null,
            cookies: $this->settings->cookies(),
            context: $this->find(ContextProvider::class),
            userId: $this->find(UserIdProvider::class),
            consent: $this->find(ConsentPolicy::class),
            transferOnSignIn: $transferOnSignIn,
            subjectCookieName: $this->settings->subjectCookieName(),
        );
    }

    public function configExperimentProvider(): ConfigExperimentProvider
    {
        return new ConfigExperimentProvider($this->settings->experiments(), $this->find(RuleParser::class));
    }

    public function receiptCodec(): ReceiptCodec
    {
        return new ReceiptCodec(
            signer: $this->get(ValueSigner::class),
            maxAge: $this->settings->receiptMaxAge(),
            clock: $this->find(ClockInterface::class),
        );
    }

    public function valueSigner(): ValueSigner
    {
        return $this->settings->signer();
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T|null
     */
    private function find(string $id): ?object
    {
        return $this->container->has($id) ? $this->get($id) : null;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function get(string $id): object
    {
        return self::expect($id, $this->container->get($id));
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private static function expect(string $id, mixed $service): object
    {
        return $service instanceof $id
            ? $service
            : throw new LogicException(sprintf('%s is bound to %s', $id, get_debug_type($service)));
    }
}
