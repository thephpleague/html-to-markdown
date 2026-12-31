<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown;

/**
 * Looks at what has already been output before an element which is about to be converted.
 *
 * Elements are converted in document order, so everything before one has already been replaced by its Markdown.
 *
 * @internal
 */
final class PrecedingMarkdown
{
    /**
     * Set on the configuration during a conversion: which of `~`, `*` and `_` have been output, other than in code or
     * a link's URL, since the start of the paragraph, heading or list item, `]` after a link which might not be one, and
     * `[` after one at the start of a line. A backtick is one in a <script> or <style>, in a list with an empty item.
     */
    public const DELIMITERS = '__INTERNAL_preceding_delimiters';

    /**
     * How many siblings are looked at before giving up, which has to be counted across every level when looking further
     * up, as each of many nested elements could otherwise have a long run of its own
     */
    public const MAX_SIBLINGS = 100;

    private const MAX_WORD_LENGTH = 1000;

    /**
     * Has to be even, and more than the length of a word
     */
    private const MAX_RUN_LENGTH = 1024;

    /**
     * Leaves out whatever can't make a difference to anything here, as many elements can come after the same long value.
     *
     * That's anything but the run of whitespace or backslashes at the end, and a little of what's before it. In a long run,
     * only where the last newlines are and whether the number of backslashes is even matter.
     */
    public static function shorten(string $markdown): string
    {
        if (\strlen($markdown) <= 2 * self::MAX_RUN_LENGTH) {
            return $markdown;
        }

        $before = \rtrim($markdown, \substr($markdown, -1) === '\\' ? '\\' : " \t\n\r\0\x0B");
        $run    = (string) \substr($markdown, \strlen($before));
        if (\strlen($run) > self::MAX_RUN_LENGTH) {
            $run = \preg_replace('/[ \t]{3,}+/', '  ', $run) ?? $run;
        }

        if (\strlen($run) > self::MAX_RUN_LENGTH) {
            $run = (string) \substr($run, -(self::MAX_RUN_LENGTH + \strlen($run) % 2));
        }

        return (string) \substr($before, -self::MAX_RUN_LENGTH) . $run;
    }

    /**
     * Returns the last two characters output for the earlier siblings of the given element
     *
     * @param int $siblings How many siblings have been looked at so far
     */
    public static function getEndOfSiblings(ElementInterface $element, int &$siblings = 0): string
    {
        $markdown = '';
        foreach (self::getSiblingValues($element) as $value) {
            $markdown = $value . $markdown;
            if (\strlen($markdown) >= 2) {
                break;
            }

            // Past a long run of empty ones, it's just taken not to end in a blank line
            if (++$siblings > self::MAX_SIBLINGS) {
                return '  ';
            }
        }

        return (string) \substr($markdown, -2);
    }

    /**
     * Returns the last byte output before the given element, which can be outside of the inline elements it's in
     * but never in a preceding block. It's empty where nothing was output, or after a long run of empty siblings.
     *
     * @param int $length How many bytes to return at most
     */
    public static function getEndOfInlineContent(ElementInterface $element, int $length = 1): string
    {
        $markdown = '';
        $siblings = 0;
        for ($node = $element; $node !== null && ! RawHtml::isBlockTag($node->getTagName()); $node = $node->getParent()) {
            foreach (self::getSiblingValues($node) as $value) {
                $markdown = (string) \substr($value, -$length) . $markdown;
                if (\strlen($markdown) >= $length || ++$siblings > self::MAX_SIBLINGS) {
                    return (string) \substr($markdown, -$length);
                }
            }
        }

        return $markdown;
    }

    /**
     * Whether anything other than whitespace has been output for the nearest earlier siblings of the given element
     *
     * @param int $siblings How many siblings have been looked at so far, which is over the maximum after giving up
     */
    public static function hasContent(ElementInterface $element, int &$siblings = 0): bool
    {
        foreach (self::getSiblingValues($element) as $value) {
            if (\trim($value) !== '') {
                return true;
            }

            if (++$siblings > self::MAX_SIBLINGS) {
                break;
            }
        }

        return false;
    }

