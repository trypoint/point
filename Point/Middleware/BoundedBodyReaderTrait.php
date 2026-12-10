<?php

declare(strict_types=1);

namespace Point\Middleware;

use InvalidArgumentException;
use Point\Exception\HttpBadRequestException;
use Point\Exception\HttpException;
use Psr\Http\Message\ServerRequestInterface;

trait BoundedBodyReaderTrait
{
    private function validateBodyLimit(int $maxBodyBytes) : void
    {
        if ($maxBodyBytes < 1 || $maxBodyBytes === PHP_INT_MAX) {
            throw new InvalidArgumentException('The body limit must be positive and below PHP_INT_MAX.');
        }
    }

    private function readBoundedBody(ServerRequestInterface $request, int $maxBodyBytes) : string
    {
        $stream = $request->getBody();
        $seekable = $stream->isSeekable();
        $position = $seekable ? $stream->tell() : null;
        $body = '';

        try {
            if ($seekable) {
                $stream->rewind();
            }

            while (strlen($body) <= $maxBodyBytes) {
                $chunk = $stream->read(min(8192, $maxBodyBytes + 1 - strlen($body)));
                if ($chunk === '') {
                    if (! $stream->eof()) {
                        throw new HttpBadRequestException($request, 'Incomplete request body.');
                    }

                    break;
                }

                $body .= $chunk;
            }
        } finally {
            if ($position !== null) {
                $stream->seek($position);
            }
        }

        if (strlen($body) > $maxBodyBytes) {
            throw (new HttpException($request, 'Request body exceeds the configured limit.', 413))
                ->setTitle('413 Content Too Large')
                ->setDescription('The request body exceeds the configured limit.');
        }

        return $body;
    }
}
