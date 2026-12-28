<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown;

/**
 * @internal
 */
final class Backticks
{
    /**
     * Parsers take a longer run of backticks for text rather than the start of a code span. The limit of cmark is 80, but
     * others have a lower one, such as md4c.
     */
    public const MAX_SPAN_DELIMITER_LENGTH = 31;

    /**
     * cmark ends a code block with a longer fence at any run of at least this many
     */
    public const MAX_FENCE_LENGTH = 255;

    public static function longestRun(string $content): int
    {
        return \max(self::runLengths($content) ?: [0]);
    }

    /**
     * Returns a fence which cannot be closed by anything inside of the given content, unless it's over the maximum length
     */
    public static function fenceFor(string $content): string
    {
        return \str_repeat('`', \max(3, self::longestRun($content) + 1));
    }

    /**
     * Wraps the content in a code span which cannot be closed by anything inside of the given content
     */
    public static function wrapSpan(string $content): string
    {
        // An empty span would leave behind an unmatched delimiter which could pair up with a later one
        if ($content === '') {
            return '';
        }

        $runLengths = \array_flip(self::runLengths($content));

        // A span is only closed by a run of exactly the same length as the one which opened it
        $length = 1;
        while (isset($runLengths[$length])) {
            $length++;
        }

        $delimiter = \str_repeat('`', $length);

        // Keep backticks at the edges of the content from merging into the delimiters,
        // and spaces at both edges from being taken as this same padding
        if ($content[0] === '`' || \substr($content, -1) === '`' || ($content[0] === ' ' && \substr($content, -1) === ' ' && \trim($content, ' ') !== '')) {
            $content = ' ' . $content . ' ';
        }

        return $delimiter . $content . $delimiter;
    }

    /**
     * Keeps literal backticks from pairing up with the delimiter of a code span.
     *
     * An entity is used because backslashes aren't always escaped, so one could undo a backslash escape.
     */
    public static function escapeText(string $text): string
    {
        // A line break in an attribute value would also start a new line in the Markdown
        return \str_replace(['`', "\r\n", "\r", "\n"], ['&#96;', ' ', ' ', ' '], $text);
    }

    /**
     * @return int[]
     */
    private static function runLengths(string $content): array
    {
        \preg_match_all('/`+/', $content, $matches);

        return \array_map('strlen', $matches[0]);
    }
}
