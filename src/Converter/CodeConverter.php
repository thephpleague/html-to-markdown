<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown\Converter;

use League\HTMLToMarkdown\Backticks;
use League\HTMLToMarkdown\CodeText;
use League\HTMLToMarkdown\Coerce;
use League\HTMLToMarkdown\Configuration;
use League\HTMLToMarkdown\ConfigurationAwareInterface;
use League\HTMLToMarkdown\ElementInterface;
use League\HTMLToMarkdown\PrecedingMarkdown;
use League\HTMLToMarkdown\PreformattedCode;
use League\HTMLToMarkdown\RawHtml;

class CodeConverter implements ConverterInterface, ConfigurationAwareInterface
{
    /** @var Configuration|null */
    protected $config;

    public function setConfig(Configuration $config): void
    {
        $this->config = $config;
    }

    public function convert(ElementInterface $element): string
    {
        if ($element->isDescendantOf('pre')) {
            $text   = CodeText::preformatted($element, $this->config);
            $parent = $element->getParent();
            // Alongside anything else, or where a fence won't work, it's left to the parent to wrap all of it
            if ($parent === null || $parent->getTagName() !== 'pre' || RawHtml::cannotBeFenced($element, $this->config)) {
                return $text;
            }

            $context = PreformattedCode::getContext($this->config);
            if ($context === null) {
                if (PreformattedCode::hasContentAfter($element, $this->config)) {
                    return $text;
                }

                $context = new PreformattedCode($parent->getChildren(), $this->config);
            }

            return $context->code === null ? $text : $context->fence($text) ?? $text;
        }

        $code = CodeText::inline($element, $this->config);
        if ($code === '') {
            return '';
        }

        // Keep it apart from a backtick it would merge with, or a backslash which would escape it
        $span = Backticks::wrapSpan($code);

        // At the start of a line, a longer delimiter starts a code block unless there are more backticks on that line,
        // which these characters keep some parsers from finding
        $mightBeFence = \strpos($span, '```') === 0 && \preg_match('~\xC2\x85|\xE2\x80[\xA8\xA9]~', $code) === 1;

        // Some parsers have a limit for runs of backticks inside of it as well, and take the rest of one for another run
        $isTooLong = Backticks::longestRun($span) > Backticks::MAX_SPAN_DELIMITER_LENGTH;

        // At the start of a paragraph, `[` from the link and this would define where links with that label go
        $isDefinition = \strpos($code, ']:') !== false && $element->isDescendantOf('a');

        // Some parsers skip any whitespace first, and would take the closing delimiter for the code
        $isBlank = \trim($code, " \t") === '';

        // Some parsers end emphasis at the first delimiter for it, even one inside of code. The text before this isn't
        // escaped for strikethrough, so that could start anywhere.
        $mightEndEmphasis = \strpos($code, '~~') !== false
            || ($this->hasEmphasisDelimiter($code) && $element->isDescendantOf(['b', 'em', 'i', 'strong']));

        if ($isTooLong || $mightBeFence || $isDefinition || $isBlank || $mightEndEmphasis || PrecedingMarkdown::endsInUrl($element, $span)) {
            $span = RawHtml::fromCode($code);
        }

        return (PrecedingMarkdown::endsInDelimiterHazard($element) ? ' ' : '') . $span;
    }

    /**
     * @return string[]
     */
    public function getSupportedTags(): array
    {
        return ['code'];
    }

    private function hasEmphasisDelimiter(string $code): bool
    {
        $delimiters = '*';
        if ($this->config !== null) {
            $delimiters = Coerce::toString($this->config->getOption('bold_style')) . Coerce::toString($this->config->getOption('italic_style'));
        }

        return $delimiters !== '' && \strpbrk($code, $delimiters) !== false;
    }
}
