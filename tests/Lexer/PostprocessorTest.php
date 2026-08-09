<?php

namespace Feolius\Hell2Shape\Tests\Lexer;

use Feolius\Hell2Shape\Lexer\Lexer;
use Feolius\Hell2Shape\Lexer\Postprocessor;
use Feolius\Hell2Shape\Lexer\Token;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Postprocessor::class)]
class PostprocessorTest extends TestCase
{
    #[DataProvider('processDataProvider')]
    public function testProcess(array $input, array $expected): void
    {
        $postprocessor = new Postprocessor();
        $result = $postprocessor->process($input);

        self::assertCount(count($expected), $result);
        foreach ($expected as $i => $expectedToken) {
            self::assertSame($expectedToken->type, $result[$i]->type);
            self::assertSame($expectedToken->value, $result[$i]->value);
            self::assertSame($expectedToken->line, $result[$i]->line);
            self::assertSame($expectedToken->column, $result[$i]->column);
        }
    }

    public static function processDataProvider(): array
    {
        return [
            'empty token list' => [
                'input' => [],
                'expected' => [],
            ],
            'non-string token passes through unchanged' => [
                'input' => [
                    new Token(Lexer::T_INT, 'int(42)', 1, 1),
                ],
                'expected' => [
                    new Token(Lexer::T_INT, 'int(42)', 1, 1),
                ],
            ],
            'string token with no escaping is unchanged' => [
                'input' => [
                    new Token(Lexer::T_STRING, 'string(4) "test"', 1, 1),
                ],
                'expected' => [
                    new Token(Lexer::T_STRING, 'string(4) "test"', 1, 1),
                ],
            ],
            'string token with escaped double quote' => [
                'input' => [
                    new Token(Lexer::T_STRING, 'string(4) "a\\"b\\""', 1, 1),
                ],
                'expected' => [
                    new Token(Lexer::T_STRING, 'string(4) "a"b""', 1, 1),
                ],
            ],
            'string token with escaped backslash' => [
                'input' => [
                    new Token(Lexer::T_STRING, 'string(2) "a\\\\b"', 1, 1),
                ],
                'expected' => [
                    new Token(Lexer::T_STRING, 'string(2) "a\\b"', 1, 1),
                ],
            ],
            'string token with both escaped backslash and escaped quote' => [
                'input' => [
                    new Token(Lexer::T_STRING, 'string(7) "a\\"b\\\\c\\"d"', 1, 1),
                ],
                'expected' => [
                    new Token(Lexer::T_STRING, 'string(7) "a"b\\c"d"', 1, 1),
                ],
            ],
            'escaped backslash followed by escaped quote (original was \")' => [
                'input' => [
                    new Token(Lexer::T_STRING, 'string(2) "\\\\\\""', 1, 1),
                ],
                'expected' => [
                    new Token(Lexer::T_STRING, 'string(2) "\\""', 1, 1),
                ],
            ],
            'empty string token' => [
                'input' => [
                    new Token(Lexer::T_STRING, 'string(0) ""', 1, 1),
                ],
                'expected' => [
                    new Token(Lexer::T_STRING, 'string(0) ""', 1, 1),
                ],
            ],
            'mixed token list: only string tokens are unescaped' => [
                'input' => [
                    new Token(Lexer::T_ARRAY, 'array(1)', 1, 1),
                    new Token(Lexer::T_OPEN_BRACE, '{', 1, 9),
                    new Token(Lexer::T_STRING_KEY, '["key"]', 2, 3),
                    new Token(Lexer::T_ARROW, '=>', 2, 10),
                    new Token(Lexer::T_STRING, 'string(5) "a\"b\""', 2, 13),
                    new Token(Lexer::T_CLOSE_BRACE, '}', 3, 1),
                ],
                'expected' => [
                    new Token(Lexer::T_ARRAY, 'array(1)', 1, 1),
                    new Token(Lexer::T_OPEN_BRACE, '{', 1, 9),
                    new Token(Lexer::T_STRING_KEY, '["key"]', 2, 3),
                    new Token(Lexer::T_ARROW, '=>', 2, 10),
                    new Token(Lexer::T_STRING, 'string(5) "a"b""', 2, 13),
                    new Token(Lexer::T_CLOSE_BRACE, '}', 3, 1),
                ],
            ],
            'line and column are preserved after unescaping' => [
                'input' => [
                    new Token(Lexer::T_STRING, 'string(3) "a\""', 5, 12),
                ],
                'expected' => [
                    new Token(Lexer::T_STRING, 'string(3) "a""', 5, 12),
                ],
            ],
        ];
    }
}
