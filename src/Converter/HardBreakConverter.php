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

    /** Elements with output of their own, even though they have nothing inside of them */
    private const VOID_WITH_OUTPUT = ['embed', 'hr', 'iframe', 'img', 'input'];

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
     * Whether the break is one of a run of them inside of emphasis, with something output on either side of the run
     * before the emphasis ends. Delimiters next to the HTML of a break at its start or end wouldn't be recognized.
     */
    private function isKeptAsHtml(Element $element): bool
    {
        if (! $element->isDescendantOf(self::EMPHASIS)) {
            return false;
        }

        // The rest of a run goes the same way as the first of it, which has the same output on either side
        $previous = $this->getPreviousBreakOutput($element);
        if ($previous !== null) {
            return $previous === '<br>';
        }

        return $this->isBreak($this->getNextOutputSibling($element)) && $this->hasOutputBefore($element) && $this->hasOutputAfter($element);
    }

    /**
     * The output of the nearest earlier sibling, if it's a break with nothing but whitespace and comments after it.
     * Those before it have already been converted, and text never has a newline left in it.
     */
    private function getPreviousBreakOutput(Element $element): ?string
    {
        foreach ($element->getPrecedingSiblingValues() as $value) {
            if ($value === '<br>' || \preg_match('~^ *+\n\\\\?\z~', $value) === 1) {
                return $value;
            }

            if (! self::isBlankOutput($value)) {
                return null;
            }
        }

        return null;
    }

    /**
     * Whether anything other than breaks is output before it inside of the emphasis, which has all been converted
     */
    private function hasOutputBefore(Element $element): bool
    {
        for ($node = $element; $node instanceof Element && ! \in_array($node->getTagName(), self::EMPHASIS, true); $node = $node->getParent()) {
            foreach ($node->getPrecedingSiblingValues() as $value) {
                if ($value !== '<br>' && ! self::isBlankOutput($value)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Whether anything other than breaks may be output after it inside of the emphasis
     */
    private function hasOutputAfter(ElementInterface $element): bool
    {
        for ($node = $element; $node !== null && ! \in_array($node->getTagName(), self::EMPHASIS, true); $node = $node->getParent()) {
            for ($sibling = $this->getNextOutputSibling($node); $sibling !== null; $sibling = $this->getNextOutputSibling($sibling)) {
                if (! $this->isBreak($sibling)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The nearest later sibling which may have any output. Keeping a break as HTML is always safe in the middle of
     * emphasis, so it doesn't matter if one of those is skipped when it would have no output after all.
     */
    private function getNextOutputSibling(ElementInterface $element): ?ElementInterface
    {
        $tagsToRemove = \explode(' ', Coerce::toString($this->config->getOption('remove_nodes') ?? ''));

        for ($sibling = $element->getNextSibling(); $sibling !== null; $sibling = $sibling->getNextSibling()) {
            $tag = $sibling->getTagName();
            if ($tag === 'br' || ($sibling->isText() && ! $sibling->isWhitespace())) {
                return $sibling;
            }

            if ($sibling->isText() || $tag === '#comment' || \in_array($tag, $tagsToRemove, true) || (! $sibling->hasChildren() && ! \in_array($tag, self::VOID_WITH_OUTPUT, true))) {
                continue;
            }

            return $sibling;
        }

        return null;
    }

    private function isBreak(?ElementInterface $element): bool
    {
        return $element !== null && $element->getTagName() === 'br';
    }

    /**
     * Whether the converted value is only whitespace and comments, which don't separate breaks
     */
    private static function isBlankOutput(string $value): bool
    {
        return \preg_match('~^\s*+(?:<!--(?:[^-]++|-(?!->))*+-->\s*+)*+\z~', $value) === 1;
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
