<?php

declare(strict_types=1);

namespace Rasuvaeff\Yii3AbTesting\Tests\Support;

use Closure;
use Rasuvaeff\AbTesting\AssignmentContext;
use Rasuvaeff\AbTesting\Targeting\RuleDecoder;
use Rasuvaeff\AbTesting\Targeting\TargetingRule;

/**
 * A rule of the application: everyone takes part.
 */
final readonly class EveryRule implements RuleDecoder, TargetingRule
{
    #[\Override]
    public function type(): string
    {
        return 'every';
    }

    #[\Override]
    public function decode(array $record, Closure $parse): TargetingRule
    {
        return $this;
    }

    #[\Override]
    public function matches(AssignmentContext $context, ?string $subjectId): bool
    {
        return true;
    }

    #[\Override]
    public function toArray(): array
    {
        return ['type' => 'every'];
    }
}
