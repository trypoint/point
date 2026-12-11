<?php

declare(strict_types=1);

namespace Point\Middleware;

use Point\Exception\HttpBadRequestException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

use function in_array;

final class FormBodyParserMiddleware implements MiddlewareInterface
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

        if ($this->isFormUrlEncodedMediaType($contentType)) {
            $body = $this->maxBodyBytes === null
                ? (string)$request->getBody()
                : $this->readBoundedBody($request, $this->maxBodyBytes);
            if (preg_match('/%(?![0-9a-f]{2})/i', $body) === 1) {
                throw new HttpBadRequestException($request, 'Invalid URL-encoded body.');
            }

            // PHP reports max_input_vars overflow as a warning and otherwise returns a truncated form.
            set_error_handler(static function () use ($request) : never {
                throw new HttpBadRequestException($request, 'Invalid URL-encoded body.');
            }, E_WARNING);
            try {
                parse_str($body, $parsed);
            } finally {
                restore_error_handler();
            }
            $request = $request->withParsedBody($parsed);
        }

        return $handler->handle($request);
    }

    private function isFormUrlEncodedMediaType(string $contentType) : bool
    {
        $type = strtolower(trim(explode(';', $contentType)[0]));

        return $type === 'application/x-www-form-urlencoded';
    }
}
