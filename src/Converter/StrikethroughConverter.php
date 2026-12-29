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
     * How many levels up the deletion is which the element is in, or 0 if it isn't in one which gets delimiters
     *
     * @internal
     */
    public static function getLevelsInside(ElementInterface $element, Configuration $config): int
    {
        $tagNames = self::addTags([], $config);

        return $tagNames !== [] && $element instanceof Element ? $element->getLevelsInside($tagNames) : 0;
    }

    /**
     * Whether the element gets delimiters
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

    /**
     * @return string[]
     */
    public function getSupportedTags(): array
    {
        return self::TAGS;
    }
}
