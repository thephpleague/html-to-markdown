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
        $original       = PreformattedCode::getContext($this->config);
        $startsWithCode = $original !== null && $original->startsWithCode;
        if (RawHtml::cannotBeFenced($element, $this->config)) {
            $text = CodeText::preformatted($element, $this->config, $startsWithCode);
            // The HTML parser will discard the first newline immediately after <pre>.
            if (\substr($text, 0, 1) === "\n") {
                $text = "\n" . $text;
            }

            return RawHtml::fromCode($text, 'pre');
        }

        $pre    = $original ?? new PreformattedCode($element->getChildren(), $this->config);
        $source = $original === null && $pre->code !== null ? $pre->code : $element;
        $text   = CodeText::preformatted($source, $this->config, $startsWithCode);
        // Without a configuration, there's no way to tell whether the code was already converted
        $mayBeConverted = $this->config === null || ($original !== null && $pre->code !== null);
        if ($mayBeConverted && $this->isFencedCodeBlock(\trim($text))) {
            return \trim($text) . "\n\n";
        }

        return $pre->fence($text) . "\n\n";
    }

    private function isFencedCodeBlock(string $markdown): bool
    {
        if (\preg_match('/^(`{3,})[^`\n]*\n(.*\n)?\1\z/s', $markdown, $matches) !== 1) {
            return false;
        }

        // Anything else containing a fence of its own would end the block early
        return Backticks::longestRun($matches[2] ?? '') < \strlen($matches[1]);
    }

    /**
     * @return string[]
     */
    public function getSupportedTags(): array
    {
        return ['pre'];
    }
}
