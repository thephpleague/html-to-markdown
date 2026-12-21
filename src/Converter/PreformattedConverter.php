<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown\Converter;

use League\HTMLToMarkdown\Backticks;
use League\HTMLToMarkdown\CodeText;
use League\HTMLToMarkdown\Configuration;
use League\HTMLToMarkdown\ConfigurationAwareInterface;
use League\HTMLToMarkdown\ElementInterface;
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
        if (RawHtml::cannotBeFenced($element, $this->config)) {
            $text = CodeText::preformatted($element, $this->config);
            // The HTML parser will discard the first newline immediately after <pre>.
            if (\substr($text, 0, 1) === "\n") {
                $text = "\n" . $text;
            }

            return RawHtml::fromCode($text, 'pre');
        }

        $custom = $this->config === null ? null : $this->config->getOption(CodeText::CUSTOM_CODE);
        $code   = CodeText::getOnlyCodeChild($element);
        $text   = CodeText::preformatted($code ?? $element, $this->config);
        if ($custom instanceof ElementInterface) {
            if ($this->isFencedCodeBlock(\trim($text))) {
                return \trim($text) . "\n\n";
            }

            $code = $custom;
        }

        $language = $code === null ? '' : $this->getLanguage($code);
        $fence    = Backticks::fenceFor($text);

        if ($text !== '' && \substr($text, -1) !== "\n") {
            $text .= "\n";
        }

        return $fence . $language . "\n" . $text . $fence . "\n\n";
    }

    private function getLanguage(ElementInterface $code): string
    {
        $classes = \preg_split('/\s+/', $code->getAttribute('class'), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($classes as $class) {
            if (\strpos($class, 'language-') === 0) {
                return \str_replace('`', '', (string) \substr($class, \strlen('language-')));
            }
        }

        return '';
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
