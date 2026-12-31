<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown;

use League\HTMLToMarkdown\Converter\CommentConverter;
use League\HTMLToMarkdown\Converter\StrikethroughConverter;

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

    /** How far is looked for any output before it's taken to be next to nothing, with each sibling as one step */
    private const MAX_STEPS = 100;

    /** How many steps each level takes, the emphasis's own included, as nested emphasis goes up through every level */
    private const STEPS_PER_LEVEL = 10;

    /** @var Configuration */
    private $config;

    /** @var int */
    private $steps = 0;

    /** @var string[]|null */
    private $tagsToRemove;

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
        $delimiter       = (string) \substr($style, 0, 1);
        $isStrikethrough = $delimiter === '~' && $this->config->getOption(StrikethroughConverter::IS_ENABLED) === true;
        if ($delimiter !== '*' && $delimiter !== '_' && ! $isStrikethrough) {
            return true;
        }

        // Unlike those of emphasis, the delimiters of strikethrough aren't recognized in the same run as any others
        if ($isStrikethrough) {
            $delimiter = '';
            if ($content[0] === '~' || ($leading === '' && $this->getCharacterBefore($element, $delimiter) === '~')) {
                return false;
            }
        }

        // Nested emphasis has its delimiters in the same run, while any in text are escaped
        $first = self::getFirst(\ltrim($content, $delimiter));
        $last  = self::getLast(\rtrim($content, $delimiter));

        if ($delimiter !== '' && ! $this->isClearOfNested($element, $leading, $content, $trailing, $delimiter)) {
            return false;
        }

        $this->steps = 0;
        if ($leading === '' && ($delimiter === '_' || self::isPunctuation($first)) && ! self::isBoundary($this->getCharacterBefore($element, $delimiter))) {
            return false;
        }

        $this->steps = 0;

        return $trailing !== '' || ($delimiter !== '_' && ! self::isPunctuation($last)) || self::isBoundary($this->getCharacterAfter($element, $delimiter));
    }

    /**
     * Whether the delimiters would still be matched with each other when there's other emphasis with the same character
     * inside of them.
     *
     * Delimiters inside of a word can close emphasis as well as open it. Those in `*foo**bar***` only don't close the
     * outer one because the lengths of both add up to a multiple of 3, which isn't so once it's in a longer run with others.
     */
    private function isClearOfNested(ElementInterface $element, string $leading, string $content, string $trailing, string $delimiter): bool
    {
        $count = (int) \preg_match_all('~\\\\.(*SKIP)(*FAIL)|' . \preg_quote($delimiter, '~') . '++~s', $content, $matches, \PREG_OFFSET_CAPTURE);
        if ($count === 0) {
            return true;
        }

        [$lastRun, $lastOffset] = $matches[0][$count - 1];
        $startsNested           = $matches[0][0][1] === 0;
        $endsNested             = $lastOffset + \strlen($lastRun) === \strlen($content);
        if ($startsNested && $endsNested && $count === 2) {
            return true;
        }

        $touchesBefore = $leading === '' && $this->isAfterDelimiter($element, $delimiter);
        if (($startsNested && $touchesBefore) || ($endsNested && $trailing === '' && $this->isBeforeDelimiter($element, $delimiter))) {
            return false;
        }

        if (! $startsNested && ! $touchesBefore) {
            return true;
        }

        // Every other one opens emphasis, as nested emphasis has none of its own inside
        for ($i = $startsNested ? 2 : 0; $i < $count; $i += 2) {
            [$run, $offset] = $matches[0][$i];

            $before = self::getLast((string) \substr($content, \max(0, $offset - 4), \min(4, $offset)));
            $after  = self::getFirst((string) \substr($content, $offset + \strlen($run), 4));
            if (\preg_match('~^\S\S$~u', $before . $after) === 1 && self::isPunctuation($before) === self::isPunctuation($after)) {
                return false;
            }
        }

        return true;
    }

    private function isAfterDelimiter(ElementInterface $element, string $delimiter): bool
    {
        $this->steps = 0;
        foreach ($element instanceof Element ? $element->getPrecedingSiblingValues() : [] as $value) {
            if ($value !== '') {
                return \substr($value, -1) === $delimiter && \substr($value, -2, 1) !== '\\';
            }

            if (++$this->steps > self::MAX_STEPS) {
                return false;
            }
        }

        return false;
    }

    private function isBeforeDelimiter(ElementInterface $element, string $delimiter): bool
    {
        $this->steps = 0;
        for ($sibling = $element->getNextSibling(); $sibling !== null; $sibling = $sibling->getNextSibling()) {
            // Not skipping any delimiters gives those of emphasis, while the ones in text will be escaped
            $character = $this->getFirstCharacter($sibling, '');
            if ($character !== null) {
                return $character === $delimiter && ! $sibling->isText();
            }
        }

        return false;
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
        for ($node = $element; $node instanceof Element; $node = $parent) {
            if (($this->steps += self::STEPS_PER_LEVEL) > self::MAX_STEPS) {
                return '';
            }

            foreach ($node->getPrecedingSiblingValues() as $value) {
                $value = \rtrim($value, $delimiter);
                if ($value !== '') {
                    return self::getLast($value);
                }

                if (++$this->steps > self::MAX_STEPS) {
                    return '';
                }
            }

            $parent    = $node->getParent();
            $character = $this->getCharacterAtEdge($parent, $delimiter);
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
        for ($node = $element; $node !== null; $node = $parent) {
            if (($this->steps += self::STEPS_PER_LEVEL) > self::MAX_STEPS) {
                return '';
            }

            for ($sibling = $node->getNextSibling(); $sibling !== null; $sibling = $sibling->getNextSibling()) {
                $character = $this->getFirstCharacter($sibling, $delimiter);
                if ($character !== null) {
                    return $character;
                }
            }

            $parent    = $node->getParent();
            $character = $this->getCharacterAtEdge($parent, $delimiter);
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
        if ($this->tagsToRemove === null) {
            $this->tagsToRemove = \explode(' ', Coerce::toString($this->config->getOption('remove_nodes') ?? ''));
        }

        if (\in_array($tag, $this->tagsToRemove, true)) {
            return null;
        }

        if ($tag === '#comment') {
            return CommentConverter::isKept($element, $this->config) ? '<' : null;
        }

        if ($tag === 'br' || $element->isBlock()) {
            return ' ';
        }

        if ($tag === 'code' && CodeText::inline($element, $this->config) === '') {
            return null;
        }

        $isEmphasis = \in_array($tag, self::EMPHASIS, true) || StrikethroughConverter::isConverted($element, $this->config);
        $own        = $this->getDelimiterOf($element, $delimiter);
        if ($own !== null && ! $isEmphasis) {
            return $own;
        }

        $inner = null;
        for ($child = $element->hasChildren() ? $element->getNext() : null; $child !== null && $inner === null; $child = $child->getNextSibling()) {
            $inner = $this->getFirstCharacter($child, $delimiter);
        }

        // Emphasis has no delimiters without any content, and they go after any whitespace it starts with
        if ($inner === null || $own === null || \preg_match('~^\s~u', $inner) === 1) {
            return $inner;
        }

        // Some parsers don't take the delimiters of strikethrough for punctuation, so they're the same as text here
        return StrikethroughConverter::isConverted($element, $this->config) ? 'a' : $own;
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

        if (StrikethroughConverter::isConverted($element, $this->config)) {
            return StrikethroughConverter::getLevelsInside($element, $this->config) > 0 ? null : '~';
        }

        // A link without a destination is either kept as HTML or replaced by its contents
        if ($tag === 'a' && $element->getAttribute('href') === '' && (bool) $this->config->getOption('strip_placeholder_links')) {
            return null;
        }

        if ($tag === 'a' || $tag === 'code' || $tag === 'img') {
            return '[';
        }

        // Anything else is kept as HTML if it can be, as this isn't used along with strip_tags
        return RawHtml::isValidTagName($tag) ? '<' : null;
    }
}
