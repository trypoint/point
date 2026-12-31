<?php

/**
 * Point Framework (https://point.madalinmariusstan.dev)
 *
 * @license https://github.com/trypoint/point/blob/main/LICENSE (MIT License)
 */

declare(strict_types=1);

namespace Point\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class ContentLengthMiddleware implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler) : ResponseInterface
    {
        $response = $handler->handle($request);

        $status = $response->getStatusCode();
        if ($status < 200 || $status === 204 || ($request->getMethod() === 'CONNECT' && $status < 300)) {
            return $response->withoutHeader('Content-Length')->withoutHeader('Transfer-Encoding');
        }

        if ($response->hasHeader('Transfer-Encoding')) {
            return $response->withoutHeader('Content-Length');
        }

        if ($status === 304 || $response->hasHeader('Content-Length')) {
            return $response;
        }

        // An empty HEAD body does not establish the length of the GET representation.
        $size = $response->getBody()->getSize();
        if ($size !== null && ($size > 0 || $request->getMethod() !== 'HEAD')) {
            $response = $response->withHeader('Content-Length', (string)$size);
        }

        return $response;
    }
}
