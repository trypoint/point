<?php

declare(strict_types=1);

namespace Point\Tests\Fuzz;

use Point\Middleware\XmlBodyParserMiddleware;
use SimpleXMLElement;

final class XmlBodyParserFuzzTest extends GenerativeTestCase
{
    protected const CASES = 100;

    protected function checkCase() : void
    {
        $id = (string)$this->random->getInt(1, 99999);
        $text = str_repeat($this->pick(['café', 'țară', '東京', 'A & B', '<item>']), $this->random->getInt(1, 16));
        $value = $this->pick([htmlspecialchars($text, ENT_XML1), '<![CDATA[' . $text . ']]>']);
        $prefix = $this->pick(['', '<!-- note -->', '<!DOCTYPE doc [<!ELEMENT doc ANY>]>']);
        $xml = $prefix . '<doc id="' . $id . '" xmlns:p="urn:point"><p:value>' . $value . '</p:value></doc>';
        $xml = $this->pick(['', "\xEF\xBB\xBF", '<?xml version="1.0" encoding="UTF-8"?>']) . $xml;
        $type = $this->pick(['text/xml', 'application/xml', 'application/demo+xml; charset=utf-8']);
        $width = 1;
        if (function_exists('iconv') && $this->pick([true, false])) {
            $encoding = $this->pick(['UTF-16LE', 'UTF-16BE']);
            $bytes = iconv('UTF-8', $encoding, str_replace('UTF-8', 'UTF-16', $xml));
            self::assertIsString($bytes);
            $bom = $encoding === 'UTF-16LE' ? "\xFF\xFE" : "\xFE\xFF";
            $xml = str_starts_with($bytes, $bom) ? $bytes : $bom . $bytes;
            $width = 2;
            $type = 'application/xml';
        }
        $parser = new XmlBodyParserMiddleware(strlen($xml));
        $original = libxml_use_internal_errors();
        try {
            libxml_use_internal_errors($before = $this->pick([true, false]));
            $doc = $this->parse($parser, $type, $xml, 200);
            self::assertInstanceOf(SimpleXMLElement::class, $doc);
            self::assertSame($id, (string)$doc['id']);
            self::assertSame($text, (string)$doc->children('urn:point')->value);
            self::assertSame($before, libxml_use_internal_errors());
            $this->parse($parser, $type, $xml . ' ', 413);
            $this->parse($parser, $type, substr($xml, 0, -$width), 400);
            self::assertSame($before, libxml_use_internal_errors());
        } finally {
            libxml_use_internal_errors($original);
        }
    }
}
