<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown\Converter;

use League\HTMLToMarkdown\Configuration;
use League\HTMLToMarkdown\ConfigurationAwareInterface;
use League\HTMLToMarkdown\ElementInterface;
use League\HTMLToMarkdown\RawHtml;

class DivConverter implements ConverterInterface, ConfigurationAwareInterface
{
    /** @var Configuration */
    protected $config;

    public function setConfig(Configuration $config): void
    {
        $this->config = $config;
    }

    public function convert(ElementInterface $element): string
    {
        if ($this->config->getOption('strip_tags', false)) {
            $markdown = $element->getValue();
            // Some parsers only end the HTML of code or a comment at the end of a line, which a custom converter could add to
            if (! $this->isAtEndOfHeading($element) || \preg_match('~(?:</pre>|-->)\s*+\z~', $markdown) === 1) {
                return $markdown . "\n\n";
            }

            // The heading ends the line itself, and a blank line would separate it from its underline
            return \substr($markdown, -2) === "\n\n" ? $markdown : \rtrim($markdown, "\n");
        }

        return RawHtml::fromElement($element, false, $this->config);
    }

    /**
     * @return string[]
     */
    public function getSupportedTags(): array
    {
        return ['div'];
    }

    private function isAtEndOfHeading(ElementInterface $element): bool
    {
        for ($node = $element; $node !== null; $node = $node->getParent()) {
            $tag = $node->getTagName();
            if (\preg_match('/^h[1-6]\z/', $tag) === 1) {
                return true;
            }

            // Something is output after the contents of these, or they have line breaks of their own
            if (\in_array($tag, ['a', 'blockquote', 'li', 'td', 'th'], true)) {
                return false;
            }

            for ($next = $node->getNextSibling(); $next !== null; $next = $next->getNextSibling()) {
                if (! $next->isWhitespace()) {
                    return false;
                }
            }
        }

        return false;
    }
}
