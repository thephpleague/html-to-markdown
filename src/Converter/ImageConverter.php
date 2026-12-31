<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown\Converter;

use League\HTMLToMarkdown\Configuration;
use League\HTMLToMarkdown\ConfigurationAwareInterface;
use League\HTMLToMarkdown\ElementInterface;
use League\HTMLToMarkdown\LinkSyntax;

class ImageConverter implements ConverterInterface, ConfigurationAwareInterface
{
    /** @var Configuration|null */
    private $config;

    public function setConfig(Configuration $config): void
    {
        $this->config = $config;
    }

    public function convert(ElementInterface $element): string
    {
        $src   = LinkSyntax::escapeEntities(LinkSyntax::escapeDestination($element->getAttribute('src')), $this->config);
        $alt   = LinkSyntax::escapeText($element->getAttribute('alt'), $this->config);
        $title = LinkSyntax::escapeText($element->getAttribute('title'), $this->config);

        if ($title !== '') {
            // No newlines added. <img> should be in a block-level element.
            // Without a destination, the title would be taken as one.
            return '![' . $alt . '](' . ($src === '' ? '<>' : $src) . ' "' . $title . '")';
        }

        return '![' . $alt . '](' . $src . ')';
    }

    /**
     * @return string[]
     */
    public function getSupportedTags(): array
    {
        return ['img'];
    }
}
