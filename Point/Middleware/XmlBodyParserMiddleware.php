<?php

/**
 * Point Framework (https://point.madalinmariusstan.dev)
 *
 * @license https://github.com/trypoint/point/blob/main/LICENSE (MIT License)
 */

declare(strict_types=1);

namespace Point\Middleware;

use Point\Exception\HttpBadRequestException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class XmlBodyParserMiddleware implements MiddlewareInterface
{
    use BoundedBodyReaderTrait;

    public function __construct(private readonly ?int $maxBodyBytes = 1_048_576)
    {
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

        if ($this->isXmlMediaType($contentType)) {
            $body = $this->maxBodyBytes === null
                ? (string)$request->getBody()
                : $this->readBoundedBody($request, $this->maxBodyBytes);

            $options = LIBXML_NONET;

            // PHP 8.4+ provides explicit XXE hardening flag.
            if (defined('LIBXML_NO_XXE')) {
                $options |= LIBXML_NO_XXE;
            }

            $backup = libxml_use_internal_errors(true);
            try {
                $xml = simplexml_load_string($body, 'SimpleXMLElement', $options);
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($backup);
            }

            if ($xml === false) {
                throw new HttpBadRequestException($request, 'Invalid XML body');
            }

            $request = $request->withParsedBody($xml);
        }

        return $handler->handle($request);
    }

    private function isXmlMediaType(string $contentType) : bool
    {
        $contentType = strtolower(trim(explode(';', $contentType)[0]));

        return $contentType === 'application/xml'
            || $contentType === 'text/xml'
            || str_ends_with($contentType, '+xml');
    }
}
