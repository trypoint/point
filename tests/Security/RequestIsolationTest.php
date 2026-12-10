<?php

declare(strict_types=1);

namespace Point\Tests\Security;

use HttpSoft\Message\ServerRequestFactory;
use PHPUnit\Framework\TestCase;
use Point\Factory\AppFactory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class RequestIsolationTest extends TestCase
{
    public function testSequentialRequestsKeepTheirRouteArgumentsAndHeadersSeparate() : void
    {
        $app = AppFactory::create();
        $app->get('/profiles/{person}', static function (
            ServerRequestInterface $request,
            ResponseInterface $response,
            array $args,
        ) : ResponseInterface {
            $response->getBody()->write((string)$args['person']);

            if ($request->hasHeader('X-Request-Label')) {
                return $response->withHeader('X-Request-Label', $request->getHeaderLine('X-Request-Label'));
            }

            return $response;
        });

        $requests = new ServerRequestFactory();
        $first = $app->handle(
            $requests->createServerRequest('GET', '/profiles/alpha')->withHeader('X-Request-Label', 'first'),
        );
        $second = $app->handle($requests->createServerRequest('GET', '/profiles/beta'));

        self::assertSame(200, $first->getStatusCode());
        self::assertSame(200, $second->getStatusCode());
        self::assertSame('alpha', (string)$first->getBody());
        self::assertSame('beta', (string)$second->getBody());
        self::assertSame('first', $first->getHeaderLine('X-Request-Label'));
        self::assertFalse($second->hasHeader('X-Request-Label'));
    }
}
