<?php

namespace Feolius\Hell2Shape\Tests\Lexer;

use Feolius\Hell2Shape\Lexer\Lexer;
use Feolius\Hell2Shape\Lexer\PostProcessor;
use Feolius\Hell2Shape\Lexer\Token;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PostProcessor::class)]
class PostProcessorTest extends TestCase
{
    #[DataProvider('processDataProvider')]
    public function testProcess(array $input, array $expected): void
    {
        $postprocessor = new PostProcessor();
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

            // --- Column correction tests ---

            'column of token after escaped string on same line is corrected' => [
                // Preprocessed: string(3) "a\"b"  (16 chars, 1 extra backslash)
                // Token after it on the same line has its column shifted by 1.
                'input' => [
                    new Token(Lexer::T_STRING, 'string(3) "a\"b"', 1, 1),
                    new Token(Lexer::T_WS, ' ', 1, 17),
                ],
                'expected' => [
                    new Token(Lexer::T_STRING, 'string(3) "a"b"', 1, 1),
                    new Token(Lexer::T_WS, ' ', 1, 16),
                ],
            ],
            'column offset resets on new line' => [
                // The escaped string is on line 1; the token on line 2 must not be affected.
                'input' => [
                    new Token(Lexer::T_STRING, 'string(3) "a\"b"', 1, 1),
                    new Token(Lexer::T_INT, 'int(5)', 2, 3),
                ],
                'expected' => [
                    new Token(Lexer::T_STRING, 'string(3) "a"b"', 1, 1),
                    new Token(Lexer::T_INT, 'int(5)', 2, 3),
                ],
            ],
            'column correction is cumulative for two escaped strings on same line' => [
                // First  string(1) "\""  = 14 preprocessed chars, 13 unescaped → offset +1
                // Second string(1) "\""  same → offset +1 again = 2 total
                'input' => [
                    new Token(Lexer::T_STRING, 'string(1) "\""', 1, 1),
                    new Token(Lexer::T_WS, ' ', 1, 15),
                    new Token(Lexer::T_STRING, 'string(1) "\""', 1, 16),
                    new Token(Lexer::T_WS, ' ', 1, 30),
                ],
                'expected' => [
                    new Token(Lexer::T_STRING, 'string(1) """', 1, 1),
                    new Token(Lexer::T_WS, ' ', 1, 14),
                    new Token(Lexer::T_STRING, 'string(1) """', 1, 15),
                    new Token(Lexer::T_WS, ' ', 1, 28),
                ],
            ],
            'tokens before escaped string on same line are not affected' => [
                // The T_WS comes before the T_STRING; offset is still 0 at that point.
                'input' => [
                    new Token(Lexer::T_WS, ' ', 1, 1),
                    new Token(Lexer::T_STRING, 'string(3) "a\"b"', 1, 2),
                ],
                'expected' => [
                    new Token(Lexer::T_WS, ' ', 1, 1),
                    new Token(Lexer::T_STRING, 'string(3) "a"b"', 1, 2),
                ],
            ],
            'multi-line string: only last-line extra chars affect column offset' => [
                // Content (escaped): "a\n\""  →  unescaped: "a\n""
                // Last line escaped:  \"  (2 chars)
                // Last line unescaped: "  (1 char)  → 1 extra char on last line
                // The T_WS that follows on the same last line must be corrected by 1.
                'input' => [
                    new Token(Lexer::T_STRING, "string(3) \"a\na\n\\\"\"", 1, 1),
                    new Token(Lexer::T_WS, ' ', 3, 3),
                ],
                'expected' => [
                    new Token(Lexer::T_STRING, "string(3) \"a\na\n\"\"", 1, 1),
                    new Token(Lexer::T_WS, ' ', 3, 2),
                ],
            ],
            'multi-line string: escape on first line only does not affect last-line offset' => [
                // Content (escaped): "\"a\nb"  →  unescaped: ""a\nb"
                // Last line escaped:  b"  (2 chars)
                // Last line unescaped: b"  (2 chars)  → 0 extra chars on last line
                // The T_WS that follows on the same last line must NOT be corrected.
                'input' => [
                    new Token(Lexer::T_STRING, "string(3) \"\\\"a\nb\"", 1, 1),
                    new Token(Lexer::T_WS, ' ', 2, 4),
                ],
                'expected' => [
                    new Token(Lexer::T_STRING, "string(3) \"\"a\nb\"", 1, 1),
                    new Token(Lexer::T_WS, ' ', 2, 4),
                ],
            ],
        ];
    }
}
