<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown\Converter;

use League\HTMLToMarkdown\Backticks;
use League\HTMLToMarkdown\Coerce;
use League\HTMLToMarkdown\Configuration;
use League\HTMLToMarkdown\ConfigurationAwareInterface;
use League\HTMLToMarkdown\ElementInterface;
use League\HTMLToMarkdown\LineStart;
use League\HTMLToMarkdown\LinkSyntax;
use League\HTMLToMarkdown\NoBreakSpaces;
use League\HTMLToMarkdown\PrecedingMarkdown;
use League\HTMLToMarkdown\RawHtml;

class TextConverter implements ConverterInterface, ConfigurationAwareInterface
{
    /** @var Configuration|null */
    private $config;

    public function setConfig(Configuration $config): void
    {
        $this->config = $config;
    }

    public function convert(ElementInterface $element): string
    {
        $markdown = $element->getValue();

        if (\strpos($markdown, "\n") === 0 && ! $this->needsWordSeparator($element)) {
            $markdown = \ltrim($markdown, "\n");
        }

        // Replace sequences of invisible characters with spaces, other than those which keep text on the same line
        $markdown = \preg_replace('~[^\S' . NoBreakSpaces::CHARACTERS . ']+~u', ' ', $markdown);
        \assert(\is_string($markdown));

        // Escape the following characters: '*', '_', '[', ']', '|' and '\'
        $parent    = $element->getParent();
        $isEscaped = ! $this->isInsideKeptDiv($parent);
        if ($isEscaped) {
            $markdown = $this->escapeCharacters($element, $markdown);

            // After spaces, it would only make a heading at the start of a line
            $pattern  = \strpos($markdown, ' #') === 0 && $this->mightStartHeading($element) ? '~^(?: ++(?=#{1,6}(?: |\z))|(?=#))~' : '~^(?=#)~';
            $markdown = \preg_replace($pattern, '$0\\\\', $markdown);
            \assert(\is_string($markdown));
        }

        if ($this->isOwnLineAfterBreak($element) && ! $this->isInsideRawHtmlBlock($parent)) {
            // It would otherwise underline the line before it as a setext heading
            $markdown = \preg_replace('~^( *+)(?=(?:=++|-++)\s*+\z)~u', '$1\\\\', $markdown);
            \assert(\is_string($markdown));
        }

        if (\preg_match('~^\s++\z~u', $markdown) === 1) {
            $next = $element->getNext();
            if (! $next || $next->isBlock() || \in_array($next->getTagName(), ['pre', 'table'], true) || $this->isIndentationInList($element, $parent)) {
                $markdown = '';
            }
        }

        $markdown = \htmlspecialchars($markdown, ENT_NOQUOTES, 'UTF-8');

        // The space can be in the next text where emphasis was merged or unwrapped
        $next    = $element->getNextSibling();
        $pattern = '~^ ?+(?:\d{1,9}+(?=[.)])|(?=[-+]))(?=.(?: ' . ($next !== null && $next->isText() ? '|\z' : '') . '))~';
        if (\preg_match($pattern, $markdown, $matches) === 1 && $this->startsLineOutsideOfParagraph($element, $markdown)) {
            // Any `*` is already escaped. A backslash would show if an HTML block before the text reaches it.
            $offset     = \strlen($matches[0]);
            $isAfterRaw = $this->config !== null && $this->config->getOption(RawHtml::MIGHT_NOT_BE_PARSED) === true;
            $marker     = $isAfterRaw ? '&#' . \ord($markdown[$offset]) . ';' : '\\' . $markdown[$offset];
            $markdown   = \substr_replace($markdown, $marker, $offset, 1);
        }

        // A backslash would show where the <div> keeps its text in an HTML block, but a blank line inside of it ends
        // the block, and the <div> could be in the middle of a line, where it's parsed. Markdown takes these as text.
        // An underscore can only make emphasis or a thematic break, and as an entity would break up an autolink in GFM.
        if (! $isEscaped) {
            $markdown = \strtr($markdown, ['*' => '&#42;', '[' => '&#91;', '\\' => '&#92;', ']' => '&#93;', '|' => '&#124;']);
            $markdown = \preg_replace('~^#~u', '&#35;', $markdown);
            \assert(\is_string($markdown));
        }

        $markdown = $this->withoutLinkDefinition($element, $this->withoutNestedLinks($element, $markdown));

        // Right after the `[` of a link, or before one, this would make a footnote out of it with parsers which support them.
        // Some of those would end it at a `]` in code, taking in the backtick before that.
        if (\strpos($markdown, '^') !== false) {
            $pattern  = $element->isDescendantOf('a') ? '~^\s*+\K\^|\^(?=\s*+\z)~u' : '~\^\z~u';
            $markdown = \preg_replace($pattern, '&#94;', $markdown);
            \assert(\is_string($markdown));
        }

        $markdown = Backticks::escapeText($markdown);

        if ($this->config !== null && $this->config->getOption(StrikethroughConverter::IS_ENABLED) === true) {
            // Escaping one like in `/~user` would break up a URL. Anywhere else, or in a link, it could start a deletion.
            $url      = $element->isDescendantOf('a') ? '' : '(?<![^\s(])(?:https?://|www\.)[a-z0-9-][^\s\~]*+(?:(?<=/)\~(?=[\p{L}\p{N}])[^\s\~]*+)*+(*SKIP)(*F)|';
            $markdown = \preg_replace('~' . $url . '\~~iu', $isEscaped ? '\\\\~' : '&#126;', $markdown)
                // A very long URL can run out of the limit for matching it
                ?? \str_replace('~', $isEscaped ? '\\~' : '&#126;', $markdown);
        } else {
            // These could start a code block, which any `~~~` inside of a <pre> would then end.
            // Text split across nodes could still add up to a fence, which has to begin with one having nothing after its tildes
            $markdown = \preg_replace_callback('/~{3,}+|^[^\p{L}~]*+\K~{1,2}+\z/u', static function (array $matches): string {
                return \str_repeat('&#126;', \strlen($matches[0]));
            }, $markdown);
            \assert(\is_string($markdown));
        }

        // On a line of its own, such as `:-`, this would make a table out of the line before it, and any `|` in code after
        // it would then end the code. Text split across nodes could add up to one. As `- ` can't, it's left as a list marker.
        if (\preg_match('~^\s*+\K(?!-\s)[:-](?=[:-]*+\s*+\z)~u', $markdown, $matches, PREG_OFFSET_CAPTURE) === 1 && $this->mightStartLine($element)) {
            $markdown = \substr_replace($markdown, $matches[0][0] === ':' ? '&#58;' : '&#45;', $matches[0][1], 1);
        }

        // Paragraphs do this on their own
        if ($this->startsItemOrQuote($element) && ($line = \ltrim($markdown, ' ')) !== '') {
            // The item or quote trims these spaces where it really starts, but they're needed after text that wasn't found
            return \str_repeat(' ', \strlen($markdown) - \strlen($line)) . LineStart::escape($line);
        }

        return $markdown;
    }

