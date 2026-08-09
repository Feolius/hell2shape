<?php

namespace Feolius\Hell2Shape\Tests\Lexer;

use Feolius\Hell2Shape\Lexer\PreProcessor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PreProcessor::class)]
class PreProcessorTest extends TestCase
{
    #[DataProvider('processDataProvider')]
    public function testProcess(string $input, string $expected): void
    {
        $preprocessor = new PreProcessor();
        self::assertSame($expected, $preprocessor->process($input));
    }

    public static function processDataProvider(): array
    {
        return [
            'plain string, no special chars' => [
                'input' => <<<'END'
string(4) "test"
END,
                'expected' => <<<'END'
string(4) "test"
END,
            ],
            'string containing a double quote' => [
                'input' => <<<'END'
string(4) "a"b""
END,
                'expected' => <<<'END'
string(4) "a\"b\""
END,
            ],
            'string containing a backslash' => [
                'input' => <<<'END'
string(2) "a\b"
END,
                'expected' => <<<'END'
string(2) "a\\b"
END,
            ],
            'string containing text that looks like another token' => [
                'input' => <<<'END'
array(1) {
  ["govno"]=>
  string(46) "жопа"
  ["лох"]=>
  string(8) "тигр"
}
END,
                'expected' => <<<'END'
array(1) {
  ["govno"]=>
  string(46) "жопа\"
  [\"лох\"]=>
  string(8) \"тигр"
}
END,
            ],
            'multiple string occurrences, only some need escaping' => [
                'input' => <<<'END'
string(3) "foo"
string(7) "a"b\c"d"
string(3) "bar"
END,
                'expected' => <<<'END'
string(3) "foo"
string(7) "a\"b\\c\"d"
string(3) "bar"
END,
            ],
            'no string occurrences at all' => [
                'input' => <<<'END'
int(5)
END,
                'expected' => <<<'END'
int(5)
END,
            ],
            'empty string content' => [
                'input' => <<<'END'
string(0) ""
END,
                'expected' => <<<'END'
string(0) ""
END,
            ],
        ];
    }
}
