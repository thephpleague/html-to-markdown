<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown\Converter;

use League\HTMLToMarkdown\Coerce;
use League\HTMLToMarkdown\Configuration;
use League\HTMLToMarkdown\ConfigurationAwareInterface;
use League\HTMLToMarkdown\Element;
use League\HTMLToMarkdown\ElementInterface;
use League\HTMLToMarkdown\NestingLimit;
use League\HTMLToMarkdown\NoBreakSpaces;
use League\HTMLToMarkdown\PrecedingMarkdown;
use League\HTMLToMarkdown\RawHtml;

class ListItemConverter implements ConverterInterface, ConfigurationAwareInterface
{
    /** @var Configuration */
    protected $config;

    /** @var string|null */
    protected $listItemStyle;

    public function setConfig(Configuration $config): void
    {
        $this->config = $config;
    }

    public function convert(ElementInterface $element): string
    {
        // If parent is an ol, use numbers, otherwise, use dashes
        $listType = ($parent = $element->getParent()) ? $parent->getTagName() : 'ul';

        // Add spaces to start for nested list items
        $level = $element->getListItemLevel();

        // A leading no-break space is kept, as whatever follows it wasn't escaped as being at the start of the line
        $value = \ltrim(NoBreakSpaces::rtrim($element->getValue()));

        $isIndented = ! NestingLimit::isExceeded($element);
        if (! $isIndented && ! NestingLimit::needsMarker($element)) {
            return NestingLimit::unwrap($element, $value);
        }

        $value = \trim($isIndented ? \str_replace(["\r\n", "\r", "\n"], ["\n", "\n", "\n    "], $value) : $value);

        // If list item is the first in a nested list, add a newline before it,
        // unless what comes before the list (such as a paragraph) already ends in a blank line
        $prefix = '';
        if ($level > 0 && $element->getSiblingPosition() === 1) {
            $list = $element->getParent();
            // Any whitespace after that blank line would indent the marker, but not the lines after it
            if ($list === null || ! PrecedingMarkdown::endsInBlankLine($list) || \substr(PrecedingMarkdown::getEndOfSiblings($list), -1) !== "\n") {
                $prefix = "\n";
            }
        }

        if ($listType === 'ul') {
            $listItemStyle          = Coerce::toString($this->config->getOption('list_item_style', '-'));
            $listItemStyleAlternate = Coerce::toString($this->config->getOption('list_item_style_alternate', ''));
            if (! isset($this->listItemStyle)) {
                $this->listItemStyle = $listItemStyleAlternate ?: $listItemStyle;
            }

            if ($listItemStyleAlternate && $level === 0 && $element->getSiblingPosition() === 1) {
                $this->listItemStyle = $this->listItemStyle === $listItemStyle ? $listItemStyleAlternate : $listItemStyle;
            }

            // A line such as `- ---` would be a rule on its own. Inside of emphasis, `***` could be taken for its delimiter.
            if (
                $this->listItemStyle === '-'
                && \preg_match('/^---[ \t]*+(?:\n|\z)/', $value) === 1
                && ! $element->isDescendantOf(RawHtml::INLINE_CONTENT_TAGS)
            ) {
                $value = \substr_replace($value, '***', 0, 3);
            }

            return $prefix . $this->getMarker($this->listItemStyle, $value, $isIndented) . $value . "\n";
        }

        if (($number = $element->getAttribute(Element::LIST_NUMBER)) !== '') {
            $number = (int) $number;
        } elseif ($listType === 'ol' && ($parent = $element->getParent()) && \is_numeric($start = $parent->getAttribute('start'))) {
            $number = (int) $start + $element->getSiblingPosition() - 1;
        } else {
            $number = $element->getSiblingPosition();
        }

        // Anything else isn't a list marker, which would leave the item's contents as part of a paragraph
        if ($number < 0 || $number > 999999999) {
            $number = $element->getSiblingPosition();
        }

        // The lines after the first only belong to the item when indented as far as the end of its marker
        $marker = $number . '. ';
        if ($isIndented && \strlen($marker) > 4) {
            $value = \str_replace("\n    ", "\n" . \str_repeat(' ', \strlen($marker)), $value);
        }

        return $prefix . $this->getMarker($number . '.', $value, $isIndented) . $value . "\n";
    }

    /**
     * An item's contents start right after its marker. When that's a code block, any further indentation of the lines
     * after it would become part of the code, so the block has to start just as far in as they do. The same goes for a
     * bullet list, as its other items would otherwise be nested inside of the first one.
     */
    private function getMarker(string $marker, string $value, bool $isIndented): string
    {
        $needsPadding = $isIndented && (
            \preg_match('/^`{3,}[^`\n]*\n/', $value) === 1 ||
            (\preg_match('/^[-*+]\z/', $marker) === 1 && \preg_match('/^[-*+] [^\n]*\n/', $value) === 1)
        );

        return $needsPadding && \preg_match('/^(?:[-*+]|\d+\.)\z/', $marker) === 1 ? \str_pad($marker . ' ', 4) : $marker . ' ';
    }

    /**
     * @return string[]
     */
    public function getSupportedTags(): array
    {
        return ['li'];
    }
}
