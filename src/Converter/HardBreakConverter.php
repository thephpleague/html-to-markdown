<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown\Converter;

use League\HTMLToMarkdown\Configuration;
use League\HTMLToMarkdown\ConfigurationAwareInterface;
use League\HTMLToMarkdown\Element;
use League\HTMLToMarkdown\ElementInterface;

class HardBreakConverter implements ConverterInterface, ConfigurationAwareInterface
{
    /** @var Configuration */
    protected $config;

    public function setConfig(Configuration $config): void
    {
        $this->config = $config;
    }

    public function convert(ElementInterface $element): string
    {
        // Inside emphasis, a blank line would end the paragraph before the closing delimiter
        if ($element->isDescendantOf(['b', 'strong', 'i', 'em']) && (self::followsBreak($element) || self::precedesBreak($element))) {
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
     * Whether the nearest earlier sibling other than whitespace is a break kept as HTML
     */
    private static function followsBreak(ElementInterface $element): bool
    {
        if (! $element instanceof Element) {
            return false;
        }

        foreach ($element->getPrecedingSiblingValues() as $value) {
            if (\trim($value) !== '') {
                return $value === '<br>';
            }
        }

        return false;
    }

    /**
     * Whether the nearest later sibling other than whitespace is a break
     */
    private static function precedesBreak(ElementInterface $element): bool
    {
        $next = $element->getNextSibling();
        while ($next !== null && $next->isWhitespace()) {
            $next = $next->getNextSibling();
        }

        return $next !== null && $next->getTagName() === 'br';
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
