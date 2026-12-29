<?php

declare(strict_types=1);

namespace Rasuvaeff\Yii3AbTesting\Tests\Support;

use Rasuvaeff\AbTesting\Event\ConversionEvent;
use Rasuvaeff\AbTesting\Event\ExposureEvent;
use Rasuvaeff\AbTesting\Event\RefundEvent;
use Rasuvaeff\AbTesting\Tracking\EventTracker;

final class RecordingTracker implements EventTracker
{
    /** @var list<ExposureEvent> */
    public array $exposures = [];

    /** @var list<ConversionEvent> */
    public array $conversions = [];

    /** @var list<RefundEvent> */
    public array $refunds = [];

    #[\Override]
    public function trackExposure(ExposureEvent $event): ExposureEvent
    {
        return $this->exposures[] = $event;
    }

    #[\Override]
    public function trackConversion(ConversionEvent $event): void
    {
        $this->conversions[] = $event;
    }

    #[\Override]
    public function trackRefund(RefundEvent $event): void
    {
        $this->refunds[] = $event;
    }
}
