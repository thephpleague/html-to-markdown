<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown\Converter;

use League\HTMLToMarkdown\Backticks;
use League\HTMLToMarkdown\CodeText;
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
            if ($parent === null || $parent->getTagName() !== 'pre' || RawHtml::cannotBeFenced($element, $this->config)) {
                return $text;
            }

            $context = PreformattedCode::getContext($this->config) ?? new PreformattedCode($parent->getChildren(), $this->config);

            return $context->code === null ? $text : $context->fence($text);
        }

        $code = CodeText::inline($element, $this->config);
        if ($code === '') {
            return '';
        }

        // Keep it apart from a backtick it would merge with, or a backslash which would escape it
        return (PrecedingMarkdown::endsInDelimiterHazard($element) ? ' ' : '') . Backticks::wrapSpan($code);
    }

    /**
     * @return string[]
     */
    public function getSupportedTags(): array
    {
        return ['code'];
    }
}
