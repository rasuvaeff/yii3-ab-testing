<?php

declare(strict_types=1);

namespace Rasuvaeff\Yii3AbTesting\Tests\Support;

use Psr\Http\Message\ServerRequestInterface;
use Rasuvaeff\AbTesting\Web\UserIdProvider;

/**
 * The user named by the `X-User` header, a guest without it.
 */
final readonly class SignedInUser implements UserIdProvider
{
    #[\Override]
    public function getUserId(ServerRequestInterface $request): ?string
    {
        return $request->hasHeader('X-User') ? $request->getHeaderLine('X-User') : null;
    }
}
