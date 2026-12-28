<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown;

/**
 * Remembers the original structure of a pre before a custom converter replaces its children.
 *
 * @internal
 */
final class PreformattedCode
{
    public const CONTEXT = '__INTERNAL_pre_context';

    /** @var ElementInterface|null */
    public $code;

    /** @var bool */
    public $startsWithCode;

    /**
     * @param ElementInterface[] $children
     */
    public function __construct(array $children, ?Configuration $config)
    {
        $this->startsWithCode = isset($children[0]) && CodeText::getTagName($children[0]) === 'code';
        $removed              = CodeText::removedTags($config);
        foreach ($children as $child) {
            if (self::isIgnored($child, $removed)) {
                continue;
            }

            if ($this->code !== null || CodeText::getTagName($child) !== 'code') {
                $this->code = null;

                return;
            }

            $this->code = $child;
        }
    }

    public static function getContext(?Configuration $config): ?self
    {
        $context = $config === null ? null : $config->getOption(self::CONTEXT);

        return $context instanceof self ? $context : null;
    }

    /**
     * Unlike looking through all of the children, this stays fast when it's called for each of them
     */
    public static function hasContentAfter(ElementInterface $code, ?Configuration $config): bool
    {
        $removed = CodeText::removedTags($config);
        for ($sibling = $code->getNextSibling(); $sibling !== null; $sibling = $sibling->getNextSibling()) {
            if (! self::isIgnored($sibling, $removed)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns null if there are too many backticks in the text for a fence
     */
    public function fence(string $text): ?string
    {
        $fence = Backticks::fenceFor($text);
        if (\strlen($fence) > Backticks::MAX_FENCE_LENGTH) {
            return null;
        }

        $language = $this->code === null ? '' : self::getLanguage($this->code);

        if ($text !== '' && \substr($text, -1) !== "\n") {
            $text .= "\n";
        }

        return $fence . $language . "\n" . $text . $fence;
    }

    /**
     * @param string[] $removedTags
     */
    private static function isIgnored(ElementInterface $child, array $removedTags): bool
    {
        $tag = CodeText::getTagName($child);

        return $child->isWhitespace() || $tag === '#comment' || \in_array($tag, $removedTags, true);
    }

    private static function getLanguage(ElementInterface $code): string
    {
        $classes = \preg_split('/\s+/', $code->getAttribute('class'), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($classes as $class) {
            if (\strpos($class, 'language-') === 0) {
                // Some parsers would take a line with a `|` in it as the start of a table instead, depending on the code.
                return \str_replace(['`', '|'], ['', '&#124;'], (string) \substr($class, \strlen('language-')));
            }
        }

        return '';
    }
}
