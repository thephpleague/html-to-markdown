<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown\Converter;

use League\HTMLToMarkdown\Backticks;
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
            return RawHtml::fromCode($this->getContent($element), 'pre');
        }

        $codeBlock = $this->convertToFencedCodeBlock($element);
        $markdown  = Backticks::withReliableEnd($codeBlock);

        // Some parsers would take the items after this one for part of an HTML block, or the marker for an underline
        if ($markdown !== $codeBlock && $element->isDescendantOf('li')) {
            $markdown = '<wbr>' . $markdown;
        }

        return $markdown . "\n\n";
    }

    private function getContent(ElementInterface $element): string
    {
        return RawHtml::getContentWithoutTags($element, ['pre']);
    }

    private function convertToFencedCodeBlock(ElementInterface $element): string
    {
        // Markdown ends a line at any of these, but whatever is around this only indents or prefixes lines ending in `\n`
        $preContent = \str_replace(["\r\n", "\r"], "\n", $this->getContent($element));

        // A newline right after the <pre> start tag is not part of the content (HTML spec), but the parser keeps it.
        // Not done in getContent(), as a <pre> kept as raw HTML gets this newline dropped when it is rendered.
        $preContent = \preg_replace('/^\n/', '', $preContent);
        \assert($preContent !== null);

        // A nested code tag has already been converted into a fenced code block, so there's nothing more to convert
        $trimmedContent = \trim($preContent);
        if ($this->isFencedCodeBlock($trimmedContent)) {
            $hasCustomFence = $this->config !== null && $this->config->getOption(Backticks::HAS_CUSTOM_FENCE) === true;

            return $hasCustomFence ? $trimmedContent : Backticks::withFenceLanguage($trimmedContent);
        }

        // If the execution reaches this point it means it's just a pre tag, with no code tag nested

        // Empty lines are a special case
        if ($preContent === '') {
            return "```\n```";
        }

        // Ensure there's a newline at the end
        if (\strrpos($preContent, "\n") !== \strlen($preContent) - \strlen("\n")) {
            $preContent .= "\n";
        }

        $fence = Backticks::fenceFor($preContent);

        return $fence . "\n" . $preContent . $fence;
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
