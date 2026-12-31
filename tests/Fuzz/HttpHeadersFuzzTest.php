<?php

declare(strict_types=1);

namespace Point\Tests\Fuzz;

use Point\Factory\AppFactory;
use Point\Middleware\ContentLengthMiddleware;

final class HttpHeadersFuzzTest extends GenerativeTestCase
{
    protected function checkCase() : void
    {
        $method = $this->pick(['GET', 'HEAD', 'CONNECT']);
        $status = $this->pick([103, 200, 201, 204, 205, 304, 407]);
        $size = $status === 205 ? 0 : $this->random->getInt(1, 128);
        $chunked = $this->pick([true, false]);
        $explicit = $this->pick([true, false]);
        $response = $this->responses->createResponse($status);
        if ($explicit) {
            $response = $response->withHeader('content-length', (string)$size);
        }
        if ($chunked) {
            $response = $response->withHeader('Transfer-Encoding', 'chunked');
        }
        $render = ! in_array($status, [103, 204, 205, 304], true) && $method !== 'CONNECT';
        if ($render) {
            $response->getBody()->write(str_repeat('x', $size));
        }
        $app = AppFactory::create();
        $app->add(new ContentLengthMiddleware());
        $app->add(static fn($request, $handler) => $response);
        $result = $app->handle($this->requests->createServerRequest($method, '/'));
        self::assertSame($status, $result->getStatusCode());
        $forbidden = in_array($status, [103, 204], true) || ($method === 'CONNECT' && in_array($status, [200, 201, 205], true));
        self::assertSame($chunked && ! $forbidden, $result->hasHeader('Transfer-Encoding'));
        $length = $explicit || $render ? (string)$size : ($status === 304 || $method === 'HEAD' ? '' : '0');
        self::assertSame($forbidden || $chunked ? '' : $length, $result->getHeaderLine('Content-Length'));

        $preferred = $this->pick(['application/json', 'text/html']);
        $other = $preferred === 'text/html' ? 'application/json' : 'text/html';
        $accept = $other . ';q=0.' . $this->random->getInt(0, 9) . ', ' . $preferred;
        $missing = $this->requests->createServerRequest('GET', '/missing')->withHeader('Accept', $accept);
        $error = AppFactory::create()->handle($missing);
        self::assertSame(404, $error->getStatusCode());
        self::assertStringStartsWith($preferred, $error->getHeaderLine('Content-Type'));
    }
}
