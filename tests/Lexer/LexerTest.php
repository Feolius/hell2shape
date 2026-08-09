<?php

namespace Feolius\Hell2Shape\Tests\Lexer;

use Feolius\Hell2Shape\Helper\VarDumper;
use Feolius\Hell2Shape\Lexer\Lexer;
use Feolius\Hell2Shape\Lexer\Token;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class A
{
    public string $prop;

    private readonly int $интProp;

    private $obj;

    public function __construct(
        protected int $prop2
    ) {
        $this->интProp = PHP_INT_MAX;
        $this->obj = new class() {
            private string $test = 'sfsd';
        };
    }
}

class BBвап
{
    private string $prop;

    public $pubProp;

    protected A $a;

    private readonly string $strProp;

    public function __construct()
    {
        $this->prop = 'bb';
    }

    public function getProp(): int
    {
        return $this->prop;

    }
}

class Inherited extends BBвап
{
    public function __construct(
        A $a
    ) {
        parent::__construct();
        $this->a = $a;
    }
}

#[CoversClass(\Feolius\Hell2Shape\Lexer\Lexer::class)]
class LexerTest extends TestCase
{
    #[DataProvider('sequenceDataProvider')]
    public function testTokenizeSequenceIsCorrect(string $input, array $tokenTypes): void
    {
        $lexer = new Lexer();
        $tokens = $lexer->tokenize($input);
        $resultTokenTypes = array_map(fn(Token $t) => $t->type, $tokens);
        self::assertEquals($tokenTypes, $resultTokenTypes);

    }

    public static function sequenceDataProvider(): array
    {
        return [
            ['[5]=>int(10)', [Lexer::T_INT_KEY, Lexer::T_ARROW, Lexer::T_INT, Lexer::T_END]],
            [<<<'END'
array(14) {
  ["a"]=>
  object(Playground\A)#1 (3) {
    ["prop"]=>
    string(4) "prop"
END, [Lexer::T_ARRAY, Lexer::T_WS, Lexer::T_OPEN_BRACE, Lexer::T_NEWLINE, Lexer::T_WS, Lexer::T_STRING_KEY, Lexer::T_ARROW,
                Lexer::T_NEWLINE, Lexer::T_WS, Lexer::T_OBJECT, Lexer::T_WS, Lexer::T_OPEN_BRACE, Lexer::T_NEWLINE,
                Lexer::T_WS, Lexer::T_STRING_KEY, Lexer::T_ARROW, Lexer::T_NEWLINE, Lexer::T_WS, Lexer::T_STRING, Lexer::T_END]],
        ];

    }

    public function testTokenizeOffsetIsCorrect(): void
    {
        $input = <<<'END'
array(1) {
  ["prop"]=>
    string(4) "prop"
}
END;

        $lexer = new Lexer();
        $tokens = $lexer->tokenize($input);
        self::assertEquals(Lexer::T_ARRAY, $tokens[0]->type);
        self::assertEquals($tokens[0]->line, 1);
        self::assertEquals($tokens[0]->column, 1);

        self::assertEquals($tokens[2]->type, Lexer::T_OPEN_BRACE);
        self::assertEquals($tokens[2]->line, 1);
        self::assertEquals($tokens[2]->column, 10);

        self::assertEquals($tokens[5]->type, Lexer::T_STRING_KEY);
        self::assertEquals($tokens[5]->line, 2);
        self::assertEquals($tokens[5]->column, 3);

        self::assertEquals($tokens[9]->type, Lexer::T_STRING);
        self::assertEquals($tokens[9]->line, 3);
        self::assertEquals($tokens[9]->column, 5);
    }

    public function testStringWithDoubleQuoteAndBackslash(): void
    {
        $input = VarDumper::dump('path\\"quoted"');
        $lexer = new Lexer();
        $tokens = $lexer->tokenize($input);

        $stringToken = $tokens[0];
        self::assertEquals(Lexer::T_STRING, $stringToken->type);
        self::assertStringContainsString('path\\"quoted"', $stringToken->value);
    }

    public function testStringWithNoNewlineAfterClosingQuote(): void
    {
        // The old regex required the closing " to be followed by \n or end-of-string.
        // This inline input has a string token NOT at end of input and NOT followed by
        // a newline — it is followed by a space and another token on the same line.
        // With the old pattern this would fail to tokenize; with the new one it works.
        $input = 'string(5) "hello" string(5) "world"';
        $lexer = new Lexer();
        $tokens = $lexer->tokenize($input);

        $types = array_map(fn(Token $t) => $t->type, $tokens);
        self::assertEquals([Lexer::T_STRING, Lexer::T_WS, Lexer::T_STRING, Lexer::T_END], $types);
        self::assertStringContainsString('hello', $tokens[0]->value);
        self::assertStringContainsString('world', $tokens[2]->value);
    }

    public function testComplexArray(): void
    {
        $a = new A(5);
        $b = new BBвап();
        $testArr = [1, 2, 3, $b];
        unset($testArr[1]);
        $inh = new Inherited($a);

        $stdObj = new \stdClass();
        $stdObj->prop = 5;
        $stdObj->prop2 = $inh;
        $f = fopen("php://stdin", "r");
        $input = VarDumper::dump([
            'a' => $a,
            5 => 5,
            'resource' => $f,
            'test_int' => 5,
            'text_negative_int' => -5,
            'test_float' => 7.9999999999999991118,
            'test_negative_float' => -7.9999999999999991118,
            'test_float_with_no_decimal' => (float)100,
            'test_arr' => $testArr,
            'empty_array' => [],
            'test_std' => $stdObj,
            'test_obj' => (object)"gdfg",
            'test_bool' => true,
            'test_null' => null,
            'test_false' => false,
            'test_true' => true,
            "test_string" => "bal\ndfgdfg",
            "test_string_with_double_quote" => 'fgfd"sdf',
            "key with spaces & \\other shit %^&*()\"#$" => '',
        ]);
        $lexer = new Lexer();
        $tokens = $lexer->tokenize($input);
        $last = current(array_slice($tokens, -1));
        self::assertEquals(Lexer::T_END, $last->type);
    }
}