    /**
     * @return string[]
     */
    public function getSupportedTags(): array
    {
        return ['#text'];
    }

    private function escapeCharacters(ElementInterface $element, string $text): string
    {
        if (\strpos($text, '_') === false || $element->isDescendantOf('a')) {
            $text = \preg_replace('~[*_\\[\\]|\\\\]~u', '\\\\$0', $text);
            \assert(\is_string($text));

            return $text;
        }

        $text = \preg_replace_callback('~\S++~u', static function (array $matches): string {
            // A backslash would break up a URL or email address where the parser makes a link of it. An underscore between
            // letters isn't emphasis in CommonMark, but it's still escaped in other words for parsers where it can be.
            $isLink = \preg_match('~(?:https?|ftp)://|www\.|[\p{L}\p{N}.+_-]@[\p{L}\p{N}_-]++\.~iu', $matches[0]) === 1;
            $word   = \preg_replace(($isLink ? '~(?<=[\p{L}\p{N}])_++(?=[\p{L}\p{N}])(*SKIP)(*F)|' : '~') . '[*_\\[\\]|\\\\]~u', '\\\\$0', $matches[0]);
            \assert(\is_string($word));

            return $word;
        }, $text);
        \assert(\is_string($text));

        return $text;
    }

    /**
     * Some parsers ignore the backslashes before brackets in the text of a link, which can also reach past the end of one
     * that they don't recognize
     */
    private function withoutNestedLinks(ElementInterface $element, string $markdown): string
    {
        if (\strpos($markdown, '\\[') === false && \strpos($markdown, '\\]') === false) {
            return $markdown;
        }

        // One without a destination isn't output as a link
        $next = null;
        for ($link = $element; $link !== null && ($link->getTagName() !== 'a' || $link->getAttribute('href') === ''); $link = $link->getParent()) {
            $next = $next ?? $link->getNextSibling();
        }

        if ($link === null && ! $this->hasPrecedingDelimiter(']')) {
            return $markdown;
        }

        // What comes next could start with a `(`, unless that's the end of the link or other text
        $mightEndBeforeUrl = $link === null
            || ($next !== null && ! ($next->isText() && \preg_match('~^\s*+[^\s\p{C}\p{Z}(]~u', $next->getValue()) === 1));

        $mightBeLink = \strpos($markdown, '\\](') !== false
            || \strpos($markdown, '!\\[') !== false
            || (\substr($markdown, -2) === '\\]' && $mightEndBeforeUrl)
            || (\strpos($markdown, '\\[') === 0 && PrecedingMarkdown::getEndOfInlineContent($element) === '!');

        // The same parsers find the end of the link by pairing up brackets, so either all of them are encoded or none
        if (! $mightBeLink && ($link === null || ! LinkSyntax::hasUnpairedBrackets($markdown))) {
            return $markdown;
        }

        return \str_replace(['\\[', '\\]'], ['&#91;', '&#93;'], $markdown);
    }

