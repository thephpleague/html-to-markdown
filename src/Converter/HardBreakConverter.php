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
     * after what's been output before it, ending the paragraph before the closing delimiter, or it's followed by
     * another one or by a comment. Any at the start or end of the emphasis are taken out of it again with whitespace.
     */
    private function isKeptAsHtml(Element $element): bool
    {
        $tagsToRemove = \explode(' ', Coerce::toString($this->config->getOption('remove_nodes') ?? ''));

        // Inner emphasis with nothing else on the line has no delimiters of its own, so the outermost one counts.
        // Inside of a block inside of emphasis, the paragraph has already been ended.
        $nodes  = [$element];
        $inside = 0;
        for ($parent = $element->getParent(); $parent instanceof Element && ! $parent->isBlock(); $parent = $parent->getParent()) {
            $tag = $parent->getTagName();

            // Nothing inside of it is output, so nothing comes before any later break inside of it either
            if (\in_array($tag, $tagsToRemove, true)) {
                return false;
            }

            if (\in_array($tag, self::EMPHASIS, true)) {
                $inside = \count($nodes);
            }

            $nodes[] = $parent;
        }

        if ($inside === 0) {
            return false;
        }

        return $this->getEndOfPrecedingOutput(\array_slice($nodes, 0, $inside)) !== self::OTHER || $this->precedesBreakOrComment($element, $tagsToRemove);
    }

    /**
     * How what has been output before the break inside of the emphasis ends, ignoring whitespace on the same line:
     * in a line break, in a break kept as HTML, or with anything else including nothing at all. Everything before it
     * has already been converted. Past a long run of empty siblings, it's taken to end in a line break, as keeping a
     * break as HTML is always safe.
     *
     * @param Element[] $nodes The break and each of its ancestors inside of the emphasis, nearest first
     */
    private function getEndOfPrecedingOutput(array $nodes): string
    {
        $siblings = 0;
        foreach ($nodes as $node) {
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
     * Whether the next sibling with any output is a break, so that a run of them is kept together, or a comment which
     * may be kept, as that would start an HTML block at the start of a line. It doesn't look far, or into the siblings.
     *
     * @param string[] $tagsToRemove
     */
    private function precedesBreakOrComment(Element $element, array $tagsToRemove): bool
    {
        $keepsComments = (bool) $this->config->getOption('preserve_comments');

        $siblings = 0;
        for ($sibling = $element->getNextSibling(); $sibling !== null && ++$siblings <= 100; $sibling = $sibling->getNextSibling()) {
            $tag = $sibling->getTagName();
            if ($tag === 'br' || ($tag === '#comment' && $keepsComments)) {
                return true;
            }

            if (! $sibling->isWhitespace() && $tag !== '#comment' && ! \in_array($tag, $tagsToRemove, true)) {
                return false;
            }
        }

        return false;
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
