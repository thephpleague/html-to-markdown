<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown\Converter;

use League\HTMLToMarkdown\Coerce;
use League\HTMLToMarkdown\Element;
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

    /**
     * The last number given to an item of each ordered list, and that item's sibling position
     *
     * @var array<int, array{parent: ElementInterface, number: int, position: int, step: int}>
     */
    private $orderedListStates = [];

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

            return $prefix . $this->getMarker($this->listItemStyle, $value, $isIndented) . $value . "\n";
        }

        $number = $listType === 'ol' ? $this->getOrderedListNumber($element) : $element->getSiblingPosition();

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
     * The number a browser would give this item, honoring the list's `start` and `reversed`
     * attributes and any `value` attributes, while keeping the numbering by sibling position
     * which the other contents of the list already cause
     */
    private function getOrderedListNumber(ElementInterface $element): int
    {
        $parent   = $element->getParent();
        $position = $element->getSiblingPosition();
        if ($parent === null) {
            return $position;
        }

        foreach ($this->orderedListStates as $index => $state) {
            if ($state['parent'] === $parent || ($state['parent'] instanceof Element && $parent instanceof Element && $state['parent']->equals($parent))) {
                $number = $state['number'] + ($position - $state['position']) * $state['step'];
                if (\is_numeric($value = $element->getAttribute('value'))) {
                    $number = (int) $value;
                }
                $this->orderedListStates[$index]['number']   = $number;
                $this->orderedListStates[$index]['position'] = $position;

                return $number;
            }
        }

        $isReversed = $parent->getAttribute('reversed') !== ''
            || ($parent instanceof Element && $parent->hasAttribute('reversed'));
        $step = $isReversed ? -1 : 1;

        if (\is_numeric($start = $parent->getAttribute('start'))) {
            $number = (int) $start;
        } elseif ($isReversed) {
            $number = 0;
            foreach ($parent->getChildren() as $child) {
                if ($child->getTagName() === 'li') {
                    $number++;
                }
            }
        } else {
            $number = 1;
        }
        $number += ($position - 1) * $step;

        if (\is_numeric($value = $element->getAttribute('value'))) {
            $number = (int) $value;
        }

        $this->orderedListStates[] = ['parent' => $parent, 'number' => $number, 'position' => $position, 'step' => $step];

        return $number;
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
