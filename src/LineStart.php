<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown;

/**
 * Escapes text which would start a list, a blockquote, a code block or a thematic break at the beginning of a line
 *
 * @internal
 */
final class LineStart
{
    /**
     * Set on the configuration while an element is converted: whether it has a block-level element somewhere inside,
     * whose own Markdown would be broken by escaping its lines
     */
    public const CONTAINS_BLOCK = '__INTERNAL_contains_block';

    public static function escape(string $line): string
    {
        $line = self::escapeFirstCharacters($line);
        $line = self::escapeOtherCharactersRegex($line);

        return $line;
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
            '/^[0-9]+(?=(\)|\.)( |$))/',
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
