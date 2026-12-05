<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown\Converter;

use League\HTMLToMarkdown\Coerce;
use League\HTMLToMarkdown\Configuration;
use League\HTMLToMarkdown\ConfigurationAwareInterface;
use League\HTMLToMarkdown\Element;
use League\HTMLToMarkdown\ElementInterface;

class HardBreakConverter implements ConverterInterface, ConfigurationAwareInterface
{
    private const EMPHASIS = ['b', 'strong', 'i', 'em'];

    private const LINE_BREAK = 'line break';
    private const KEPT_BREAK = 'kept break';
    private const OTHER      = 'other';

    /** @var Configuration */
    protected $config;

    public function setConfig(Configuration $config): void
    {
        $this->config = $config;
    }

    public function convert(ElementInterface $element): string
    {
        // Inside of emphasis, consecutive breaks would make a blank line, ending the paragraph before the closing
        // delimiter, so they're kept as HTML instead
        if ($element instanceof Element && $this->isKeptAsHtml($element)) {
            return '<br>';
        }

        $return = $this->config->getOption('hard_break') ? "\n" : "  \n";

        $next = $element->getNext();
        if ($next && ! $this->startsWithCode($next)) {
            if (self::escapesListMarker($element->getParent(), $next->getValue())) {
                $return .= '\\';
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
     * Whether a break inside of the parent escapes what follows it, as that would start a list item
     *
     * @internal
     */
    public static function escapesListMarker(?ElementInterface $parent, string $nextValue): bool
    {
        return $parent !== null && $parent->getTagName() === 'li' && \in_array(\substr($nextValue, 0, 2), ['- ', '* ', '+ '], true);
    }

    /**
     * Whether the break is kept as HTML, as it's inside of emphasis and either a line break would make a blank line
     * after what's been output before it, ending the paragraph before the closing delimiter, or it's one of a run of
     * them, which is kept together. Any at the start or end of the emphasis are taken out of it again with whitespace.
     */
    private function isKeptAsHtml(Element $element): bool
    {
        // Inner emphasis with nothing else on the line has no delimiters of its own, so the outermost one counts.
        // Inside of a block inside of emphasis, the paragraph has already been ended.
        $emphasis = null;
        for ($parent = $element->getParent(); $parent !== null && ! $parent->isBlock(); $parent = $parent->getParent()) {
            if (\in_array($parent->getTagName(), self::EMPHASIS, true)) {
                $emphasis = $parent;
            }
        }

        if ($emphasis === null) {
            return false;
        }

        $end = $this->getEndOfPrecedingOutput($element, $emphasis);

        return $end !== self::OTHER || $this->precedesBreak($element);
    }

    /**
     * How what has been output before the break inside of the emphasis ends, ignoring whitespace on the same line and
     * comments: in a line break, in a break kept as HTML, or with anything else including nothing at all. Everything
     * before it has already been converted. Past a long run of empty siblings, it's taken to end in a line break, as
     * keeping a break as HTML is always safe.
     */
    private function getEndOfPrecedingOutput(Element $element, ElementInterface $emphasis): string
    {
        for ($node = $element; $node instanceof Element && ! $node->equals($emphasis); $node = $node->getParent()) {
            $siblings = 0;
            foreach ($node->getPrecedingSiblingValues() as $value) {
                $value = self::trimEnd($value);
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
     * Whether the nearest later sibling which may have any output is a break. This only affects how a run of them
     * looks, so it doesn't look far, and it doesn't matter if what it skips has some output after all.
     */
    private function precedesBreak(ElementInterface $element): bool
    {
        $tagsToRemove = \explode(' ', Coerce::toString($this->config->getOption('remove_nodes') ?? ''));

        $siblings = 0;
        for ($sibling = $element->getNextSibling(); $sibling !== null && ++$siblings <= 100; $sibling = $sibling->getNextSibling()) {
            $tag = $sibling->getTagName();
            if ($tag === 'br') {
                return true;
            }

            if (! $sibling->isWhitespace() && $tag !== '#comment' && ! \in_array($tag, $tagsToRemove, true) && ($sibling->isText() || $sibling->hasChildren())) {
                return false;
            }
        }

        return false;
    }

    /**
     * Removes any whitespace on the same line and comments from the end, without copying it for each of them
     */
    private static function trimEnd(string $value): string
    {
        $end = \strlen($value);
        while (true) {
            while ($end > 0 && ($value[$end - 1] === ' ' || $value[$end - 1] === "\t")) {
                $end--;
            }

            if ($end < 7 || \substr_compare($value, '-->', $end - 3, 3) !== 0) {
                break;
            }

            $start = \strrpos($value, '<!--', $end - \strlen($value) - 3);
            if ($start === false) {
                break;
            }

            $end = $start;
        }

        return (string) \substr($value, 0, $end);
    }

    /**
     * A backslash before a code span would escape its delimiter
     */
    private function startsWithCode(ElementInterface $element): bool
    {
        while (true) {
            if ($element->getTagName() === 'code') {
                return true;
            }

            // Text nodes have no child list at all on older versions of PHP
            $children = $element->hasChildren() ? $element->getChildren() : [];
            if ($children === []) {
                return false;
            }

            $element = $children[0];
        }
    }
}
