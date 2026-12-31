<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown;

/**
 * Escapes text which would start a list, a blockquote, a code block, a table or a thematic break at the beginning of a line
 *
 * @internal
 */
final class LineStart
{
    /**
     * Set on the configuration while an element is converted: whether its lines can't be escaped as a whole, either
     * because a block-level element somewhere inside has Markdown of its own, or because it starts in an HTML block
     */
    public const IS_LEFT_AS_IT_IS = '__INTERNAL_is_left_as_it_is';

    public static function escape(string $line): string
    {
        $line = self::escapeFirstCharacters($line);
        $line = self::escapeOtherCharactersRegex($line);

        return $line;
    }

    /**
     * Whether a thematic break or the underline of a heading comes last, with a blank line after it. Without that, it
     * could make a table along with the line before it.
     */
    public static function endsInDashes(string $markdown): bool
    {
        $content = \rtrim($markdown);
        if (\strpos($markdown, "\n\n", \strlen($content)) === false) {
            return false;
        }

        // Any `>` are from blockquotes
        return \preg_match('~^\n?[ \t>]*+-++\z~', (string) \substr($content, (int) \strrpos($content, "\n"))) === 1;
    }

    /**
     * Whether some parsers would take the line for the start of a block, or the underline of a heading or table
     */
    public static function mightStartBlock(string $line): bool
    {
        if (\preg_match('~^\s*+(?:[#>=:|\[]|`{3}|\~{3}|\d++[.)]|[-+*_]++(?:[\s|:]|\z))~', $line) === 1) {
            return true;
        }

        return \preg_match('~^\s*+<(?!br>)(/?+[A-Za-z][A-Za-z0-9-]*+|)~', $line, $matches) === 1 && RawHtml::mightStartBlock(\ltrim($matches[1], '/'));
    }

    private static function escapeFirstCharacters(string $line): string
    {
        $escapable = [
            '>',
            '- ',
            '+ ',
            '--',
            '~~~',
            '---',
            '- - -',
        ];

        // On its own, either would be an empty list item
        if (\in_array(\trim($line), ['-', '+'], true)) {
            return '\\' . \ltrim($line);
        }

        foreach ($escapable as $i) {
            if (\strpos(\ltrim($line), $i) === 0) {
                // Found a character that must be escaped, adding a backslash before
                return '\\' . \ltrim($line);
            }
        }

        return $line;
    }

    private static function escapeOtherCharactersRegex(string $line): string
    {
        $regExs = [
            // Match numbers ending on ')' or '.' that are at the beginning of the line.
            // They will be escaped if immediately followed by a space or newline.
            // Any further in, it's a list inside of an item.
            '/^ {0,3}+[0-9]+(?=(\)|\.)( |$))/',
            // A line such as `:-` would make a table out of the one before it, in parsers which support them
            '/^\s*+(?=:-++:?\s*+$|-++:\s*+$)/',
        ];

        foreach ($regExs as $i) {
            if (! \preg_match($i, $line, $match)) {
                continue;
            }

            // Matched an escapable character, adding a backslash on the string before the offending character
            $line = \substr_replace($line, '\\', \strlen($match[0]), 0);
        }

        return $line;
    }
}
