<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown\Converter;

use League\HTMLToMarkdown\ElementInterface;
use League\HTMLToMarkdown\NestingLimit;
use League\HTMLToMarkdown\NoBreakSpaces;

class BlockquoteConverter implements ConverterInterface
{
    public function convert(ElementInterface $element): string
    {
        // Contents should have already been converted to Markdown by this point,
        // so we just need to add '>' symbols to each line.

        // A leading no-break space is kept, as whatever follows it wasn't escaped as being at the start of the line
        $quoteContent = \ltrim(NoBreakSpaces::rtrim($element->getValue()));

        $quoteContent = \str_replace(["\r\n", "\r"], "\n", $quoteContent);

        if (! NestingLimit::isExceeded($element)) {
            $quoteContent = \str_replace("\n", "\n> ", $quoteContent);
        } elseif (! NestingLimit::needsMarker($element)) {
            return NestingLimit::unwrap($element, $quoteContent);
        }

        return '> ' . $quoteContent . "\n\n";
    }

    /**
     * @return string[]
     */
    public function getSupportedTags(): array
    {
        return ['blockquote'];
    }
}
