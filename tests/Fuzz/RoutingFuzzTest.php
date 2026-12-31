<?php

declare(strict_types=1);

namespace Point\Tests\Fuzz;

use Point\Factory\AppFactory;
use Point\Interfaces\UrlGeneratorInterface;

final class RoutingFuzzTest extends GenerativeTestCase
{
    protected function checkCase() : void
    {
        $app = AppFactory::create();
        $base = $this->pick(['', '/api', '/api/v2']);
        $app->setBasePath($base);
        $urls = $app->getContainer()->get(UrlGeneratorInterface::class);
        $prefix = '/items' . $this->random->getInt(1, 999);
        $args = ['id' => (string)$this->random->getInt(1, 999999)];
        if ($this->pick([true, false])) {
            $args['label'] = $this->pick(['abc', 'a b', 'țară', '東京']);
        }
        $app->get('/', static fn($request, $response) => $response);
        $root = $this->requests->createServerRequest('GET', 'https://example.org' . $base . '/');
        self::assertSame(200, $app->handle($root)->getStatusCode());

        // The dispatcher has already been compiled for the root request.
        $app->group($prefix, static function ($group) {
            $group->get('/{id}[/{label}]', static function ($request, $response, array $params) {
                $response->getBody()->write(json_encode($params, JSON_THROW_ON_ERROR));

                return $response;
            })->setName('item');
        });
        $path = $urls->urlFor('item', $args);
        self::assertStringStartsWith($base . $prefix . '/', $path);
        $request = $this->requests->createServerRequest('GET', $path);
        $result = $app->handle($request);
        self::assertSame(200, $result->getStatusCode());
        self::assertSame($args, json_decode((string)$result->getBody(), true, 512, JSON_THROW_ON_ERROR));
        $wrong = $app->handle($request->withMethod('POST'));
        self::assertSame(405, $wrong->getStatusCode());
        self::assertSame(['GET', 'HEAD'], explode(', ', $wrong->getHeaderLine('Allow')));
        self::assertSame(404, $app->handle($this->requests->createServerRequest('GET', '/missing' . $path))->getStatusCode());
    }
}
