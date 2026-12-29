<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown\Converter;

use League\HTMLToMarkdown\Backticks;
use League\HTMLToMarkdown\Configuration;
use League\HTMLToMarkdown\ConfigurationAwareInterface;
use League\HTMLToMarkdown\ElementInterface;
use League\HTMLToMarkdown\EmphasisNeighbors;
use League\HTMLToMarkdown\LineStart;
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
            $markdown = \preg_replace('~([*_\\[\\]|\\\\])~u', '\\\\$1', $markdown);
            \assert(\is_string($markdown));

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

        if (\preg_match('~^[-+] ~', $markdown) === 1 && $this->isAfterBreakInListItem($element)) {
            // Any `*` is already escaped
            $markdown = '\\' . $markdown;
        }

        if (\preg_match('~^\s++\z~u', $markdown) === 1) {
            $next = $element->getNext();
            if (! $next || $next->isBlock() || \in_array($next->getTagName(), ['pre', 'table'], true) || $this->isIndentationInList($element, $parent)) {
                $markdown = '';
            }
        }

        $markdown = \htmlspecialchars($markdown, ENT_NOQUOTES, 'UTF-8');

        // A backslash would show where the <div> keeps its text in an HTML block, but a blank line inside of it ends
        // the block, and the <div> could be in the middle of a line, where it's parsed. Markdown takes these as text.
        // An underscore can only make emphasis or a thematic break, and as an entity would break up an autolink in GFM.
        if (! $isEscaped) {
            $markdown = \strtr($markdown, ['*' => '&#42;', '[' => '&#91;', '\\' => '&#92;', ']' => '&#93;', '|' => '&#124;']);
            $markdown = \preg_replace('~^#~u', '&#35;', $markdown);
            \assert(\is_string($markdown));
        }

        // Right after the `[` of a link, or before one, this would make a footnote out of it with parsers which support them.
        // Some of those would end it at a `]` in code, taking in the backtick before that.
        if (\strpos($markdown, '^') !== false) {
            $pattern  = $element->isDescendantOf('a') ? '~^\s*+\K\^|\^(?=\s*+\z)~u' : '~\^\z~u';
            $markdown = \preg_replace($pattern, '&#94;', $markdown);
            \assert(\is_string($markdown));
        }

        $markdown = Backticks::escapeText($markdown);

        // These could start a code block, which any `~~~` inside of a <pre> would then end.
        // Text split across nodes could still add up to a fence, which has to begin with one having nothing after its tildes
        $markdown = \preg_replace_callback('/~{3,}+|^[^\p{L}~]*+\K~{1,2}+\z/u', static function (array $matches): string {
            return \str_repeat('&#126;', \strlen($matches[0]));
        }, $markdown);
        \assert(\is_string($markdown));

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
     * Whether the text starts a line of a list item other than its first, with no other block in between
     */
    private function isAfterBreakInListItem(ElementInterface $element): bool
    {
        $parent = $element->getParent();
        while ($parent !== null && ! RawHtml::isBlockTag($parent->getTagName())) {
            $parent = $parent->getParent();
        }

        return $parent !== null && $parent->getTagName() === 'li' && PrecedingMarkdown::endsInNewline($element, ['li' => true]);
    }

    private function isOwnLineAfterBreak(ElementInterface $element): bool
    {
        // Its delimiters would otherwise keep this from being at the start of the line
        if ($this->isInsideEmphasisWithoutDelimiters($element)) {
            return PrecedingMarkdown::getEndOfInlineContent($element) === "\n";
        }

        $previous = $element->getPreviousSibling();
        if ($previous === null || $previous->getTagName() !== 'br') {
            return false;
        }

        $next = $element->getNextSibling();

        return $next === null || $next->isBlock() || \in_array($next->getTagName(), ['br', 'pre', 'table'], true);
    }

    /**
     * Whether nothing is output between the text and emphasis which has no delimiters, as it's inside of the same kind
     */
    private function isInsideEmphasisWithoutDelimiters(ElementInterface $element): bool
    {
        $isStripped = $this->config !== null && $this->config->getOption('strip_tags', false);
        for ($parent = $element->getParent(); $parent !== null && ! RawHtml::isBlockTag($parent->getTagName()); $parent = $parent->getParent()) {
            $kind = EmphasisNeighbors::getKind($parent->getTagName());
            if ($kind !== '' || ! $isStripped) {
                return $kind !== '' && EmphasisNeighbors::isInsideOfSameKind($parent, $kind);
            }
        }

        return false;
    }
}
