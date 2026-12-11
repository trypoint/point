<?php

/**
 * Point Framework (https://point.madalinmariusstan.dev)
 *
 * @license https://github.com/trypoint/point/blob/main/LICENSE (MIT License)
 */

declare(strict_types=1);

namespace Point\Middleware;

use JsonException;
use Point\Exception\HttpBadRequestException;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

use function in_array;
use function json_decode;
use function sprintf;

final class JsonBodyParserMiddleware implements MiddlewareInterface
{
    use BoundedBodyReaderTrait;

    public function __construct(
        private readonly int $jsonFlags = 0,
        private readonly ?int $maxBodyBytes = 1_048_576,
    ) {
        if ($maxBodyBytes !== null) {
            $this->validateBodyLimit($maxBodyBytes);
        }
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler) : ResponseInterface
    {
        $method = $request->getMethod();
        $contentType = $request->getHeaderLine('Content-Type');

        if (! in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return $handler->handle($request);
        }

        if ($this->isJsonMediaType($contentType)) {
            $body = $this->maxBodyBytes === null
                ? (string)$request->getBody()
                : $this->readBoundedBody($request, $this->maxBodyBytes);

            try {
                $parsed = json_decode($body, true, 512, $this->jsonFlags | JSON_THROW_ON_ERROR);
            } catch (JsonException $jsonException) {
                throw new HttpBadRequestException(
                    $request,
                    sprintf('Invalid JSON body: %s', $jsonException->getMessage()),
                    $jsonException
                );
            }

            if (is_array($parsed)) {
                $request = $request->withParsedBody($parsed);
            }
        }

        return $handler->handle($request);
    }

    /**
     * Check whether the content type is JSON or has a +json structured suffix.
     *
     * @param string $contentType
     */
    private function isJsonMediaType(string $contentType) : bool
    {
        $contentType = strtolower(trim(explode(';', $contentType)[0]));

        return $contentType === 'application/json' || str_ends_with($contentType, '+json');
    }
}
