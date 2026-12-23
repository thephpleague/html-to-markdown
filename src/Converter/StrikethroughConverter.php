<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown\Converter;

use League\HTMLToMarkdown\Configuration;
use League\HTMLToMarkdown\Element;
use League\HTMLToMarkdown\ElementInterface;

/**
 * Not part of the default environment, as strikethrough isn't part of the original Markdown syntax
 */
class StrikethroughConverter extends EmphasisConverter
{
    /**
     * Set on the configuration during a conversion: whether this converter is used, which makes tildes in text special
     *
     * @internal
     */
    public const IS_ENABLED = '__INTERNAL_converts_strikethrough';

    private const TAGS = ['del', 's', 'strike'];

    /**
     * Adds the tags of this converter to those of emphasis, if it's used
     *
     * @internal
     *
     * @param string[] $tagNames
     *
     * @return string[]
     */
    public static function addTags(array $tagNames, Configuration $config): array
    {
        return $config->getOption(self::IS_ENABLED) === true ? \array_merge($tagNames, self::TAGS) : $tagNames;
    }

    /**
     * Whether the element is directly inside of another deletion, which already has the delimiters for both
     *
     * @internal
     */
    public static function isNested(ElementInterface $element): bool
    {
        return $element instanceof Element && $element->getLevelsInside(self::TAGS) > 0;
    }

    /**
     * Whether the element gets delimiters, or is inside of another which has them
     *
     * @internal
     */
    public static function isConverted(ElementInterface $element, Configuration $config): bool
    {
        return \in_array($element->getTagName(), self::addTags([], $config), true) && ! self::isAroundBlock($element);
    }

    /**
     * Delimiters can't go around blocks
     *
     * @internal
     */
    public static function isAroundBlock(ElementInterface $element): bool
    {
        return $element instanceof Element && $element->containsBlock();
    }

    protected function getNormTag(?ElementInterface $element): string
    {
        if ($element === null || ! \in_array($element->getTagName(), self::TAGS, true)) {
            return '';
        }

        return self::isAroundBlock($element) && ! $this->isRemoved($element) ? '' : 'del';
    }

    protected function getStyle(string $tag): string
    {
        return '~~';
    }

    public function convert(ElementInterface $element): string
    {
        return self::isNested($element) ? $element->getValue() : parent::convert($element);
    }

    /**
     * @return string[]
     */
    public function getSupportedTags(): array
    {
        return self::TAGS;
    }
}
