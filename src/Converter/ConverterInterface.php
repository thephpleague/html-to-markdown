<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown\Converter;

use League\HTMLToMarkdown\ElementInterface;

interface ConverterInterface
{
    /**
     * Convert the element to Markdown
     *
     * The result is output as Markdown, so the converter is responsible for escaping anything it adds, and for keeping
     * the element's contents safe in it. See "Writing custom converters" in the README.
     */
    public function convert(ElementInterface $element): string;

    /**
     * @return string[]
     */
    public function getSupportedTags(): array;
}
