<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown;

/**
 * Every line inside of a blockquote or list item needs a prefix for each one it's in, and gets copied at each level,
 * so many lines inside of hundreds of them would take far more time and memory than the size of the document suggests.
 *
 * @internal
 */
final class NestingLimit
{
    private const MAX_LEVELS = 32;

    /**
     * Whether a blockquote or list item is inside of so many others that its lines can't be given a prefix
     */
    public static function isExceeded(ElementInterface $element): bool
    {
        $levels = 0;
        for ($parent = $element->getParent(); $parent !== null; $parent = $parent->getParent()) {
            if (\in_array($parent->getTagName(), ['blockquote', 'li'], true) && ++$levels >= self::MAX_LEVELS) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether such an element still needs its marker, as it could be in the middle of a line. Its contents would
     * otherwise need a line of their own, which could end the inline content or be taken as another kind of block.
     *
     * This can only be where code is never fenced, as the rest of a fenced block would end up outside of the marker's
     * container, which ends the block and leaves the code as live HTML.
     */
    public static function needsMarker(ElementInterface $element): bool
    {
        for ($node = $element->getParent(); $node !== null; $node = $parent) {
            $tag    = $node->getTagName();
            $parent = $node->getParent();
            if (\in_array($tag, RawHtml::INLINE_CONTENT_TAGS, true)) {
                return true;
            }

            // An item outside of a list isn't sure to start on a line of its own
            if ($tag === 'li' && ($parent === null || ! \in_array($parent->getTagName(), ['ol', 'ul'], true))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Outputs the contents of any other such element as blocks of their own
     */
    public static function unwrap(ElementInterface $element, string $contents): string
    {
        // With no marker, nothing else would keep the contents apart from what comes before them
        $prefix = PrecedingMarkdown::getEndOfSiblings($element) === "\n\n" ? '' : "\n\n";

        return $prefix . $contents . "\n\n";
    }
}
