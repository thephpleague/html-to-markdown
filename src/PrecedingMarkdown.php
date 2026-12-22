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
     * How many siblings are looked at before giving up, which has to be counted across every level when looking further
     * up, as each of many nested elements could otherwise have a long run of its own
     */
    public const MAX_SIBLINGS = 100;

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
     */
    public static function getEndOfInlineContent(ElementInterface $element): string
    {
        $siblings = 0;
        for ($node = $element; $node !== null && ! RawHtml::isBlockTag($node->getTagName()); $node = $node->getParent()) {
            foreach (self::getSiblingValues($node) as $value) {
                if ($value !== '') {
                    return (string) \substr($value, -1);
                }

                if (++$siblings > self::MAX_SIBLINGS) {
                    return '';
                }
            }
        }

        return '';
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
            if (\trim($markdown) !== '' || ++$siblings > self::MAX_SIBLINGS) {
                break;
            }
        }

        return \trim($markdown) !== '' && \preg_match('/\n[ \t]*\n[ \t]*$/', $markdown) === 1;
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
     * Whether whatever is output next would be escaped by a backslash
     */
    public static function endsInEscape(ElementInterface $element): bool
    {
        return self::getEnd($element)[0] % 2 === 1;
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
                $trimmed      = \rtrim($value, '\\');
                $backslashes += \strlen($value) - \strlen($trimmed);
                if ($trimmed !== '') {
                    return [$backslashes, \substr($trimmed, -1)];
                }

                if (++$siblings > self::MAX_SIBLINGS) {
                    return [1, ''];
                }
            }
        }

        return [$backslashes, ''];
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
