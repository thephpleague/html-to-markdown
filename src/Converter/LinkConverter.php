<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown\Converter;

use League\HTMLToMarkdown\Configuration;
use League\HTMLToMarkdown\ConfigurationAwareInterface;
use League\HTMLToMarkdown\ElementInterface;
use League\HTMLToMarkdown\LineStart;
use League\HTMLToMarkdown\LinkSyntax;
use League\HTMLToMarkdown\RawHtml;

class LinkConverter implements ConverterInterface, ConfigurationAwareInterface
{
    /** @var Configuration */
    protected $config;

    public function setConfig(Configuration $config): void
    {
        $this->config = $config;
    }

    public function convert(ElementInterface $element): string
    {
        $href  = LinkSyntax::escapeDestination($element->getAttribute('href'));
        $title = LinkSyntax::escapeText($element->getAttribute('title'), $this->config);
        $text  = \trim($element->getValue(), "\t\n\r\0\x0B");
        if ($href !== '') {
            $text = $this->keepInOneParagraph($element, $text);
        }

        $destination = LinkSyntax::escapeEntities($href, $this->config);

        if ($title !== '') {
            $markdown = '[' . $text . '](' . $destination . ' "' . $title . '")';
        } elseif ($destination === $href && ($label = $this->getPlainText($text)) !== null && \strpos($label, '|') === false && $this->isSameUrl($href, $label) && $this->isValidAutolink($href)) {
            $markdown = '<' . $href . '>';
        } elseif ($href === 'mailto:' . $text && $this->isValidEmail($text) && \strpbrk($text[0], '!?') === false && ! $this->containsDeletion($text) && $this->canBeAutolink($text)) {
            $markdown = '<' . $text . '>';
        } else {
            $markdown = '[' . $text . '](' . $destination . ')';
        }

        if ($href === '') {
            if ($this->shouldStrip()) {
                $markdown = $text . $this->getSeparator($element);
            } else {
                $markdown = RawHtml::fromElement($element, false, $this->config);
            }
        }

        return $markdown;
    }

    /**
     * @return string[]
     */
    public function getSupportedTags(): array
    {
        return ['a'];
    }

    /**
     * Replaces line breaks which would end the paragraph the link is in, and so the link: any before a blank line, or before
     * a line which could start a block. Some parsers would then make a different link out of its text.
     */
    private function keepInOneParagraph(ElementInterface $element, string $text): string
    {
        if (\strpos($text, "\n") === false) {
            return $text;
        }

        $lineBreak = $this->config->getOption('hard_break') ? "\n" : "  \n";
        if ($this->isInsideAtxHeading($element)) {
            $lineBreak = '<br>';
        }

        $lines        = [];
        $last         = -1;
        $isAfterBlank = false;
        foreach (\explode("\n", $text) as $line) {
            if (\trim($line) === '') {
                $isAfterBlank = true;
                continue;
            }

            if ($last >= 0) {
                $isBlockStart = LineStart::mightStartBlock($line);
                if ($isBlockStart || $isAfterBlank || $lineBreak === '<br>') {
                    $lines[$last] = \rtrim($lines[$last]) . ($isBlockStart ? '<br>' : $lineBreak);
                    $line         = \ltrim($line);
                } else {
                    $lines[$last] .= "\n";
                }
            }

            $lines[++$last] = $line;
            $isAfterBlank   = false;
        }

        return \implode('', $lines);
    }

    /**
     * What keeps the text of a stripped link apart from what follows, in place of the blank line after a block at its end
     */
    private function getSeparator(ElementInterface $element): string
    {
        $value   = $element->getValue();
        $content = \rtrim($value);
        if ($content === '' || \strpos($value, "\n\n", \strlen($content)) === false) {
            return '';
        }

        if (LineStart::endsInDashes($value)) {
            return "\n\n";
        }

        $next = $element->getNextSibling();
        if ($next !== null && $next->getTagName() === 'br') {
            return '';
        }

        if (! $this->config->getOption(RawHtml::IS_INSIDE_INLINE_MARKDOWN)) {
            return "\n\n";
        }

        return RawHtml::isFollowedInline($element, $this->config) ? ' ' : '';
    }

    private function isInsideAtxHeading(ElementInterface $element): bool
    {
        for ($parent = $element->getParent(); $parent !== null; $parent = $parent->getParent()) {
            if (\preg_match('/^h[1-6]\z/', $parent->getTagName()) === 1) {
                return ! HeaderConverter::isSetext($parent, $this->config);
            }
        }

        return false;
    }

    /**
     * Undoes the escaping of text, or returns null where the Markdown has more than text in it
     */
    private function getPlainText(string $markdown): ?string
    {
        // Text has all of these escaped, and its line breaks collapsed, so any others came from elements inside of the link
        if (\preg_match('~^(?:\\\\[*_\[\]|\\\\#\~]|[^*_\[\]|\\\\`<>\n])*+\z~u', $markdown) !== 1 || $this->containsDeletion($markdown)) {
            return null;
        }

        $text = \preg_replace('~\\\\(.)~u', '$1', $markdown);
        \assert(\is_string($text));

        // These were escaped last, so are undone first
        return \htmlspecialchars_decode(\str_replace(['&#96;', '&#94;', '&#91;', '&#93;'], ['`', '^', '[', ']'], $text), \ENT_NOQUOTES);
    }

    /**
     * Along with strikethrough, text has its tildes escaped, so any others are delimiters which an autolink would show
     */
    private function containsDeletion(string $markdown): bool
    {
        return $this->config->getOption(StrikethroughConverter::IS_ENABLED) === true
            && \preg_match('/(?<!\\\\)~/', $markdown) === 1;
    }

    private function isSameUrl(string $href, string $label): bool
    {
        // The label may show characters which are percent-encoded in the href, such as a `/` for `%2F`
        return \rawurldecode($href) === \rawurldecode($label);
    }

    private function isValidAutolink(string $href): bool
    {
        return $this->canBeAutolink($href) && (\preg_match('/^[A-Za-z][A-Za-z0-9.+-]{1,31}:[^<>\x00-\x20]*/i', $href) === 1);
    }

    /**
     * Where Markdown isn't parsed, a browser takes an autolink for a tag, with anything after a `/` in it as an attribute.
     *
     * Parsers disagree on where that is, such as after a blank line inside of a <div>, so anything which could give an
     * attribute a value is never autolinked. No meaningful attribute has a `?` or `#` in its name, which leaves query
     * strings alone, but a quoted value in one could be followed by another attribute.
     *
     * Some parsers also take one such as `tel:123` for a tag with an attribute, which starts an HTML block.
     */
    private function canBeAutolink(string $target): bool
    {
        return $this->config->getOption('use_autolinks')
            && $this->config->getOption(RawHtml::MIGHT_NOT_BE_PARSED) !== true
            && \preg_match('~=\'|/[^/=?#]++=|^\w++:[\w:.-]*+(?:=|/?\z)~', $target) === 0;
    }

    private function isValidEmail(string $email): bool
    {
        // Email validation is messy business, but this should cover most cases
        return \filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    private function shouldStrip(): bool
    {
        return \boolval($this->config->getOption('strip_placeholder_links') ?? false);
    }
}
