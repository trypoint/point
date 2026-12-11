<?php

declare(strict_types=1);

namespace Point\Tests\Integration;

use HttpSoft\Message\ServerRequestFactory;
use HttpSoft\Message\StreamFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Point\Factory\AppFactory;
use Point\Middleware\FormBodyParserMiddleware;
use Point\Middleware\JsonBodyParserMiddleware;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Server\MiddlewareInterface;

final class BodyParserLimitsTest extends TestCase
{
    /** @return iterable<string, array{string, string, string}> */
    public static function bodies() : iterable
    {
        yield 'JSON' => ['application/json', '{"value":"ok"}', '{'];
        yield 'form' => ['application/x-www-form-urlencoded', 'value=ok', 'value=%'];
    }

    #[DataProvider('bodies')]
    public function testLimitAndMalformedBody(string $type, string $body, string $malformed) : void
    {
        $limit = strlen($body);
        $stream = (new StreamFactory())->createStream($body);
        $stream->seek(1);
        $response = $this->handle($type, $stream, $limit);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('ok', (string)$response->getBody());
        self::assertSame(1, $stream->tell());

        $oversized = (new StreamFactory())->createStream($body . ' ');
        $oversized->seek(1);
        self::assertSame(413, $this->handle($type, $oversized, $limit)->getStatusCode());
        self::assertSame(1, $oversized->tell());
        self::assertSame(400, $this->handle($type, (new StreamFactory())->createStream($malformed), $limit)->getStatusCode());
    }

    public function testDefaultParsersRejectBodiesLargerThanOneMiB() : void
    {
        $value = str_repeat('x', 1_048_577);
        $streams = new StreamFactory();
        foreach ([
            'application/json' => '{"value":"' . $value . '"}',
            'application/x-www-form-urlencoded' => 'value=' . $value,
        ] as $type => $body) {
            $response = $this->handle($type, $streams->createStream($body));
            self::assertSame(413, $response->getStatusCode());
            self::assertSame(200, $this->handle($type, $streams->createStream($body), strlen($body))->getStatusCode());
        }
    }

    public function testBoundedFormRejectsInputVariableOverflow() : void
    {
        $maxFields = (int)ini_get('max_input_vars');
        if ($maxFields < 1) {
            self::markTestSkipped('PHP has no positive max_input_vars limit.');
        }

        $body = str_repeat('value=ok&', $maxFields) . 'extra=1';
        $response = $this->handle(
            'application/x-www-form-urlencoded',
            (new StreamFactory())->createStream($body),
            strlen($body),
        );
        self::assertSame(400, $response->getStatusCode());
    }

    public function testNonSeekableStreamReadsOnlyThroughFirstExcessByte() : void
    {
        $stream = $this->createMock(StreamInterface::class);
        $stream->method('isSeekable')->willReturn(false);
        $stream->expects(self::never())->method('tell');
        $stream->expects(self::never())->method('seek');
        $stream->expects(self::never())->method('rewind');
        $stream->expects(self::once())->method('read')->with(9)->willReturn('value=okx');

        self::assertSame(413, $this->handle('application/x-www-form-urlencoded', $stream, 8)->getStatusCode());
    }

    private function handle(string $type, StreamInterface $stream, ?int $limit = null) : ResponseInterface
    {
        $app = AppFactory::create();
        $app->add($this->parser($type, $limit));
        $app->post('/', static function (ServerRequestInterface $request, ResponseInterface $response) : ResponseInterface {
            $body = $request->getParsedBody();
            self::assertIsArray($body);
            $response->getBody()->write((string)$body['value']);

            return $response;
        });

        $request = (new ServerRequestFactory())->createServerRequest('POST', '/');

        return $app->handle($request->withHeader('Content-Type', $type)->withBody($stream));
    }

    private function parser(string $type, ?int $limit) : MiddlewareInterface
    {
        if ($limit === null) {
            return $type === 'application/json' ? new JsonBodyParserMiddleware() : new FormBodyParserMiddleware();
        }

        return $type === 'application/json'
            ? new JsonBodyParserMiddleware(maxBodyBytes: $limit)
            : new FormBodyParserMiddleware(maxBodyBytes: $limit);
    }
}
