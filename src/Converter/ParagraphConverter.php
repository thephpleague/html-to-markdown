<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown\Converter;

use League\HTMLToMarkdown\ElementInterface;
use League\HTMLToMarkdown\LineStart;
use League\HTMLToMarkdown\NoBreakSpaces;

class ParagraphConverter implements ConverterInterface
{
    public function convert(ElementInterface $element): string
    {
        // Trimmed first, so that whatever is then at the end is escaped as being there
        $value = NoBreakSpaces::rtrim($element->getValue());

        $markdown = '';

        $lines = \preg_split('/\r\n|\r|\n/', $value);
        \assert($lines !== false);

        foreach ($lines as $line) {
            /*
             * Some special characters need to be escaped based on the position that they appear
             * The following function will deal with those special cases.
             */
            $markdown .= LineStart::escape($line);
            $markdown .= "\n";
        }

        return \trim($markdown) !== '' ? \rtrim($markdown) . "\n\n" : '';
    }

    /**
     * @return string[]
     */
    public function getSupportedTags(): array
    {
        return ['p'];
    }
}
