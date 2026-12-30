<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown\Converter;

use League\HTMLToMarkdown\Backticks;
use League\HTMLToMarkdown\CodeText;
use League\HTMLToMarkdown\Configuration;
use League\HTMLToMarkdown\ConfigurationAwareInterface;
use League\HTMLToMarkdown\ElementInterface;
use League\HTMLToMarkdown\PreformattedCode;
use League\HTMLToMarkdown\RawHtml;

class PreformattedConverter implements ConverterInterface, ConfigurationAwareInterface
{
    /** @var Configuration|null */
    protected $config;

    public function setConfig(Configuration $config): void
    {
        $this->config = $config;
    }

    public function convert(ElementInterface $element): string
    {
        // A custom converter can replace a code child with a text node. A leading break
        // in that output isn't the newline HTML ignores immediately after a <pre>.
        $original = PreformattedCode::getContext($this->config);

        if (RawHtml::cannotBeFenced($element, $this->config)) {
            $text = CodeText::preformatted($element, $this->config, $original !== null && $original->startsWithCode);

            // The HTML parser will discard the first newline immediately after <pre>.
            return RawHtml::fromCode((\substr($text, 0, 1) === "\n" ? "\n" : '') . $text, 'pre');
        }

        $codeBlock = $this->convertToFencedCodeBlock($element, $original);
        $markdown  = Backticks::withReliableEnd($codeBlock);

        // Some parsers would take the items after this one for part of an HTML block, or the marker for an underline
        if ($markdown !== $codeBlock && $element->isDescendantOf('li')) {
            $markdown = '<wbr>' . $markdown;
        }

        return $markdown . "\n\n";
    }

    private function convertToFencedCodeBlock(ElementInterface $element, ?PreformattedCode $original): string
    {
        $pre    = $original ?? new PreformattedCode($element->getChildren(), $this->config);
        $source = $original === null && $pre->code !== null ? $pre->code : $element;
        $text   = CodeText::preformatted($source, $this->config, $original !== null && $original->startsWithCode);
        // One written out in the <pre> is taken for its own fence as well. In a <code> which hasn't been converted yet, it's
        // part of the code, but there's no way to tell without a configuration.
        $mayBeFenced = $this->config === null || $original !== null || $pre->code === null;
        if ($mayBeFenced && $this->isFencedCodeBlock(\trim($text))) {
            $hasCustomFence = $this->config !== null && $this->config->getOption(Backticks::HAS_CUSTOM_FENCE) === true;

            return $hasCustomFence ? \trim($text) : Backticks::withFenceLanguage(\trim($text));
        }

        return $pre->fence($text);
    }

    private function isFencedCodeBlock(string $markdown): bool
    {
        // Some parsers would take a line with a `|` in it as the start of a table instead, depending on the next line
        if (\preg_match('/^(`{3,})[^`|\n]*\n(.*\n)?\1\z/s', $markdown, $matches) !== 1) {
            return false;
        }

        // Anything else containing a fence of its own would end the block early
        return \strlen($matches[1]) <= Backticks::MAX_FENCE_LENGTH && Backticks::longestRun($matches[2] ?? '') < \strlen($matches[1]);
    }

    /**
     * @return string[]
     */
    public function getSupportedTags(): array
    {
        return ['pre'];
    }
}
