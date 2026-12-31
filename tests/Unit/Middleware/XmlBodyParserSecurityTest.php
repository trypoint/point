<?php

declare(strict_types=1);

namespace Point\Tests\Unit\Middleware;

use Closure;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Point\Exception\HttpBadRequestException;
use Point\Exception\HttpException;
use Point\Middleware\XmlBodyParserMiddleware;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use ReflectionMethod;
use SimpleXMLElement;

final class XmlBodyParserSecurityTest extends TestCase
{
    #[DataProvider('unsafeDocuments')]
    public function testUnsafeDocumentIsRejectedBeforeDispatch(string $xml) : void
    {
        $parser = new XmlBodyParserMiddleware();
        $guard = new ReflectionMethod($parser, 'isSafeToLoad');
        self::assertFalse($guard->invoke($parser, $xml), 'Reject before calling SimpleXML');

        $factory = new Psr17Factory();
        $request = $factory->createServerRequest('POST', '/')
            ->withHeader('Content-Type', 'application/example+xml')
            ->withBody($factory->createStream($xml));
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::never())->method('handle');

        $this->expectException(HttpBadRequestException::class);
        $this->expectExceptionCode(400);
        $this->expectExceptionMessage('Invalid XML body');
        $parser->process($request, $handler);
    }

    public static function unsafeDocuments() : iterable
    {
        $xml = '<!DOCTYPE r [<!ATTLIST i xmlns CDATA "urn:test">]><r><i/><i/></r>';
        yield 'default namespace' => [$xml];
        yield 'prefixed namespace' => [str_replace('xmlns', 'xmlns:p', $xml)];
        yield 'ordinary attribute' => [str_replace('xmlns', 'name', $xml)];
        yield 'internal entity' => ['<!DOCTYPE r [<!ENTITY e "ok">]><r>&e;</r>'];
        yield 'parameter entity' => ['<!DOCTYPE r [<!ENTITY % e "">]><r/>'];
        yield 'after comment and PI' => [
            '<!DOCTYPE r [<!-- <!ENTITY --><?note ok?><!ATTLIST r name CDATA "x">]><r/>',
        ];
        yield 'after quoted identifier' => [
            '<!DOCTYPE r SYSTEM "example.dtd" [<!ENTITY e "ok">]><r/>',
        ];
        yield 'UTF-16LE after non-ASCII comment' => [
            "\xFF\xFE<\0!\0-\0-\0\xE9\0-\0-\0>\0" . implode("\0", str_split($xml)) . "\0",
        ];
        yield 'UTF-16LE' => ["\xFF\xFE" . implode("\0", str_split($xml)) . "\0"];
        yield 'UTF-16BE' => ["\xFE\xFF\0" . implode("\0", str_split($xml))];
        yield 'UTF-32LE' => [implode("\0\0\0", str_split($xml)) . "\0\0\0"];
        yield 'UTF-32LE with BOM' => ["\xFF\xFE\0\0" . implode("\0\0\0", str_split($xml)) . "\0\0\0"];
        yield 'UTF-32BE' => ["\0\0\0" . implode("\0\0\0", str_split($xml))];
        foreach ([
            'plain' => '<r/>',
            'element-only DTD' => '<!DOCTYPE r [<!ELEMENT r EMPTY>]><r/>',
            'declared' => '<?xml version="1.0" encoding="UTF-32"?><r/>',
        ] as $case => $document) {
            $units = implode("\0\0\0", str_split($document));
            yield "UTF-32LE $case" => [$units . "\0\0\0"];
            yield "UTF-32BE $case" => ["\0\0\0" . $units];
            yield "UTF-32LE $case with BOM" => ["\xFF\xFE\0\0" . $units . "\0\0\0"];
            yield "UTF-32BE $case with BOM" => ["\0\0\xFE\xFF\0\0\0" . $units];
        }
        yield 'unsupported encoding' => ['<?xml version="1.0" encoding="UTF-7"?><r/>'];
        yield 'unsupported with BOM' => ["\xEF\xBB\xBF<?xml version='1.0' encoding='utf-7'?><r/>"];
        yield 'EBCDIC IBM037' => [hex2bin(
            '4c6fa7949340a58599a28996957e7ff14bf07f4085958396848995877e7fc9c2d4f0f3f77f6f6e4c996e96924c61996e',
        )];
    }

    public function testLiteralMarkersArePreserved() : void
    {
        $dtd = '<!DOCTYPE r [<!ELEMENT r (#PCDATA)>]>';
        self::assertSame('ok', $this->parseXmlBody($dtd . '<!-- <!ENTITY --><r>ok</r>'));
        self::assertSame('ok', $this->parseXmlBody($dtd . '<?note <!ATTLIST ?><r>ok</r>'));
        self::assertSame('<!ENTITY', $this->parseXmlBody($dtd . '<r><![CDATA[<!ENTITY]]></r>'));
        self::assertSame('<!DOCTYPE <!ATTLIST', $this->parseXmlBody('<r><![CDATA[<!DOCTYPE <!ATTLIST]]></r>'));
        self::assertSame('ok', $this->parseXmlBody('<!DOCTYPE r [<!-- <!ENTITY -->]><r>ok</r>'));
        $xml = $dtd . '<r><![CDATA[<!ATTLIST]]></r>';
        self::assertSame('<!ATTLIST', $this->parseXmlBody("\xFF\xFE" . implode("\0", str_split($xml)) . "\0"));
        self::assertSame('<!ATTLIST', $this->parseXmlBody("\xFE\xFF\0" . implode("\0", str_split($xml))));
    }

    public function testAllowedEncodingsFollowLocalLibxmlSupport() : void
    {
        $parser = new XmlBodyParserMiddleware();
        $guard = new ReflectionMethod($parser, 'isSafeToLoad');
        foreach (['US-ASCII', 'windows-1252', 'KOI8-R', 'Shift_JIS', 'EUC-JP', 'EUC-KR', 'GB2312', 'GBK', 'GB18030', 'Big5'] as $encoding) {
            $xml = sprintf('<?xml version="1.0" encoding="%s"?><r>ok</r>', $encoding);
            self::assertTrue($guard->invoke($parser, $xml), $encoding);

            $previous = libxml_use_internal_errors(true);
            try {
                $decoded = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET);
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($previous);
            }

            self::assertSame($decoded === false ? null : 'ok', $this->parseXmlBody($xml), $encoding);
        }
    }

    public function testUtf16WithBomIsSupported() : void
    {
        $xml = '<?xml version="1.0" encoding="UTF-16"?><r>ok</r>';
        self::assertSame('ok', $this->parseXmlBody("\xFF\xFE" . implode("\0", str_split($xml)) . "\0"));
        self::assertSame('ok', $this->parseXmlBody("\xFE\xFF\0" . implode("\0", str_split($xml))));
    }

    public function testBenignDocumentsKeepSimpleXmlParsing() : void
    {
        self::assertSame('ok', $this->parseXmlBody('<!DOCTYPE r [<!ELEMENT r (#PCDATA)>]><r>ok</r>'));
        self::assertSame('ok', $this->parseXmlBody('<?xml-stylesheet href="r.xsl"?><r>ok</r>'));
        self::assertSame('ok', $this->parseXmlBody("\xEF\xBB\xBF<?xml version='1.0' encoding='utf-8'?><r>ok</r>"));
        self::assertSame('é', $this->parseXmlBody(
            '<?xml version="1.0" encoding="ISO-8859-1" standalone="yes"?>' . "<r>\xE9</r>",
        ));
        self::assertSame('<!ENTITY', $this->parseXmlBody('<r><![CDATA[<!ENTITY]]></r>'));
    }

    public function testExternalFileEntityDoesNotExposeFileContents() : void
    {
        $file = tempnam(sys_get_temp_dir(), 'point-xml-');
        self::assertNotFalse($file);
        $sentinel = 'point-xml-file-entity-sentinel';
        file_put_contents($file, $sentinel);

        try {
            $path = str_replace('\\', '/', realpath($file) ?: $file);
            $uri = 'file:///' . ltrim($path, '/');
            $xml = sprintf(
                '<!DOCTYPE root [<!ENTITY external SYSTEM "%s">]><root>&external;</root>',
                htmlspecialchars($uri, ENT_XML1 | ENT_QUOTES, 'UTF-8'),
            );

            self::assertStringNotContainsString($sentinel, $this->parseXmlBody($xml) ?? '');
        } finally {
            unlink($file);
        }
    }

    public function testExternalNetworkEntityIsLimitedToAnUnavailableLoopbackPort() : void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
        self::assertNotFalse($socket, sprintf('Could not allocate a loopback port: %s (%d).', $errorMessage, $errorCode));
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        self::assertNotFalse($address);

        $port = substr((string)$address, strrpos((string)$address, ':') + 1);
        $xml = sprintf(
            '<!DOCTYPE root [<!ENTITY external SYSTEM "http://127.0.0.1:%s/entity">]><root>&external;</root>',
            $port,
        );

        self::assertStringNotContainsString('loopback-entity-sentinel', $this->parseXmlBody($xml) ?? '');
    }

    public function testRecursiveEntityIsRejectedAsBadRequest() : void
    {
        $xml = '<!DOCTYPE root [<!ENTITY recursive "&recursive;">]><root>&recursive;</root>';

        self::assertNull($this->parseXmlBody($xml));
    }

    public function testControlledEntityAmplificationIsRejected() : void
    {
        $declarations = ['<!ENTITY e0 "1234567890">'];
        for ($level = 1; $level <= 4; $level++) {
            $declarations[] = sprintf('<!ENTITY e%d "%s">', $level, str_repeat('&e' . ($level - 1) . ';', 4));
        }

        $xml = '<!DOCTYPE root [' . implode('', $declarations) . ']><root>&e4;</root>';
        self::assertNull($this->parseXmlBody($xml));
    }

    public function testConfiguredBodyLimitIsEnforcedBeforeParsing() : void
    {
        $xml = '<root>ok</root>';
        $limit = strlen($xml);
        self::assertSame('ok', $this->parseXmlBody($xml, $limit));

        $this->expectException(HttpException::class);
        $this->expectExceptionCode(413);
        $this->parseXmlBody($xml . ' ', $limit);
    }

    public function testDefaultBodyLimitIsEnforcedBeforeParsing() : void
    {
        $xml = '<root>' . str_repeat(' ', 1_048_563) . '</root>';
        self::assertNotNull($this->parseXmlBody($xml));
        $this->expectException(HttpException::class);
        $this->expectExceptionCode(413);
        $this->parseXmlBody($xml . ' ');
    }

    private function parseXmlBody(string $xml, ?int $maxBodyBytes = null) : ?string
    {
        $factory = new Psr17Factory();
        $parsedValue = null;
        $handler = new class ($factory, static function (ServerRequestInterface $request) use (&$parsedValue) : void {
            $body = $request->getParsedBody();
            $parsedValue = $body instanceof SimpleXMLElement ? (string)$body : null;
        }) implements RequestHandlerInterface {
            public function __construct(
                private Psr17Factory $factory,
                private Closure $capture,
            ) {
            }

            public function handle(ServerRequestInterface $request) : ResponseInterface
            {
                ($this->capture)($request);

                return $this->factory->createResponse();
            }
        };

        $request = $factory->createServerRequest('POST', 'http://localhost/')
            ->withHeader('Content-Type', 'application/xml')
            ->withBody($factory->createStream($xml));

        try {
            $parser = $maxBodyBytes === null
                ? new XmlBodyParserMiddleware()
                : new XmlBodyParserMiddleware(maxBodyBytes: $maxBodyBytes);
            $parser->process($request, $handler);
        } catch (HttpBadRequestException) {
            return null;
        }

        return $parsedValue;
    }
}
