<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown\Converter;

use League\HTMLToMarkdown\Coerce;
use League\HTMLToMarkdown\Configuration;
use League\HTMLToMarkdown\ConfigurationAwareInterface;
use League\HTMLToMarkdown\Element;
use League\HTMLToMarkdown\ElementInterface;
use League\HTMLToMarkdown\RawHtml;

class HardBreakConverter implements ConverterInterface, ConfigurationAwareInterface
{
    private const EMPHASIS = ['b', 'strong', 'i', 'em'];

    // How what's been output before a break ends
    private const LINE_BREAK = 'line break';
    private const KEPT_BREAK = 'kept break';

    // What's output next after a break
    private const BREAK   = 'break';
    private const COMMENT = 'comment';
    private const BLOCK   = 'block';

    private const OTHER = 'other';

    /** @var Configuration */
    protected $config;

    public function setConfig(Configuration $config): void
    {
        $this->config = $config;
    }

    public function convert(ElementInterface $element): string
    {
        $return = $this->config->getOption('hard_break') ? "\n" : "  \n";

        $isPreserved = self::isPreservedInCell($element, $this->config);

        if ($element instanceof Element) {
            $insideHeading = $this->convertInsideHeading($element, $return);
            if ($insideHeading !== null && ! ($isPreserved && \strpos($insideHeading, "\n") !== false)) {
                return $insideHeading;
            }

            if ($isPreserved) {
                return '<br>';
            }

            $insideEmphasis = $this->convertInsideEmphasis($element, $return);
            if ($insideEmphasis !== null) {
                return $insideEmphasis;
            }
        }

        return $return;
    }

    /**
     * @return string[]
     */
    public function getSupportedTags(): array
    {
        return ['br'];
    }

    /**
     * Whether a break in place of the element is kept as HTML because of the option for table cells. In a list, but not in
     * any of its items, the tag would be counted as one of them.
     *
     * @internal
     */
    public static function isPreservedInCell(ElementInterface $element, Configuration $config): bool
    {
        if (! $config->getOption('table_preserve_line_breaks') || $config->getOption(RawHtml::FLATTENS_TABLE_CELLS) !== true) {
            return false;
        }

        $isInItem = false;
        for ($parent = $element->getParent(); $parent !== null; $parent = $parent->getParent()) {
            $tag = $parent->getTagName();
            if ($tag === 'td' || $tag === 'th') {
                return true;
            }

            if (! $isInItem && \in_array($tag, ['menu', 'ol', 'ul'], true)) {
                return false;
            }

            $isInItem = $isInItem || $tag === 'li';
        }

        return false;
    }

    /**
     * An ATX heading is a single line, so a line break would end it, and in a setext heading so would the blank line
     * after a run of breaks, or a comment at the start of a line. Those breaks are kept as HTML instead. Any at the end
     * have no effect, and would only put a blank line before the underline, so there the new line is left out.
     *
     * @return string|null What to output for it, or nothing if it's converted like anywhere else
     */
    private function convertInsideHeading(Element $element, string $lineBreak): ?string
    {
        $levels  = 0;
        $heading = HeaderConverter::getHeadingAround($element, $levels);
        if ($heading === null) {
            return null;
        }

        $tagsToRemove = \explode(' ', Coerce::toString($this->config->getOption('remove_nodes') ?? ''));
        if ($this->isAtEnd($element, $levels, $tagsToRemove)) {
            return \rtrim($lineBreak, "\n");
        }

        $end  = $this->getEndOfPrecedingOutput($element, $levels);
        $next = $this->getNextOutput($element, $levels, $tagsToRemove);
        if ($next === self::BLOCK) {
            return $end === self::KEPT_BREAK ? $lineBreak . $lineBreak : null;
        }

        if (! HeaderConverter::isSetext($heading, $this->config)) {
            // Only a block ends in a new line there, which has already ended the heading
            return $end === self::LINE_BREAK && $next === self::OTHER ? null : '<br>';
        }

        return $end !== self::OTHER || $next !== self::OTHER ? '<br>' : null;
    }

