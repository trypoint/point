<?php

declare(strict_types=1);

namespace Point\Tests\Fuzz;

use HttpSoft\Message\StreamFactory;
use PHPUnit\Framework\TestCase;
use Point\Factory\AppFactory;
use Point\Tests\Integration\Psr7ImplementationIntegrationTest;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ServerRequestFactoryInterface;
use Psr\Http\Server\MiddlewareInterface;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Throwable;

abstract class GenerativeTestCase extends TestCase
{
    protected const CASES = 250;

    protected Randomizer $random;
    protected ServerRequestFactoryInterface $requests;
    protected ResponseFactoryInterface $responses;

    abstract protected function checkCase() : void;

    final public function testGeneratedCases() : void
    {
        $raw = getenv('POINT_FUZZ_SEED');
        $seed = filter_var($raw === false ? '422' : $raw, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0, 'max_range' => 2147483647],
        ]);
        self::assertIsInt($seed, 'POINT_FUZZ_SEED must be an integer from 0 to 2147483647');
        $count = static::CASES * (getenv('POINT_FUZZ_EXTENDED') === '1' ? 20 : 1);
        $factories = Psr7ImplementationIntegrationTest::psr7Implementations();
        for ($i = 1; $i <= $count; $i++) {
            // Replay a sample with every PSR-7 implementation without shifting later cases.
            foreach ($factories as [$name, $responses, $requests]) {
                if ($name !== 'httpsoft' && $i % 25 !== 0) {
                    continue;
                }
                $this->responses = $responses;
                $this->requests = $requests;
                $this->random = new Randomizer(new Mt19937(crc32(static::class . "/$seed/$i")));
                try {
                    $this->checkCase();
                } catch (Throwable $error) {
                    self::fail(sprintf(
                        'seed=%d iteration=%d implementation=%s PHP=%s at %s:%d %s',
                        $seed,
                        $i,
                        $name,
                        PHP_VERSION,
                        basename($error->getFile()),
                        $error->getLine(),
                        $error->getMessage()
                    ));
                }
            }
        }
    }

    /** @param non-empty-list<mixed> $values */
    protected function pick(array $values) : mixed
    {
        return $values[$this->random->getInt(0, count($values) - 1)];
    }

    protected function parse(MiddlewareInterface $parser, string $type, string $body, int $status) : mixed
    {
        $app = AppFactory::create();
        $app->add($parser);
        $parsed = null;
        $method = $this->pick(['POST', 'PATCH', 'PUT', 'DELETE']);
        $app->map([$method], '/', static function ($request, $response) use (&$parsed) {
            $parsed = $request->getParsedBody();

            return $response;
        });
        $stream = (new StreamFactory())->createStream($body);
        $stream->seek(1);
        $request = $this->requests->createServerRequest($method, '/')->withHeader('Content-Type', $type)->withBody($stream);
        self::assertSame($status, $app->handle($request)->getStatusCode());
        self::assertSame(1, $stream->tell());

        return $parsed;
    }
}