    /**
     * With the `[` of a link at the start of a line, some parsers would take that line for where links with a label go,
     * and leave it out
     */
    private function withoutLinkDefinition(ElementInterface $element, string $markdown): string
    {
        if (\strpos($markdown, ':') === false || ! ($this->hasPrecedingDelimiter('[') || $element->isDescendantOf('a'))) {
            return $markdown;
        }

        $end = PrecedingMarkdown::getEndOfInlineContent($element, 2);
        if (\substr($end, -1) === ']') {
            $pattern = '~(?:^|\\\\\]) ?\K:~';
        } else {
            $pattern = $end === '] ' ? '~(?:^|\\\\\] ?)\K:~' : '~\\\\\] ?\K:~';
        }

        return \preg_replace($pattern, '&#58;', $markdown) ?? $markdown;
    }

    private function hasPrecedingDelimiter(string $delimiter): bool
    {
        return $this->config !== null
            && \strpos(Coerce::toString($this->config->getOption(PrecedingMarkdown::DELIMITERS) ?? ''), $delimiter) !== false;
    }

    private function needsWordSeparator(ElementInterface $element): bool
    {
        $before = PrecedingMarkdown::getEndOfInlineContent($element);

        return $before !== '' && \rtrim($before) === $before;
    }

    /**
     * Whether the text could end up at the start of a line, after another line of the same paragraph
     */
    private function mightStartLine(ElementInterface $element): bool
    {
        // Paragraphs escape each of their lines
        if ($element->isDescendantOf('p')) {
            return false;
        }

        // These put a marker before their contents. So does a blockquote, but it could carry on another one before it.
        $boundaries = ['h3', 'h4', 'h5', 'h6', 'li'];
        if ($this->config !== null && $this->config->getOption(RawHtml::FLATTENS_TABLE_CELLS) === true) {
            // Cells are put on one line, and the others aren't output where they are
            $boundaries = \array_merge($boundaries, ['caption', 'col', 'colgroup', 'td', 'th']);
        }

        return PrecedingMarkdown::endsInNewline($element, \array_flip($boundaries));
    }

    private function isInsideKeptDiv(?ElementInterface $parent): bool
    {
        return $parent !== null
            && $parent->getTagName() === 'div'
            && ! ($this->config !== null && $this->config->getOption('strip_tags', false));
    }

    /**
     * Whether the text is directly inside of a block which isn't converted to Markdown, where a backslash would show
     */
    private function isInsideRawHtmlBlock(?ElementInterface $parent): bool
    {
        if ($parent === null) {
            return false;
        }

        $tag = $parent->getTagName();

        return RawHtml::isBlockTag($tag) && ! \in_array($tag, ['blockquote', 'body', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'html', 'li', 'p'], true);
    }

    /**
     * Whether the text could be the first on its line, somewhere that a backslash wouldn't show
     */
    private function mightStartHeading(ElementInterface $element): bool
    {
        $block = $element->getParent();
        while ($block !== null && ! RawHtml::isBlockTag($block->getTagName())) {
            $block = $block->getParent();
        }

        $isStripped = $this->config !== null && $this->config->getOption('strip_tags', false);
        if (! $isStripped && $block !== null && ! \in_array($block->getTagName(), ['blockquote', 'body', 'h1', 'h2', 'html', 'li', 'p'], true)) {
            return false;
        }

        $before = \rtrim(PrecedingMarkdown::getEndOfSiblings($element), ' ');

        return $before === '' || \substr($before, -1) === "\n";
    }