    /**
     * Whether the Markdown output for the earlier siblings of the given element ends in a blank line
     */
    public static function endsInBlankLine(ElementInterface $element): bool
    {
        $markdown = '';
        $siblings = 0;
        foreach (self::getSiblingValues($element) as $value) {
            $markdown = $value . $markdown;
            // Past a long run of whitespace, it's just taken to follow something, as many elements could look at the same one
            if (\trim($value) !== '' || ++$siblings > self::MAX_SIBLINGS || \strlen($markdown) > self::MAX_RUN_LENGTH) {
                break;
            }
        }

        return (\strlen($markdown) > self::MAX_RUN_LENGTH || \trim($markdown) !== '') && \preg_match('/\n[ \t]*\n[ \t]*$/', $markdown) === 1;
    }

    /**
     * Whether at least that many spaces have been output right before the element, inside or outside of what it is in, up to
     * anything with one of the given tags. Past a long run of empty siblings, it's just taken to be the case.
     *
     * @param array<string, mixed> $boundaries Tags as keys
     */
    public static function endsInSpaces(ElementInterface $element, int $count, array $boundaries): bool
    {
        $siblings = 0;
        for ($node = $element; $node !== null && ! isset($boundaries[$node->getTagName()]); $node = $node->getParent()) {
            foreach (self::getSiblingValues($node) as $value) {
                $text   = \rtrim($value, ' ');
                $count -= \strlen($value) - \strlen($text);
                if ($text !== '' || $count <= 0) {
                    return $count <= 0;
                }

                if (++$siblings > self::MAX_SIBLINGS) {
                    return true;
                }
            }
        }

        return $count <= 0;
    }

