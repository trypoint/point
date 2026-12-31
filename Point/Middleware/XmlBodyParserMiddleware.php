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

            if (! $this->isSafeToLoad($body)) {
                throw new HttpBadRequestException($request, 'Invalid XML body');
            }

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

    private function isSafeToLoad(string $body) : bool
    {
        // UTF-32 ASCII markup contains three consecutive NULs, even without a BOM.
        if (str_contains($body, "\0\0\0")) {
            return false;
        }

        // Inspect wide-character markup without changing the bytes passed to SimpleXML.
        $markup = ltrim(str_replace("\0", '', $body), "\xEF\xBB\xBF\xFE\xFF \t\r\n");
        if (! str_starts_with($markup, '<')) {
            return false;
        }

        // Only accept declarations whose encoding leaves markup visible to the scan.
        if (preg_match('/^<\?xml\s/', $markup) === 1) {
            $declaration = '/^<\?xml\s+version\s*=\s*(["\'])[\w.:-]+\1'
                . '(?:\s+encoding\s*=\s*(["\'])(?:UTF-?8|UTF-?16(?:LE|BE)?|US-ASCII|ISO-8859-\d{1,2}'
                . '|windows-(?:125[0-8]|874|93[26]|949|950)|KOI8-[RU]|Shift_JIS|EUC-(?:JP|KR)|GB2312|GBK|GB18030|Big5)\2)?'
                . '(?:\s+standalone\s*=\s*(["\'])(?:yes|no)\3)?\s*\?>/i';
            if (preg_match($declaration, $markup) !== 1) {
                return false;
            }
        }

        if (! str_contains($markup, '<!DOCTYPE')
            || (! str_contains($markup, '<!ENTITY') && ! str_contains($markup, '<!ATTLIST'))) {
            return true;
        }

        // Removing NULs can create apparent delimiters across wide character boundaries.
        // Only skip literals when we can identify the original markup unambiguously.
        if (str_contains($body, "\0")) {
            // Keep ASCII UTF-16 units intact and mask every other two-byte unit.
            if (str_starts_with($body, "\xFF\xFE") || str_starts_with($body, "<\0")) {
                $units = '/[\x01-\x7F]\x00(*SKIP)(*FAIL)|../s';
            } elseif (str_starts_with($body, "\xFE\xFF") || str_starts_with($body, "\0<")) {
                $units = '/\x00[\x01-\x7F](*SKIP)(*FAIL)|../s';
            } else {
                return false;
            }

            $ascii = preg_replace($units, ' ', $body);
            if ($ascii === null) {
                return false;
            }
            $markup = str_replace("\0", '', $ascii);
        }

        return $this->hasSafeDeclarations($markup);
    }

    private function hasSafeDeclarations(string $markup) : bool
    {
        $offset = 0;
        $length = strlen($markup);
        while ($offset < $length) {
            $offset += strcspn($markup, "<\"'", $offset);
            if ($offset === $length) {
                break;
            }

            // Declarations can only occur before the root. CDATA and element text are inert.
            if ($markup[$offset] !== '<') {
                $end = $markup[$offset++];
            } elseif (substr_compare($markup, '<!--', $offset, 4) === 0) {
                $end = '-->';
                $offset += 4;
            } elseif (substr_compare($markup, '<?', $offset, 2) === 0) {
                $end = '?>';
                $offset += 2;
            } elseif (substr_compare($markup, '<!', $offset, 2) !== 0) {
                return true;
            } elseif (substr_compare($markup, '<!ENTITY', $offset, 8) === 0
                || substr_compare($markup, '<!ATTLIST', $offset, 9) === 0) {
                return false;
            } else {
                $offset += 2;
                continue;
            }

            $close = strpos($markup, $end, $offset);
            if ($close === false) {
                return false;
            }
            $offset = $close + strlen($end);
        }

        return true;
    }

    private function isXmlMediaType(string $contentType) : bool
    {
        $contentType = strtolower(trim(explode(';', $contentType)[0]));

        return $contentType === 'application/xml'
            || $contentType === 'text/xml'
            || str_ends_with($contentType, '+xml');
    }
}
