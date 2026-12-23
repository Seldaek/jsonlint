<?php

/*
 * This file is part of the JSON Lint package.
 *
 * (c) Jordi Boggiano <j.boggiano@seld.be>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

use PHPUnit\Framework\TestCase;
use Seld\JsonLint\JsonParser;
use Seld\JsonLint\ParsingException;
use Seld\JsonLint\DuplicateKeyException;
use Seld\JsonLint\InvalidEncodingException;

class JsonParserTest extends TestCase
{
    /**
     * @var list<string>
     */
    protected $json = array(
        '42', '42.3', '0.3', '-42', '-42.3', '-0.3',
        '2e1', '2E1', '-2e1', '-2E1', '2E+2', '2E-2', '-2E+2', '-2E-2',
        'true', 'false', 'null', '""', '[]', '{}', '"string"',
        '["a", "sdfsd"]',
        '{"foo":"bar", "bar":"baz", "":"buz"}',
        '{"":"foo", "_empty_":"bar"}',
        '"\u00c9v\u00e9nement"',
        '"http:\/\/foo.com"',
        '"zo\\\\mg"',
        '{"test":"\u00c9v\u00e9nement"}',
        '["\u00c9v\u00e9nement"]',
        '"foo/bar"',
        '{"test":"http:\/\/foo\\\\zomg"}',
        '["http:\/\/foo\\\\zomg"]',
        '{"":"foo"}',
        '{"a":"b", "b":"c"}',
        '0',
        '""',
        '"\u0022"',
        '"Argument \u0022input\u0022 has an invalid value: ..."',
        '"👻"',
        '"\u1f47d"',
    );

    /**
     * @var list<string>
     */
    protected $jsonWithUnicodeEscapes = array(
        '"\u0000"',
        '"\u0001\u001f"',
        '"\u007f\u0080\u009f"',
        '"\u00e9\u07ff\u0800\uffff"',
        '"\ud83d\ude00"',
        '"a\ud834\udd1eb"',
        '"\ud800\udc00\udbff\udfff"',
        '"\\\\ud83d\\\\ude00"',
        '"\\\\\ud83d\ude00"',
    );

    /**
     * @dataProvider provideValidStrings
     * @param string $input
     */
    public function testParsesValidStrings($input)
    {
        $parser = new JsonParser();
        $this->assertEquals(json_decode($input), $parser->parse($input));
    }

    /**
     * @dataProvider provideStringsWithUnicodeEscapes
     * @param string $input
     */
    public function testParsesUnicodeEscapes($input)
    {
        $parser = new JsonParser();
        $this->assertSame(json_decode($input), $parser->parse($input));
    }

    public function provideStringsWithUnicodeEscapes()
    {
        $strings = array();
        foreach ($this->jsonWithUnicodeEscapes as $input) {
            $strings[] = array($input);
        }

        return $strings;
    }

    public function provideValidStrings()
    {
        $strings = array();
        foreach ($this->json as $input) {
            $strings[] = array($input);
        }

        return $strings;
    }

    public function testErrorOnTrailingComma()
    {
        $parser = new JsonParser();
        try {
            $parser->parse('{
    "foo":"bar",
}');
            $this->fail('Invalid trailing comma should be detected');
        } catch (ParsingException $e) {
            $this->assertContains('It appears you have an extra trailing comma', $e->getMessage());
        }
    }

    /**
     * @dataProvider provideNulPrefixedKeys
     * @param string $input
     * @param int-mask-of<JsonParser::*> $flags
     */
    public function testErrorOnNulPrefixedKeyInObjectMode($input, $flags)
    {
        $parser = new JsonParser();
        try {
            $parser->parse($input, $flags);
            $this->fail('NUL-prefixed property name should be rejected');
        } catch (ParsingException $e) {
            $this->assertContains('The decoded property name is invalid', $e->getMessage());
        }
    }

    public function provideNulPrefixedKeys()
    {
        return array(
            array('{"\u0000a": 1}', 0),
            array('{"\u0000": 1}', 0),
            array('{"a": 1, "\u0000b": 2}', 0),
            array('{"a": 1, "\u0000b": 2}', JsonParser::DETECT_KEY_CONFLICTS),
            array('{"a": 1, "\u0000b": 2}', JsonParser::ALLOW_DUPLICATE_KEYS),
        );
    }

    public function testNulInKeysMatchesJsonDecode()
    {
        $parser = new JsonParser();

        $json = '{"\u0000a": 1, "b\u0000": 2}';
        $this->assertSame(json_decode($json, true), $parser->parse($json, JsonParser::PARSE_TO_ASSOC));

        $json = '{"a\u0000b": 1}';
        $this->assertEquals(json_decode($json), $parser->parse($json));
    }

    /**
     * @dataProvider provideNonJsonWhitespace
     * @param string $input
     */
    public function testErrorOnNonJsonWhitespace($input)
    {
        $parser = new JsonParser();
        try {
            $parser->parse($input);
            $this->fail('Whitespace characters not allowed by JSON should be detected');
        } catch (ParsingException $e) {
            $this->assertContains('Parse error on line 1', $e->getMessage());
        }
    }

    /**
     * @return array<string[]>
     */
    public function provideNonJsonWhitespace()
    {
        return array(
            array("\f{}"),
            array("{}\x0b"),
            array("[1,\f2]"),
        );
    }

    public function testErrorOnInvalidQuotes()
    {
        $parser = new JsonParser();
        try {
            $parser->parse('{
    "foo": \'bar\',
}');
            $this->fail('Invalid quotes for string should be detected');
        } catch (ParsingException $e) {
            $this->assertContains('Invalid string, it appears you used single quotes instead of double quotes', $e->getMessage());
        }
    }

    public function testErrorOnUnescapedBackslash()
    {
        $parser = new JsonParser();
        try {
            $parser->parse('{
    "foo": "bar\z",
}');
            $this->fail('Invalid unescaped string should be detected');
        } catch (ParsingException $e) {
            $this->assertContains('Invalid string, it appears you have an unescaped backslash at: \z', $e->getMessage());
        }
    }

    public function testErrorOnLongUnescapedBackslash()
    {
        $parser = new JsonParser();
        try {
            $parser->parse('{
    "#3026386-26 - Drush fatal error after upgrading to 8.6.6, 8.5.9, or 7.62: PHP Fatal error: Uncaught TYPO3\PharStreamWrapper\Exception": "https://www.drupal.org/files/issues/2019-01-16/d8-3026386-26.patch"
}');
            $this->fail('Invalid unescaped string should be detected');
        } catch (ParsingException $e) {
            $expected = <<<'EXPECTED'
Parse error on line 1:
{    "#3026386-26 - Drush
----^
Invalid string, it appears you have an unescaped backslash at: \Phar
EXPECTED;
            $this->assertEquals($expected, $e->getMessage());
        }
    }

    public function testErrorOnLongUnescapedBackslash2()
    {
        $parser = new JsonParser();
        try {
            $parser->parse('{
    "#3026386-26 - Drush fatal error after upgrading to 8.6.6, 8.5.9, or 7.62: PHP Fatal error": "https://www.drupal.org/files/issues/201\9-01-16/d8-3026386-26.patch
}');
            $this->fail('Invalid unescaped string should be detected');
        } catch (ParsingException $e) {
            $expected = <<<'EXPECTED'
Parse error on line 2:
...: PHP Fatal error": "https://www.drupal.
----------------------^
Invalid string, it appears you have an unescaped backslash at: \9-01
EXPECTED;
            $this->assertEquals($expected, $e->getMessage());
        }
    }

    public function testErrorOnUnterminatedString()
    {
        $parser = new JsonParser();
        try {
            $parser->parse('{"bar": "foo}');
            $this->fail('Invalid unterminated string should be detected');
        } catch (ParsingException $e) {
            $this->assertContains('Invalid string, it appears you forgot to terminate a string, or attempted to write a multiline string which is invalid', $e->getMessage());
        }
    }

    public function testErrorOnMultilineString()
    {
        $parser = new JsonParser();
        try {
            $parser->parse('{"bar": "foo
bar"}');
            $this->fail('Invalid multi-line string should be detected');
        } catch (ParsingException $e) {
            $this->assertContains('Invalid string, it appears you forgot to terminate a string, or attempted to write a multiline string which is invalid', $e->getMessage());
        }
    }

    public function testErrorAtBeginning()
    {
        $parser = new JsonParser();
        try {
            $parser->parse('

');
            $this->fail('Empty string should be invalid');
        } catch (ParsingException $e) {
            $this->assertContains("Parse error on line 1:\n\n^", $e->getMessage());
        }
    }

    public function testAvoidLeakingInfoForInvalidFiles()
    {
        $parser = new JsonParser();
        try {
            $parser->parse('ABCD');
            $this->fail('Empty string should be invalid');
        } catch (ParsingException $e) {
            $this->assertContains("Parse error on line 1:\nA...\n^", $e->getMessage());
        }
    }

    public function testParsesMultiInARow()
    {
        $parser = new JsonParser();
        foreach ($this->json as $input) {
            $this->assertEquals(json_decode($input), $parser->parse($input));
        }
    }

    /**
     * @dataProvider provideScalableInputs
     * @param callable(int): string $generator
     * @param int $size
     */
    public function testParsingTimeScalesLinearly($generator, $size)
    {
        $parser = new JsonParser();

        $input = call_user_func($generator, $size);
        $start = microtime(true);
        $parser->parse($input);
        $parser->parse($input, JsonParser::PARSE_TO_ASSOC);
        $small = microtime(true) - $start;

        $input = call_user_func($generator, $size * 4);
        $start = microtime(true);
        $parser->parse($input);
        $parser->parse($input, JsonParser::PARSE_TO_ASSOC);
        $large = microtime(true) - $start;

        // 4x the input should take ~4x the time, quadratic parsing takes ~16x
        $this->assertLessThan(8, $large / $small);
    }

    public function provideScalableInputs()
    {
        return array(
            'nested objects' => array(function ($n) { return str_repeat('{"a":', $n).'1'.str_repeat('}', $n); }, 5000),
            'nested arrays' => array(function ($n) { return str_repeat('[', $n).'1'.str_repeat(']', $n); }, 5000),
            'flat array' => array(function ($n) { return '['.implode(',', array_fill(0, $n, '1')).']'; }, 10000),
            'flat array of strings' => array(function ($n) { return '['.implode(', ', array_fill(0, $n, '"s"')).']'; }, 10000),
            'flat object' => array(function ($n) { return '{'.implode(', ', array_map(function ($i) { return '"k'.$i.'": 1'; }, range(1, $n))).'}'; }, 10000),
        );
    }

    public function testParsesDeeplyNestedInputs()
    {
        $parser = new JsonParser();
        $depth = 20000;

        $objects = $parser->parse(str_repeat('{"a":', $depth).'1'.str_repeat('}', $depth));
        $arrays = $parser->parse(str_repeat('[', $depth).'1'.str_repeat(']', $depth));

        // json_decode/json_encode can't handle this much nesting, so walk it instead
        for ($i = 0; $i < $depth; $i++) {
            $objects = $objects->a;
            $arrays = $arrays[0];
        }
        $this->assertSame(1, $objects);
        $this->assertSame(1, $arrays);
    }

    public function testDetectsKeyOverrides()
    {
        $parser = new JsonParser();

        try {
            $parser->parse('{"a":"b", "a":"c"}', JsonParser::DETECT_KEY_CONFLICTS);
            $this->fail('Duplicate keys should not be allowed');
        } catch (DuplicateKeyException $e) {
            $this->assertContains('Duplicate key: a', $e->getMessage());
            $this->assertSame('a', $e->getKey());
            $this->assertSame(array('line' => 1, 'key' => 'a'), $e->getDetails());
        }
    }

    public function testDetectsKeyOverridesWithEmpty()
    {
        $parser = new JsonParser();

        if (PHP_VERSION_ID >= 70100) {
            $this->markTestSkipped('Only for PHP < 7.1');
        }
        try {
            $parser->parse('{"":"b", "_empty_":"a"}', JsonParser::DETECT_KEY_CONFLICTS);
            $this->fail('Duplicate keys should not be allowed');
        } catch (DuplicateKeyException $e) {
            $this->assertContains('Duplicate key: _empty_', $e->getMessage());
            $this->assertSame('_empty_', $e->getKey());
            $this->assertSame(array('line' => 1, 'key' => '_empty_'), $e->getDetails());
        }
    }

    public function testDuplicateKeys()
    {
        $parser = new JsonParser();

        $str = '{"a":"b", "a":"c", "a":"d"}';

        $result = $parser->parse($str, JsonParser::ALLOW_DUPLICATE_KEYS);
        $this->assertThat(
            $result,
            $this->logicalAnd(
                $this->objectHasAttribute('a'),
                $this->objectHasAttribute('a.1'),
                $this->objectHasAttribute('a.2')
            )
        );

        $result = $parser->parse($str, JsonParser::ALLOW_DUPLICATE_KEYS | JsonParser::PARSE_TO_ASSOC);
        self::assertSame(array('a' => 'b', 'a.1' => 'c', 'a.2' => 'd'), $result);
    }

    public function testDuplicateKeysToArray()
    {
        $parser = new JsonParser();

        $str = '{"a":"b", "a":"c", "a":"d"}';

        $result = $parser->parse($str, JsonParser::ALLOW_DUPLICATE_KEYS_TO_ARRAY);
        $this->assertThat($result, $this->objectHasAttribute('a'));
        $this->assertThat($result->a, $this->objectHasAttribute('__duplicates__'));
        self::assertSame(array('b', 'c', 'd'), $result->a->__duplicates__);

        $result = $parser->parse($str, JsonParser::ALLOW_DUPLICATE_KEYS_TO_ARRAY | JsonParser::PARSE_TO_ASSOC);
        self::assertSame(array('a' => array('__duplicates__' => array('b', 'c', 'd'))), $result);
    }

    public function testDuplicateKeysWithNullFirstValueAreDetected()
    {
        $parser = new JsonParser();

        foreach (array(0, JsonParser::PARSE_TO_ASSOC) as $mode) {
            try {
                $parser->parse('{"a": null, "a": "b"}', JsonParser::DETECT_KEY_CONFLICTS | $mode);
                $this->fail('Duplicate keys should not be allowed');
            } catch (DuplicateKeyException $e) {
                self::assertSame('a', $e->getKey());
            }
        }
    }

    public function testDuplicateKeysWithNullFirstValueAreKept()
    {
        $parser = new JsonParser();

        $str = '{"a": null, "a": "b"}';

        $result = $parser->parse($str, JsonParser::ALLOW_DUPLICATE_KEYS);
        $this->assertThat(
            $result,
            $this->logicalAnd(
                $this->objectHasAttribute('a'),
                $this->objectHasAttribute('a.1')
            )
        );
        self::assertNull($result->a);
        self::assertSame('b', $result->{'a.1'});

        $result = $parser->parse($str, JsonParser::ALLOW_DUPLICATE_KEYS | JsonParser::PARSE_TO_ASSOC);
        self::assertSame(array('a' => null, 'a.1' => 'b'), $result);

        $result = $parser->parse($str, JsonParser::ALLOW_DUPLICATE_KEYS_TO_ARRAY);
        self::assertSame(array('__duplicates__' => array(null, 'b')), (array) $result->a);

        $result = $parser->parse($str, JsonParser::ALLOW_DUPLICATE_KEYS_TO_ARRAY | JsonParser::PARSE_TO_ASSOC);
        self::assertSame(array('a' => array('__duplicates__' => array(null, 'b'))), $result);
    }

    public function testDuplicateKeysDoNotOverwriteANullValuedSlotTheDocumentUses()
    {
        $parser = new JsonParser();

        $str = '{"a": 1, "a.1": null, "a": "b"}';

        $result = $parser->parse($str, JsonParser::ALLOW_DUPLICATE_KEYS);
        $this->assertThat(
            $result,
            $this->logicalAnd(
                $this->objectHasAttribute('a'),
                $this->objectHasAttribute('a.1'),
                $this->objectHasAttribute('a.2')
            )
        );
        self::assertSame(1, $result->a);
        self::assertNull($result->{'a.1'});
        self::assertSame('b', $result->{'a.2'});

        $result = $parser->parse($str, JsonParser::ALLOW_DUPLICATE_KEYS | JsonParser::PARSE_TO_ASSOC);
        self::assertSame(array('a' => 1, 'a.1' => null, 'a.2' => 'b'), $result);

        $str = '{"a": {"b": 1}, "a.1": null, "a": 2}';

        $result = $parser->parse($str, JsonParser::ALLOW_DUPLICATE_KEYS | JsonParser::PARSE_TO_ASSOC);
        self::assertSame(array('a' => array('b' => 1), 'a.1' => null, 'a.2' => 2), $result);
    }

    public function testDuplicateKeysWithEmpty()
    {
        $parser = new JsonParser();

        if (PHP_VERSION_ID >= 70100) {
            $this->markTestSkipped('Only for PHP < 7.1');
        }
        $result = $parser->parse('{"":"a", "_empty_":"b"}', JsonParser::ALLOW_DUPLICATE_KEYS);
        $this->assertThat(
            $result,
            $this->logicalAnd(
                $this->objectHasAttribute('_empty_'),
                $this->objectHasAttribute('_empty_.1')
            )
        );
    }

    public function testParsesIntegersOutsideOfTheIntRangeAsFloats()
    {
        $parser = new JsonParser();

        foreach (array('0', '-0', '1', '-1', (string) PHP_INT_MAX, (string) ~PHP_INT_MAX) as $json) {
            $this->assertSame(json_decode($json), $parser->parse($json), $json);
        }

        foreach (array('9223372036854775808', '-9223372036854775809', '12345678901234567890', '1' . str_repeat('0', 30), '2147483648', '-2147483649') as $json) {
            $this->assertSame(json_decode($json), $parser->parse($json), $json);
        }

        $json = '{"id": 18446744073709551615, "ids": [9223372036854775807, 9223372036854775808]}';
        $this->assertEquals(json_decode($json), $parser->parse($json));
    }

    public function testParseToArray()
    {
        $parser = new JsonParser();

        $json = '{"one":"a", "two":{"three": "four"}, "": "empty"}';
        $result = $parser->parse($json, JsonParser::PARSE_TO_ASSOC);
        $this->assertSame(json_decode($json, true), $result);
    }

    public function testFileValidUTF8()
    {
        try {
            $parser = new JsonParser();
            $string = $parser->parse(
                (string) file_get_contents(dirname(__FILE__) .'/validutf8.json'),
                JsonParser::VALIDATE_UTF8_ENCODING
            );
            $this->assertEquals($string, "abcdé");
        } catch (InvalidEncodingException $e) {
            $this->fail('validutf8.json file should pass validation.');
        }
    }

    public function testFileNonValidUTF8()
    {
        try {
            $parser = new JsonParser();
            $parser->parse(
                (string) file_get_contents(dirname(__FILE__) .'/nonvalidutf8.json'),
                JsonParser::VALIDATE_UTF8_ENCODING
            );
            $this->fail('nonvalidutf8.json file should not pass validation.');
        } catch (InvalidEncodingException $e) {
            $this->assertContains('Non-UTF8 character found', $e->getMessage());
        }
    }

    public function testFileWithBOM()
    {
        try {
            $parser = new JsonParser();
            $parser->parse((string) file_get_contents(dirname(__FILE__) .'/bom.json'));
            $this->fail('BOM should be detected');
        } catch (ParsingException $e) {
            $this->assertContains('BOM detected', $e->getMessage());
        }
    }

    public function testLongString()
    {
        $parser = new JsonParser();

        $json = '{"k":"' . str_repeat("a\\n", 10000) . '"}';
        $this->assertEquals(json_decode($json), $parser->parse($json));
    }

    public function testParseNoneTerminatingString()
    {
        $parser = new JsonParser();

        try {
            $this->assertEquals('', $parser->parse('{"'));
        } catch (ParsingException $e) {
            $this->assertContains('Invalid string, it appears you forgot to terminate a string', $e->getMessage());
        }
    }

    /**
     * @dataProvider provideStringsWithComments
     * @param string $withComment
     * @param string $valid
     */
    public function testParsesJsonStringWithComments($withComment, $valid)
    {
        $parser = new JsonParser();
        $this->assertNotNull($parser->lint($withComment));
        $this->assertNull($parser->lint($withComment, JsonParser::ALLOW_COMMENTS));

        $this->assertEquals(json_decode($valid), $parser->parse($withComment, JsonParser::ALLOW_COMMENTS));
    }

    public function provideStringsWithComments()
    {
        $json = array(
            '["a", "sdfsd"]//test' => '["a", "sdfsd"]',
            '[/*"a",*/ "sdfsd"]//' => '["sdfsd"]',
            '["a", "sdf//sd"]/**/' => '["a", "sdf//sd"]',
            '/**/{/*"":*/"g":"foo"}' => '{"g":"foo"}',
            '{"a":"b"}//, "b":"c"}' => '{"a":"b"}',
        );

        $strings = array();
        foreach ($json as $withComment => $valid) {
            $strings[] = array($withComment, $valid);
        }

        $strings[] = array(
            file_get_contents(dirname(__FILE__) .'/with-comments.json'),
            file_get_contents(dirname(__FILE__) .'/without-comments.json')
        );

        return $strings;
    }
}
