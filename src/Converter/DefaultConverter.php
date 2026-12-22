<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown\Converter;

use League\HTMLToMarkdown\Configuration;
use League\HTMLToMarkdown\ConfigurationAwareInterface;
use League\HTMLToMarkdown\ElementInterface;
use League\HTMLToMarkdown\RawHtml;

class DefaultConverter implements ConverterInterface, ConfigurationAwareInterface
{
    public const DEFAULT_CONVERTER = '_default';

    /** @var Configuration */
    protected $config;

    public function setConfig(Configuration $config): void
    {
        $this->config = $config;
    }

    public function convert(ElementInterface $element): string
    {
        // If strip_tags is false (the default), preserve tags that don't have Markdown equivalents,
        // such as <span> nodes on their own.
        if ($this->config->getOption('strip_tags', false)) {
            // The contents of tags such as <style> are text which hasn't been escaped, unlike the Markdown inside of others
            if ($element->getTagName() === '#cdata-section') {
                return (new TextConverter())->convert($element);
            }

            $markdown = $element->getValue();

            // The text of a block would otherwise run into the text which follows it.
            // Scripts and styles only start an HTML block, but don't break up the text around them.
            $tag = $element->getTagName();
            if (RawHtml::isBlockTag($tag) && ! \in_array($tag, ['script', 'style'], true) && \trim($markdown) !== '') {
                $trimmed = \rtrim($markdown);
                if ($this->config->getOption(RawHtml::IS_INSIDE_INLINE_MARKDOWN)) {
                    // Whitespace at its end can also separate it from what follows an element around it
                    return $trimmed . ($element->getNextSibling() === null && $trimmed === $markdown ? '' : ' ');
                }

                return $trimmed . "\n\n";
            }

            return $markdown;
        }

        $markdown = RawHtml::fromElement($element);

        // Tables are only handled here if TableConverter is not used
        if ($element->getTagName() === 'table') {
            $markdown .= "\n\n";
        }

        return $markdown;
    }

    /**
     * @return string[]
     */
    public function getSupportedTags(): array
    {
        return [self::DEFAULT_CONVERTER];
    }
}
