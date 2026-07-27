<?php

namespace Feolius\Hell2Shape\Lexer;

/**
 * Rewrites raw var_dump() output so that every `string(N) "..."` segment
 * becomes unambiguous for the Lexer's regex-based tokenizer.
 *
 * var_dump() reports the byte length (N) of a string right before its
 * content, but does nothing to escape double quotes, backslashes or
 * newlines that happen to appear inside that content. This means a string
 * value can itself contain text that looks exactly like another token
 * (e.g. `["foo"]=> string(3) "bar`), which makes naive quote-matching
 * regexes ambiguous.
 *
 * This class uses the declared byte length N as the source of truth: it
 * reads exactly N raw bytes after the opening quote as the literal string
 * content, regardless of what it looks like, and then escapes any
 * backslash and double quote characters found within it. The result is a
 * string where every `string(N) "..."` segment has properly escaped
 * content, and its real closing quote can be found unambiguously.
 */
final class Preprocessor
{
    private const string PATTERN = '/string\((\d+)\) "/';

    public function process(string $input): string
    {
        $result = '';
        $cursor = 0;
        $inputLen = strlen($input);

        while ($cursor < $inputLen && preg_match(self::PATTERN, $input, $matches, PREG_OFFSET_CAPTURE, $cursor)) {

            [$prefix, $offset] = $matches[0];
            $length = (int)$matches[1][0];
            $contentStart = $offset + strlen($prefix);

            $result .= substr($input, $cursor, $contentStart - $cursor);

            $content = substr($input, $contentStart, $length);
            $escapedContent = str_replace(['\\', '"'], ['\\\\', '\\"'], $content);

            $result .= $escapedContent;

            $cursor = $contentStart + $length;
        }

        $result .= substr($input, $cursor);

        return $result;
    }
}
