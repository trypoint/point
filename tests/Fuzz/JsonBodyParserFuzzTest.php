<?php

declare(strict_types=1);

namespace Point\Tests\Fuzz;

use Point\Middleware\JsonBodyParserMiddleware;

final class JsonBodyParserFuzzTest extends GenerativeTestCase
{
    protected function checkCase() : void
    {
        $value = $this->pick([true, false, null, $this->random->getInt(-99999, 99999), 1.25, 'Țară 東京 "']);
        $depth = $this->random->getInt(0, 10);
        for ($i = 0; $i < $depth; $i++) {
            $value = $this->pick([[$value, $i], ['item' . $i => $value]]);
        }
        $json = json_encode($value, JSON_THROW_ON_ERROR | $this->pick([0, JSON_UNESCAPED_UNICODE, JSON_PRETTY_PRINT]));
        $type = $this->pick(['application/json', 'Application/JSON; charset=UTF-8', 'application/demo+json']);
        $flags = $this->pick([0, JSON_BIGINT_AS_STRING]);
        if ($flags === JSON_BIGINT_AS_STRING) {
            $number = '9223372036854775808' . $this->random->getInt(0, 9);
            $json = '[' . $number . ',' . $json . ']';
            $value = [$number, $value];
        }
        $parser = new JsonBodyParserMiddleware($flags, strlen($json));
        self::assertSame(is_array($value) ? $value : null, $this->parse($parser, $type, $json, 200));
        $this->parse($parser, $type, $json . ' ', 413);
        $this->parse($parser, $type, '[' . substr($json, 0, -1), 400);
    }
}
