<?php

namespace Feolius\Hell2Shape\Lexer;

/**
 * Reverses the escaping applied by {@see PreProcessor::process()}.
 *
 * After the Lexer has tokenised the preprocessed input, every T_STRING token
 * still carries the escaped form of its value (e.g. `string(4) "a\"b"`).
 * This class walks the token list and, for each T_STRING token:
 *
 *  1. Strips the backslash escapes introduced by the Preprocessor:
 *       \\  →  \
 *       \"  →  "
 *
 *  2. Restores the correct $column value.
 *     The Preprocessor may have inserted extra backslash characters inside
 *     string content, making the preprocessed input longer than the original.
 *     Because the Lexer measures columns against the preprocessed input, any
 *     token that appears after an escaped string on the same line will have
 *     its column shifted forward by the number of extra characters that were
 *     inserted.  This class tracks that cumulative shift ($columnOffset) and
 *     subtracts it from every token's column.
 *
 *     Rules for maintaining $columnOffset:
 *       - Whenever a token's line number differs from the previous token's
 *         line, the offset is reset to 0 (the previous line's escaping is
 *         irrelevant on the new line).
 *       - For a single-line T_STRING the offset grows by the number of extra
 *         chars added to that line.
 *       - For a multi-line T_STRING only the last line matters for subsequent
 *         tokens; the offset is therefore *replaced* (not accumulated) with
 *         the extra chars on the last line of the string.
 *
 * All other token types are passed through with only their column corrected.
 */
final class PostProcessor
{
    /**
     * @param list<Token> $tokens
     * @return list<Token>
     */
    public function process(array $tokens): array
    {
        $columnOffset = 0;
        $currentLine = 1;
        $result = [];

        foreach ($tokens as $token) {
            // When the token is on a new line, the accumulated offset from the
            // previous line no longer applies.
            if ($token->line !== $currentLine) {
                $columnOffset = 0;
                $currentLine = $token->line;
            }

            if ($token->type !== Lexer::T_STRING) {
                $result[] = $columnOffset > 0 ?
                    new Token($token->type, $token->value, $token->line, $token->column - $columnOffset) : $token;
                continue;
            }

            // Unescape the string value and correct the start column.
            $unescapedToken = $this->unescapeToken($token);
            $correctedColumn = $token->column - $columnOffset;

            $isMultiLine = str_contains($token->value, "\n");

            // We only care about the last line of the token because that is
            // the line on which subsequent tokens (if any) will appear.
            $escapedLastLine = $isMultiLine
                ? substr($token->value, strrpos($token->value, "\n") + 1)
                : $token->value;
            $unescapedLastLine = $isMultiLine
                ? substr($unescapedToken->value, strrpos($unescapedToken->value, "\n") + 1)
                : $unescapedToken->value;

            $extraOnLastLine = mb_strlen($escapedLastLine) - mb_strlen($unescapedLastLine);

            // For a multi-line string the previous offset belonged to an earlier
            // line; replace it entirely with the extra chars on the last line.
            // For a single-line string simply accumulate.
            $columnOffset = $isMultiLine ? $extraOnLastLine : $columnOffset + $extraOnLastLine;
            // Track the last line of this token so that the line-change detection
            // at the top of the loop does not incorrectly reset the offset when
            // the very next token appears on the last line of a multi-line string.
            $currentLine = $isMultiLine
                ? $token->line + substr_count($token->value, "\n")
                : $token->line;

            $result[] = new Token($token->type, $unescapedToken->value, $token->line, $correctedColumn);
        }

        return $result;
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
            static fn(array $m): string => $m[1],
            $content
        );

        return new Token($token->type, $prefix.$unescaped.'"', $token->line, $token->column);
    }
}
