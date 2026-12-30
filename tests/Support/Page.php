<?php

declare(strict_types=1);

namespace Rasuvaeff\Yii3AbTesting\Tests\Support;

use Closure;
use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Rasuvaeff\AbTesting\Web\Experiments;

final readonly class Page implements RequestHandlerInterface
{
    /**
     * @param Closure(Experiments): void $render
     */
    public function __construct(private Closure $render) {}

    #[\Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        ($this->render)(Experiments::of($request));

        return new Response();
    }
}
