<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown;

/**
 * Looks at what's output on either side of an emphasis, which decides whether its delimiters are recognized.
 *
 * @internal
 *
 * @see https://spec.commonmark.org/0.31.2/#delimiter-run
 */
final class EmphasisNeighbors
{
    private const EMPHASIS = ['b', 'em', 'i', 'strong'];

    /** How many siblings without any output are looked at before it's taken to be next to nothing */
    private const MAX_STEPS = 100;

    /** @var Configuration */
    private $config;

    /** @var int */
    private $steps = 0;

    public function __construct(Configuration $config)
    {
        $this->config = $config;
    }

    /**
     * Whether delimiters around the given content would be recognized. With punctuation at the inner side of them, such
     * as in `**Note:**text`, they're only recognized next to whitespace or punctuation. Underscores always are.
     */
    public function allowDelimiters(ElementInterface $element, string $leading, string $content, string $trailing, string $style): bool
    {
        $delimiter = (string) \substr($style, 0, 1);
        if ($delimiter !== '*' && $delimiter !== '_') {
            return true;
        }

        // Nested emphasis has its delimiters in the same run, while any in text are escaped
        $first = self::getFirst(\ltrim($content, $delimiter));
        $last  = self::getLast(\rtrim($content, $delimiter));

        $this->steps = 0;
        if ($leading === '' && ($delimiter === '_' || self::isPunctuation($first)) && ! self::isBoundary($this->getCharacterBefore($element, $delimiter))) {
            return false;
        }

        $this->steps = 0;

        return $trailing !== '' || ($delimiter !== '_' && ! self::isPunctuation($last)) || self::isBoundary($this->getCharacterAfter($element, $delimiter));
    }

    /**
     * The first character, without validating the rest of the text
     */
    private static function getFirst(string $text): string
    {
        return \preg_match('~^[^\x80-\xBF][\x80-\xBF]*+~', (string) \substr($text, 0, 4), $matches) === 1 ? $matches[0] : '';
    }

    private static function getLast(string $text): string
    {
        return \preg_match('~[^\x80-\xBF][\x80-\xBF]*+\z~', (string) \substr($text, -4), $matches) === 1 ? $matches[0] : '';
    }

    private static function isPunctuation(string $character): bool
    {
        return \preg_match('~^[\p{P}\p{S}]$~u', $character) === 1;
    }

    private static function isBoundary(string $character): bool
    {
        return $character === '' || \preg_match('~^[\s\p{P}\p{S}]$~u', $character) === 1;
    }

    /**
     * Everything before the element has already been converted
     */
    private function getCharacterBefore(ElementInterface $element, string $delimiter): string
    {
        for ($node = $element; $node instanceof Element; $node = $node->getParent()) {
            foreach ($node->getPrecedingSiblingValues() as $value) {
                $value = \rtrim($value, $delimiter);
                if ($value !== '') {
                    return self::getLast($value);
                }

                if (++$this->steps > self::MAX_STEPS) {
                    return '';
                }
            }

            $character = $this->getCharacterAtEdge($node->getParent(), $delimiter);
            if ($character !== null) {
                return $character;
            }
        }

        return '';
    }

    /**
     * Nothing after the element has been converted yet
     */
    private function getCharacterAfter(ElementInterface $element, string $delimiter): string
    {
        for ($node = $element; $node !== null; $node = $node->getParent()) {
            for ($sibling = $node->getNextSibling(); $sibling !== null; $sibling = $sibling->getNextSibling()) {
                $character = $this->getFirstCharacter($sibling, $delimiter);
                if ($character !== null) {
                    return $character;
                }
            }

            $character = $this->getCharacterAtEdge($node->getParent(), $delimiter);
            if ($character !== null) {
                return $character;
            }
        }

        return '';
    }

    /**
     * What an element outputs next to its contents, or null if what's outside of it is next to them
     */
    private function getCharacterAtEdge(?ElementInterface $parent, string $delimiter): ?string
    {
        if ($parent === null || $parent->isBlock()) {
            return '';
        }

        return $this->getDelimiterOf($parent, $delimiter);
    }

    /**
     * What an element starts with, or null if it has no output
     */
    private function getFirstCharacter(ElementInterface $element, string $delimiter): ?string
    {
        if (++$this->steps > self::MAX_STEPS) {
            return '';
        }

        if ($element->isText()) {
            $value = $element->getValue();

            return $value === '' ? null : self::getFirst($value);
        }

        $tag = $element->getTagName();
        if (\in_array($tag, \explode(' ', Coerce::toString($this->config->getOption('remove_nodes') ?? '')), true)) {
            return null;
        }

        if ($tag === '#comment') {
            return (bool) $this->config->getOption('preserve_comments') ? '<' : null;
        }

        if ($tag === 'br' || $element->isBlock()) {
            return ' ';
        }

        $character = $this->getDelimiterOf($element, $delimiter);
        if ($character !== null) {
            return $character;
        }

        for ($child = $element->hasChildren() ? $element->getNext() : null; $child !== null; $child = $child->getNextSibling()) {
            $character = $this->getFirstCharacter($child, $delimiter);
            if ($character !== null) {
                return $character;
            }
        }

        return null;
    }

    /**
     * Punctuation which an inline element adds around its contents, or null if it adds nothing of its own,
     * or delimiters which would be in the same run
     */
    private function getDelimiterOf(ElementInterface $element, string $delimiter): ?string
    {
        $tag = $element->getTagName();
        if (\in_array($tag, self::EMPHASIS, true)) {
            $style = Coerce::toString($this->config->getOption($tag === 'b' || $tag === 'strong' ? 'bold_style' : 'italic_style'));

            return $style === '' || $style[0] === $delimiter ? null : $style[0];
        }

        if ($tag === 'a' || $tag === 'code' || $tag === 'img') {
            return '[';
        }

        return (bool) $this->config->getOption('strip_tags') ? null : '<';
    }
}