    /**
     * Whether nothing with any output other than whitespace and breaks comes after the break, without looking far
     *
     * @param int      $levels       How many levels up to look
     * @param string[] $tagsToRemove
     */
    private function isAtEnd(Element $element, int $levels, array $tagsToRemove): bool
    {
        $siblings = 0;
        for ($node = $element; $node instanceof Element && $levels > 0; $node = $node->getParent(), $levels--) {
            for ($sibling = $node->getNextSibling(); $sibling !== null; $sibling = $sibling->getNextSibling()) {
                if (! $this->isEmpty($sibling, $tagsToRemove, $siblings)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Whether nothing but whitespace and breaks is output for the element, or whatever is inside of it
     *
     * @param string[] $tagsToRemove
     * @param int      $seen         How many elements have been looked at, which is only done for so many
     */
    private function isEmpty(ElementInterface $element, array $tagsToRemove, int &$seen): bool
    {
        if (++$seen > 100) {
            return false;
        }

        $tag = $element->getTagName();
        if ($tag === 'br' || \in_array($tag, $tagsToRemove, true)) {
            return true;
        }

        // No-break spaces are left out at the end of a block as well
        if ($tag === '#text') {
            return \preg_match('~^\s*+\z~u', $element->getValue()) === 1;
        }

        if ($tag === '#comment') {
            return ! CommentConverter::isKept($element, $this->config);
        }

        if ($tag === 'code') {
            return ! $element->hasChildren();
        }

        $isEmphasis     = \in_array($tag, self::EMPHASIS, true) || StrikethroughConverter::isConverted($element, $this->config);
        $isStrippedLink = $tag === 'a' && $element->getAttribute('href') === '' && $this->config->getOption('strip_placeholder_links');

        // Anything else has output of its own, such as a tag kept as HTML
        if (! $isStrippedLink && ! $isEmphasis && (! $this->config->getOption('strip_tags') || $element->isBlock() || \in_array($tag, ['a', 'img', 'pre', 'table'], true))) {
            return false;
        }

        if (! $element->hasChildren()) {
            return $element->getValue() === '';
        }

        for ($child = $element->getNext(); $child !== null; $child = $child->getNextSibling()) {
            if (! $this->isEmpty($child, $tagsToRemove, $seen)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Inside of emphasis, a line break after another one would make a blank line, ending the paragraph before the
     * closing delimiter, so the break is kept as HTML instead. So is one followed by another, to keep a run of them
     * together, or by a comment, which would start an HTML block at the start of a line. Any at the start or end of
     * the emphasis are taken out of it again with whitespace.
     *
     * @return string|null What to output for it, or nothing if it's converted like anywhere else
     */
    private function convertInsideEmphasis(Element $element, string $lineBreak): ?string
    {
        $tagsToRemove = \explode(' ', Coerce::toString($this->config->getOption('remove_nodes') ?? ''));

        // Inner emphasis with nothing else on the line has no delimiters of its own, so the outermost one counts.
        // Inside of a block inside of emphasis, the paragraph has already been ended. Nothing inside of a removed
        // node is output, so nothing would come before any later break inside of it either.
        $levels = $element->getLevelsInside(StrikethroughConverter::addTags(self::EMPHASIS, $this->config), $tagsToRemove);
        if ($levels === 0) {
            return null;
        }

        $end  = $this->getEndOfPrecedingOutput($element, $levels);
        $next = $this->getNextOutput($element, $levels, $tagsToRemove);

        // A block has to start on a line of its own, after the blank line which a run of breaks would have made
        if ($next === self::BLOCK) {
            return $end === self::KEPT_BREAK ? $lineBreak . $lineBreak : null;
        }

        return $end !== self::OTHER || $next !== self::OTHER ? '<br>' : null;
    }

    /**
     * How what has been output before the break inside of the emphasis or heading ends, ignoring whitespace on the
     * same line: in a line break, in a break kept as HTML, or with anything else including nothing at all. Everything
     * before it has already been converted, apart from what it's inside of. Past a long run of empty siblings, it's
     * taken to end in a line break, as a break kept as HTML never ends the paragraph.
     *
     * @param int $levels How many levels up the emphasis or heading is
     */
    private function getEndOfPrecedingOutput(Element $element, int $levels): string
    {
        $stripsTags = (bool) $this->config->getOption('strip_tags');

        $siblings = 0;
        for ($node = $element; $node instanceof Element && $levels > 0; $node = $node->getParent(), $levels--) {
            // Anything else it's the first thing inside of comes before it on the line, such as a tag kept as HTML
            $isEmphasis = \in_array($node->getTagName(), self::EMPHASIS, true) || StrikethroughConverter::isConverted($node, $this->config);
            $isLeftOut  = ($stripsTags && $node->getTagName() !== 'a') || ! RawHtml::isValidTagName($node->getTagName());
            if (! $node->equals($element) && ! $isEmphasis && ! $isLeftOut) {
                return self::OTHER;
            }

            foreach ($node->getPrecedingSiblingValues() as $value) {
                $value = \rtrim($value, " \t");
                if ($value !== '') {
                    if (\substr($value, -1) === "\n") {
                        return self::LINE_BREAK;
                    }

                    return \substr($value, -4) === '<br>' ? self::KEPT_BREAK : self::OTHER;
                }

                if (++$siblings > 100) {
                    return self::LINE_BREAK;
                }
            }
        }

        return self::OTHER;
    }

    /**
     * What comes next inside of the emphasis or heading with any output: a break, a comment which is kept, a block
     * or anything else including nothing at all. It goes on after whatever the break is the last thing inside of, but
     * doesn't look far, or into what follows.
     *
     * @param int      $levels       How many levels up the emphasis or heading is
     * @param string[] $tagsToRemove
     */
    private function getNextOutput(Element $element, int $levels, array $tagsToRemove): string
    {
        $siblings = 0;
        for ($node = $element; $node instanceof Element && $levels > 0; $node = $node->getParent(), $levels--) {
            for ($sibling = $node->getNextSibling(); $sibling !== null; $sibling = $sibling->getNextSibling()) {
                if (++$siblings > 100) {
                    return self::OTHER;
                }

                $tag = $sibling->getTagName();
                if ($tag === 'br') {
                    return self::BREAK;
                }

                if ($tag === '#comment') {
                    if (CommentConverter::isKept($sibling, $this->config)) {
                        return self::COMMENT;
                    }

                    continue;
                }

                if ($sibling->isWhitespace() || \in_array($tag, $tagsToRemove, true)) {
                    continue;
                }

                return $sibling->isBlock() || $tag === 'table' || $tag === 'pre' ? self::BLOCK : self::OTHER;
            }
        }

        return self::OTHER;
    }
}
