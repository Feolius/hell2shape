<?php

namespace Feolius\Hell2Shape\Lexer;

/**
 * Reverses the escaping applied by {@see Preprocessor::process()}.
 *
 * After the Lexer has tokenised the preprocessed input, every T_STRING token
 * still carries the escaped form of its value (e.g. `string(4) "a\"b"`).
 * This class walks the token list and, for each T_STRING token, strips the
 * backslash escapes that were introduced by the Preprocessor:
 *
 *   \\  →  \
 *   \"  →  "
 *
 * All other token types are passed through unchanged.
 */
final class Postprocessor
{
    /**
     * @param list<Token> $tokens
     * @return list<Token>
     */
    public function process(array $tokens): array
    {
        return array_map(fn (Token $token) => $this->unescapeToken($token), $tokens);
    }

    private function unescapeToken(Token $token): Token
    {
        if ($token->type !== Lexer::T_STRING) {
            return $token;
        }

        $value = $token->value;
        $openQuote = strpos($value, '"');

        if ($openQuote === false) {
            return $token;
        }

        $prefix = substr($value, 0, $openQuote + 1);   // e.g. 'string(4) "'
        $content = substr($value, $openQuote + 1, -1); // content between the outer quotes

        $unescaped = preg_replace_callback(
            '/\\\\([\\\\"])/',
            static fn (array $m): string => $m[1],
            $content
        );

        return new Token($token->type, $prefix . $unescaped . '"', $token->line, $token->column);
    }
}