    private function startsItemOrQuote(ElementInterface $element): bool
    {
        $parent = $element->getParent();

        return $parent !== null && \in_array($parent->getTagName(), ['blockquote', 'li'], true) && ! PrecedingMarkdown::hasContent($element);
    }

    /**
     * Whether whitespace is at the start of a line directly inside of a list, where it would indent the next list item
     */
    private function isIndentationInList(ElementInterface $element, ?ElementInterface $parent): bool
    {
        if ($parent === null || ! \in_array($parent->getTagName(), ['ol', 'ul'], true) || ! RawHtml::startsLine($element)) {
            return false;
        }

        if (PrecedingMarkdown::getEndOfSiblings($element) !== '') {
            return true;
        }

        // At the start of the list, it could still separate words unless an item comes next
        $siblings = 0;
        for ($next = $element->getNextSibling(); $next !== null && $siblings < PrecedingMarkdown::MAX_SIBLINGS; $next = $next->getNextSibling()) {
            if ($next->getTagName() !== '#comment' && ! $next->isWhitespace()) {
                return $next->getTagName() === 'li';
            }

            $siblings++;
        }

        return false;
    }

    /**
     * Whether the text starts a line of the body, or one of a list item or blockquote other than its first, with no other
     * block in between
     */
    private function startsLineOutsideOfParagraph(ElementInterface $element, string $markdown): bool
    {
        $isInLink = false;
        $around   = [];
        $parent   = $element->getParent();
        while ($parent !== null && ! RawHtml::isBlockTag($parent->getTagName())) {
            $isInLink = $isInLink || ($parent->getTagName() === 'a' && $parent->getAttribute('href') !== '');
            if (! $this->isStrippedInlineTag($parent->getTagName())) {
                $around[$parent->getTagName()] = true;
            }

            $parent = $parent->getParent();
        }

        if ($parent !== null && $parent->getTagName() === 'body') {
            // Links take care of their own lines. With another tag or delimiter before the text, it isn't what starts the line.
            // Four spaces could make a code block out of it, where a backslash would show.
            return ! $isInLink
                && (PrecedingMarkdown::endsInNewline($element, $around) || $this->startsDocument($element, $around))
                && ! PrecedingMarkdown::endsInSpaces($element, \strpos($markdown, ' ') === 0 ? 3 : 4, $around);
        }

        if ($parent === null || ! \in_array($parent->getTagName(), ['blockquote', 'li'], true)) {
            return false;
        }

        return PrecedingMarkdown::endsInNewline($element, [$parent->getTagName() => true]);
    }

    /**
     * Whether nothing but whitespace has been output before the text. Older versions of libxml mostly put it in a <p> there.
     *
     * @param array<string, mixed> $around Tags as keys, for which something is output before their contents
     */
    private function startsDocument(ElementInterface $element, array $around): bool
    {
        $siblings = 0;
        for ($node = $element; $node !== null; $node = $node->getParent()) {
            if (isset($around[$node->getTagName()]) || PrecedingMarkdown::hasContent($node, $siblings)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether nothing is output for an inline tag itself, only for what's in it
     */
    private function isStrippedInlineTag(string $tag): bool
    {
        if ($this->config === null) {
            return false;
        }

        if ($tag === 'a') {
            return (bool) $this->config->getOption('strip_placeholder_links', false);
        }

        return (bool) $this->config->getOption('strip_tags', false)
            && ! \in_array($tag, StrikethroughConverter::addTags(['b', 'em', 'i', 'strong'], $this->config), true);
    }

    private function isOwnLineAfterBreak(ElementInterface $element): bool
    {
        $previous = $element->getPreviousSibling();
        if ($previous === null) {
            return false;
        }

        // Only whitespace might be between the two where emphasis was merged or unwrapped
        if ($previous->getTagName() !== 'br' && ! ($previous->isText() && \substr(\rtrim(PrecedingMarkdown::getEndOfSiblings($element), ' '), -1) === "\n")) {
            return false;
        }

        $next = $element->getNextSibling();

        // The rest of the line can be in other text where emphasis was merged or unwrapped
        return $next === null || $next->isBlock() || \in_array($next->getTagName(), ['#text', 'br', 'pre', 'table'], true);
    }
}