    /**
     * Whether nothing but whitespace might have been output since the last newline, inside or outside of what the element
     * is in, up to anything with one of the given tags
     *
     * @param array<string, mixed> $boundaries Tags as keys
     */
    public static function endsInNewline(ElementInterface $element, array $boundaries): bool
    {
        $siblings = 0;
        for ($node = $element; $node !== null && ! isset($boundaries[$node->getTagName()]); $node = $node->getParent()) {
            foreach (self::getSiblingValues($node) as $value) {
                $value = \rtrim($value, " \t\r\0\x0B\x0C");
                if ($value !== '') {
                    // A break kept as HTML can still be turned back into a line break, or taken out
                    return \substr($value, -1) === "\n" || \substr($value, -4) === '<br>';
                }

                if (++$siblings > self::MAX_SIBLINGS) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Whether whatever is output next could be the first thing on its line other than the markers of lists and quotes, or
     * null if that's up to what the element is in, as nothing else has been output for its earlier siblings
     *
     * @param int $siblings How many siblings have been looked at so far
     */
    public static function isFirstOnLine(ElementInterface $element, int &$siblings): ?bool
    {
        foreach (self::getSiblingValues($element) as $value) {
            // Older versions of libxml leave most control characters out of the final output
            $value = \rtrim($value, "\x00..\x09\x0B..\x20>*+-0..9.):\\");
            if ($value !== '') {
                // A break kept as HTML can still be turned back into a line break, or taken out
                return \substr($value, -1) === "\n" || \substr($value, -4) === '<br>';
            }

            if (++$siblings > self::MAX_SIBLINGS) {
                return true;
            }
        }

        return null;
    }

    /**
     * Whether nothing has been output yet for the rows of the table which the element is in, or it's in no table at all
     */
    public static function isInFirstRow(ElementInterface $element): bool
    {
        $siblings = 0;
        for ($node = $element; $node !== null && $node->getTagName() !== 'table'; $node = $node->getParent()) {
            if (\in_array($node->getTagName(), ['tr', 'thead', 'tbody', 'tfoot'], true) && self::hasContent($node, $siblings)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether a code span output next would have its delimiter merged with a backtick, or escaped by a backslash
     */
    public static function endsInDelimiterHazard(ElementInterface $element): bool
    {
        [$backslashes, $last] = self::getEnd($element);

        return $backslashes % 2 === 1 || ($backslashes === 0 && $last === '`');
    }

    /**
     * Whether a code span output next would come right after a backslash which is escaped itself, as some parsers don't
     * check for that, and take the delimiter for text
     */
    public static function endsInEscapedBackslash(ElementInterface $element): bool
    {
        $backslashes = self::getEnd($element)[0];

        return $backslashes > 0 && $backslashes % 2 === 0;
    }

    /**
     * Whether a code span output next would have its delimiter taken for text along with a `~`, as some parsers do
     */
    public static function endsInTilde(ElementInterface $element): bool
    {
        return self::getEnd($element) === [0, '~'];
    }

    /**
     * Whether whatever is output next would come right after one or more `~` which are the first thing on the line
     */
    public static function hasOnlyTildesOnLine(ElementInterface $element): bool
    {
        $hasTilde = false;
        $siblings = 0;
        for ($node = $element; $node !== null; $node = $node->getParent()) {
            foreach (self::getSiblingValues($node) as $value) {
                $hasTilde = $hasTilde || \substr($value, -1) === '~';
                if (! $hasTilde && $value !== '') {
                    return false;
                }

                $before = \rtrim($value, " \t~");
                if ($before !== '') {
                    return \substr($before, -1) === "\n";
                }

                if (++$siblings > self::MAX_SIBLINGS) {
                    return $hasTilde;
                }
            }
        }

        return $hasTilde;
    }

    /**
     * Whether whatever is output next would be escaped by a backslash
     */
    public static function endsInEscape(ElementInterface $element): bool
    {
        return self::getEnd($element)[0] % 2 === 1;
    }

    /**
     * Whether nothing but whitespace and breaks has been output before the element inside of the emphasis which is that
     * many levels up. Those end up before its delimiter, which is only put there once everything in it has been converted.
     */
    public static function isAtStartOfEmphasis(ElementInterface $element, int $levels): bool
    {
        $siblings = 0;
        for ($node = $element; $node !== null && $levels > 0; $node = $node->getParent(), $levels--) {
            foreach (self::getSiblingValues($node) as $value) {
                if (\preg_match('~^(?:\s|<br>)*+\z~u', $value) !== 1) {
                    return false;
                }

                if (++$siblings > self::MAX_SIBLINGS) {
                    return true;
                }
            }
        }

        return true;
    }

    /**
     * Whether some parsers would take a code span output next for part of a URL or email address which starts in the text
     * before it. They turn those into links along with any Markdown in them, up to the next whitespace. Tags can also be
     * part of a URL if they're inside of brackets or quotes.
     *
     * @see https://github.github.com/gfm/#autolinks-extension-
     */
    public static function endsInUrl(ElementInterface $element, string $span): bool
    {
        $word = self::getEndOfWord($element);

        // These can come before an email address, but can't be part of one
        $mightBeEmail = $word !== null && \trim($word, '"\'([*_~') !== '' && \preg_match('/^[^\s<@]*+@[A-Za-z0-9_-]++\./', $span) === 1;

        return $word === null || $mightBeEmail || \preg_match('~://|www\.~i', $word) === 1;
    }

    /**
     * Whether the text about to be output has the delimiter anywhere after the start of a URL, which could be in the text
     * before it. Some parsers take the backslash which escapes the delimiter for part of the URL, but not the delimiter.
     */
    public static function hasDelimiterAfterUrl(ElementInterface $element, string $markdown, string $delimiter): bool
    {
        $word = self::getEndOfWord($element);
        if ($word === null) {
            return true;
        }

        return \preg_match('~://|www\.~i', $word . $markdown, $matches, PREG_OFFSET_CAPTURE) === 1
            && \strpos($markdown, $delimiter, \max(0, $matches[0][1] - \strlen($word))) !== false;
    }

    /**
     * Returns whatever has been output since the last whitespace, or from the end of the last code span, or null if that's too far back to tell
     */
    private static function getEndOfWord(ElementInterface $element): ?string
    {
        $isInsideLink = $element->isDescendantOf('a');
        $word         = '';
        $siblings     = 0;
        // The marker of a list item is always followed by a space
        for ($node = $element; $node !== null && $node->getTagName() !== 'li'; $node = $node->getParent()) {
            $isInsideLink = $isInsideLink && $node->isDescendantOf('a');
            foreach (self::getSiblingValues($node) as $value) {
                if ($siblings++ > self::MAX_SIBLINGS || \strlen($word) >= self::MAX_WORD_LENGTH) {
                    return null;
                }

                $end    = self::withoutLinks((string) \substr($value, -self::MAX_WORD_LENGTH));
                $length = \strcspn(\strrev($end), " \t\r\n\f\v`");
                $word   = (string) \substr($end, \strlen($end) - $length) . $word;
                // Links trim their contents, so whitespace at the start of one won't end the word
                if ($length < \strlen($end) && ! ($isInsideLink && \trim((string) \substr($end, 0, \strlen($end) - $length)) === '')) {
                    // Some parsers allow code in the middle of an email address
                    return \substr($end, -$length - 1, 1) === '`' ? '`' . $word : $word;
                }

                if (\strlen($value) > self::MAX_WORD_LENGTH) {
                    return null;
                }
            }
        }

        return \strlen($word) >= self::MAX_WORD_LENGTH ? null : $word;
    }

    /**
     * Leaves only the brackets of links and images, as nothing after one can be part of its URL
     *
     * A URL before one could take in its `[`, which makes its own URL part of the text, so its text can't end the word.
     * Any which might not be parsed as a link are kept, such as those with a line break, other brackets or a footnote, a URL
     * in their text which could take in the rest, a `~` which could be the end of a strikethrough, or a scheme such as
     * `javascript:` which some parsers don't allow.
     */
    private static function withoutLinks(string $markdown): string
    {
        $text        = '(?!\^)(?![^\[\]]*?(?:://|www\.))[^\[\]\\\\`<>\x7E\r\n]*+';
        $destination = '(?:(?=(?:https?|ftp|mailto|tel):)|(?![^/?#:()\s]*+:))[^\s()`<>\x7E]*+(?:\([^\s()`<>\x7E]*+\)[^\s()`<>\x7E]*+)*+';

        return \preg_replace('~(?<!\\\\)\[' . $text . '\]\(' . $destination . '\)~i', '[]', $markdown) ?? $markdown;
    }

    /**
     * Past a long run of siblings which are empty or only backslashes, it's taken to end in an unescaped backslash.
     * Where there isn't one, the space added can change how the line is laid out, but code and comments stay as they are.
     *
     * @return array{int, string} The number of backslashes output at the end, and the last character before them
     */
    private static function getEnd(ElementInterface $element): array
    {
        // Only a whole run of backslashes says whether the last one is itself escaped
        $backslashes = 0;
        $siblings    = 0;
        for ($node = $element; $node !== null; $node = $node->getParent()) {
            foreach (self::getSiblingValues($node) as $value) {
                [$count, $last] = self::countEndingBackslashes($value);
                $backslashes   += $count;
                if ($last !== '') {
                    return [$backslashes, $last];
                }

                if (++$siblings > self::MAX_SIBLINGS) {
                    return [1, ''];
                }
            }

            // Whatever this is inside of could still have Markdown of its own put here, such as `**`, so any backslashes
            // further up can't be relied on to escape this one, and are left out of the count
            if ($backslashes % 2 === 1) {
                break;
            }
        }

        return [$backslashes, ''];
    }

    /**
     * @return array{int, string} The number of backslashes at the end, and the last character before them
     */
    private static function countEndingBackslashes(string $value): array
    {
        $trimmed = \rtrim($value, '\\');

        return [\strlen($value) - \strlen($trimmed), (string) \substr($trimmed, -1)];
    }

    /**
     * @return iterable<string> The Markdown of each earlier sibling, nearest first
     */
    private static function getSiblingValues(ElementInterface $element): iterable
    {
        if ($element instanceof Element) {
            yield from $element->getPrecedingSiblingValues();

            return;
        }

        if ($element->isText()) {
            for ($sibling = $element->getPreviousSibling(); $sibling !== null; $sibling = $sibling->getPreviousSibling()) {
                if ($sibling->isText()) {
                    yield $sibling->getValue();
                }
            }

            return;
        }

        $parent = $element->getParent();
        if ($parent === null) {
            return;
        }

        // Without access to the node itself, it can only be assumed to be the first child not yet converted to text
        $values = [];
        foreach ($parent->getChildren() as $sibling) {
            if (! $sibling->isText()) {
                break;
            }

            $values[] = $sibling->getValue();
        }

        yield from \array_reverse($values);
    }
}
