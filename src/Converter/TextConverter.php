<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown\Converter;

use League\HTMLToMarkdown\Backticks;
use League\HTMLToMarkdown\Configuration;
use League\HTMLToMarkdown\ConfigurationAwareInterface;
use League\HTMLToMarkdown\ElementInterface;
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

            $markdown = \preg_replace('~^#~u', '\\\\#', $markdown);
            \assert(\is_string($markdown));
        }

        if ($this->isOwnLineAfterBreak($element) && ! $this->isInsideRawHtmlBlock($parent) && ! HardBreakConverter::escapesListMarker($parent, $element->getValue())) {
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

        // A backslash would show where the <div> keeps its text in an HTML block, but a blank line inside of it ends
        // the block, and the <div> could be in the middle of a line, where it's parsed. Markdown takes these as text.
        // An underscore can only make emphasis or a thematic break, and as an entity would break up an autolink in GFM.
        if (! $isEscaped) {
            $markdown = \strtr($markdown, ['*' => '&#42;', '[' => '&#91;', '\\' => '&#92;', ']' => '&#93;', '|' => '&#124;']);
            $markdown = \preg_replace('~^#~u', '&#35;', $markdown);
            \assert(\is_string($markdown));
        }

        $markdown = Backticks::escapeText($markdown);

        // These could start a code block, which any `~~~` inside of a <pre> would then end.
        // Text split across nodes could still add up to a fence, which has to begin with one having nothing after its tildes
        $markdown = \preg_replace_callback('/~{3,}+|^[^\p{L}~]*+\K~{1,2}+\z/u', static function (array $matches): string {
            return \str_repeat('&#126;', \strlen($matches[0]));
        }, $markdown);
        \assert(\is_string($markdown));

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

    private function isOwnLineAfterBreak(ElementInterface $element): bool
    {
        $previous = $element->getPreviousSibling();
        if ($previous === null || $previous->getTagName() !== 'br') {
            return false;
        }

        $next = $element->getNextSibling();

        return $next === null || $next->isBlock() || \in_array($next->getTagName(), ['br', 'pre', 'table'], true);
    }
}
