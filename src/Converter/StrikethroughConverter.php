<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown\Converter;

use League\HTMLToMarkdown\Coerce;
use League\HTMLToMarkdown\Configuration;
use League\HTMLToMarkdown\Element;
use League\HTMLToMarkdown\ElementInterface;
use League\HTMLToMarkdown\Environment;
use League\HTMLToMarkdown\PrecedingMarkdown;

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

    /**
     * Set on the configuration during a conversion: the class of the converter for each of the tags below which has this
     * one, or one extending it
     */
    private const CLASSES = '__INTERNAL_strikethrough_converters';

    private const TAGS = ['del', 's', 'strike'];

    /**
     * Finds out which tags are strikethrough, as any of them can have been given another converter
     *
     * @internal
     */
    public static function configure(Environment $environment): void
    {
        $classes = [];
        foreach (self::TAGS as $tag) {
            $converter = $environment->getConverterByTag($tag);
            if ($converter instanceof self) {
                $classes[$tag] = \get_class($converter);
            }
        }

        $environment->getConfig()->setOption(self::IS_ENABLED, $classes !== []);
        $environment->getConfig()->setOption(self::CLASSES, $classes);
    }

    /**
     * Adds the tags which this converter is used for to those of emphasis
     *
     * @internal
     *
     * @param string[] $tagNames
     *
     * @return string[]
     */
    public static function addTags(array $tagNames, Configuration $config): array
    {
        foreach (self::TAGS as $tag) {
            if (self::getClass($tag, $config) !== null) {
                $tagNames[] = $tag;
            }
        }

        return $tagNames;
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
        return self::getClass($element->getTagName(), $config) !== null && ! self::isAroundBlock($element);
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

    private static function getClass(string $tag, Configuration $config): ?string
    {
        $classes = $config->getOption(self::CLASSES);
        $class   = \is_array($classes) ? $classes[$tag] ?? null : null;

        return \is_string($class) ? $class : null;
    }

    protected function getNormTag(?ElementInterface $element): string
    {
        // One with a converter of its own isn't part of the same run, even if that extends this
        if ($element === null || self::getClass($element->getTagName(), $this->config) !== static::class) {
            return '';
        }

        return self::isAroundBlock($element) && ! $this->isRemoved($element) ? '' : 'del';
    }

    protected function getDelimiterFor(string $tag): string
    {
        return '~~';
    }

    public function convert(ElementInterface $element): string
    {
        $value = $element->getValue();

        // The one around it already has the delimiters for both. Only those which use a converter extending this one are
        // still there by now.
        if (self::getLevelsInside($element, $this->config) > 0) {
            return $value;
        }

        // Code is only kept apart from the delimiters of the tags above, not any others added by a converter extending this
        if (! \in_array($element->getTagName(), self::TAGS, true)) {
            return $value;
        }

        // Next to a `~` from another converter, the delimiters could start a code block, so they're left out there
        $markdown = parent::convert($element);
        if (\preg_match('/^[ \t]*+~{3}/m', $markdown) === 1) {
            return $value;
        }

        // Some parsers would take the escaped one for part of the closing delimiter
        $markdown = \preg_replace('/(?<!\\\\)(?:\\\\{2})*+\K\\\\~(?=~~\s*+\z)/u', '&#126;', $markdown) ?? $markdown;

        return \strpos($markdown, '~') === 0 && PrecedingMarkdown::hasOnlyTildesOnLine($element) ? $value : $markdown;
    }

    private function isRemoved(ElementInterface $element): bool
    {
        return \in_array($element->getTagName(), \explode(' ', Coerce::toString($this->config->getOption('remove_nodes') ?? '')), true);
    }

    /**
     * @return string[]
     */
    public function getSupportedTags(): array
    {
        return self::TAGS;
    }
}
