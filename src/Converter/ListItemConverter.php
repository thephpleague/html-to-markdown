<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown\Converter;

use League\HTMLToMarkdown\Coerce;
use League\HTMLToMarkdown\Configuration;
use League\HTMLToMarkdown\ConfigurationAwareInterface;
use League\HTMLToMarkdown\ElementInterface;
use League\HTMLToMarkdown\NestingLimit;
use League\HTMLToMarkdown\NoBreakSpaces;
use League\HTMLToMarkdown\PrecedingMarkdown;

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

            $marker = $this->listItemStyle . ' ';

            // With any other style, the lines after the first may not belong to the item, and code in them could become HTML
            if ($isIndented && \in_array($this->listItemStyle, ['-', '*', '+'], true)) {
                $value = $this->fitIndentation($value, $marker);
            }

            return $prefix . $marker . $value . "\n";
        }

        if ($listType === 'ol' && ($parent = $element->getParent()) && \is_numeric($start = $parent->getAttribute('start'))) {
            $number = (int) $start + $element->getSiblingPosition() - 1;
        } else {
            $number = $element->getSiblingPosition();
        }

        // Anything else isn't a list marker, which would leave the item's contents as part of a paragraph
        if ($number < 0 || $number > 999999999) {
            $number = $element->getSiblingPosition();
        }

        $marker = $number . '. ';

        return $prefix . $marker . ($isIndented ? $this->fitIndentation($value, $marker) : $value) . "\n";
    }

    /**
     * Changes the indentation of four spaces to the length of the marker where the lines need it
     */
    private function fitIndentation(string $value, string $marker): string
    {
        // The lines after the first only belong to the item when indented as far as the end of its marker.
        // Any further spaces would become part of the code when the item starts with a code block.
        if (\strlen($marker) <= 4 && \preg_match('/^`{3,}[^`\n]*\n/', $value) !== 1) {
            return $value;
        }

        return \str_replace("\n    ", "\n" . \str_repeat(' ', \strlen($marker)), $value);
    }

    /**
     * @return string[]
     */
    public function getSupportedTags(): array
    {
        return ['li'];
    }
}
