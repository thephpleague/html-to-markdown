<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown\Converter;

use League\HTMLToMarkdown\Configuration;
use League\HTMLToMarkdown\ConfigurationAwareInterface;
use League\HTMLToMarkdown\ElementInterface;
use League\HTMLToMarkdown\LineStart;
use League\HTMLToMarkdown\RawHtml;

class DefaultConverter implements ConverterInterface, ConfigurationAwareInterface
{
    public const DEFAULT_CONVERTER = '_default';

    /** @var Configuration */
    protected $config;

    /**
     * Set when the <code> converted last is all there is in a <pre>, which is converted right after it
     *
     * @var string|null
     */
    private $codeAttributes;

    public function setConfig(Configuration $config): void
    {
        $this->config = $config;
    }

    public function convert(ElementInterface $element): string
    {
        $tag        = $element->getTagName();
        $isStripped = (bool) $this->config->getOption('strip_tags', false);

        // Without converters of their own, none of these would have been escaped
        if ($tag === '#text') {
            return $this->escapeText($element->getValue());
        }

        if ($tag === '#comment') {
            return $this->convertWith(new CommentConverter(), $element);
        }

        if (\in_array($tag, ['code', 'pre'], true)) {
            if ($element->isDescendantOf(['code', 'pre'])) {
                $this->codeAttributes = $tag === 'code' && $this->isOnlyContentOfPre($element) ? RawHtml::getAttributes($element) : null;

                // Whatever that's converted to takes care of all of its contents
                return $element->getValue();
            }

            $codeAttributes       = $tag === 'pre' ? $this->codeAttributes : null;
            $this->codeAttributes = null;

            if (! $isStripped) {
                return RawHtml::fromCodeElement($element, $codeAttributes);
            }

            // The code inside of it could already be a code block
            if ($tag !== 'pre' || \preg_match('/^\s*+```/', $element->getValue()) !== 1) {
                return $this->escapeText($element->getValue());
            }

            // Only a converter for <pre> would have been given a line of its own
            $markdown = $this->convertWith(new PreformattedConverter(), $element);

            return (\substr($markdown, -2) === "\n\n" ? "\n\n" : '') . $markdown;
        }

        // If strip_tags is false (the default), preserve tags that don't have Markdown equivalents,
        // such as <span> nodes on their own.
        if ($isStripped) {
            // The contents of tags such as <style> are text which hasn't been escaped, unlike the Markdown inside of others
            if ($tag === '#cdata-section') {
                return $this->convertWith(new TextConverter(), $element);
            }

            $markdown = $element->getValue();

            // The text of a block would otherwise run into the text which follows it.
            // Scripts and styles only start an HTML block, but don't break up the text around them.
            if (RawHtml::isBlockTag($tag) && ! \in_array($tag, ['script', 'style'], true) && \trim($markdown) !== '') {
                $trimmed = \rtrim($markdown);
                if ($this->config->getOption(RawHtml::IS_INSIDE_INLINE_MARKDOWN) && ! $this->needsBlankLine($element, $markdown, $trimmed)) {
                    // What comes next might need a line of its own, such as after code kept as HTML
                    if (\substr_count($markdown, "\n", \strlen($trimmed)) === 1) {
                        return $markdown;
                    }

                    return $trimmed . ($trimmed !== $markdown || $this->isFollowedInline($element) ? ' ' : '');
                }

                return $trimmed . "\n\n";
            }

            return $markdown;
        }

        $markdown = RawHtml::fromElement($element, (bool) $this->config->getOption('preserve_comments', false));

        // Tables are only handled here if TableConverter is not used
        if ($tag === 'table') {
            $markdown .= "\n\n";
        }

        return $markdown;
    }

    private function isOnlyContentOfPre(ElementInterface $code): bool
    {
        $parent   = $code->getParent();
        $previous = $code->getPreviousSibling();
        $next     = $code->getNextSibling();

        return $parent !== null && $parent->getTagName() === 'pre'
            && ($previous === null || ($previous->isWhitespace() && $previous->getPreviousSibling() === null))
            && ($next === null || ($next->isWhitespace() && $next->getNextSibling() === null));
    }

    /**
     * @param ConverterInterface&ConfigurationAwareInterface $converter
     */
    private function convertWith(ConverterInterface $converter, ElementInterface $element): string
    {
        $converter->setConfig($this->config);

        return $converter->convert($element);
    }

    /**
     * Unlike TextConverter, this leaves whitespace as it is, and only uses entities, as the text might be anywhere in raw HTML
     */
    private function escapeText(string $text): string
    {
        // Markdown also ends a line at a carriage return
        $text = \strtr(\str_replace(["\r\n", "\r"], "\n", $text), [
            '&' => '&amp;',
            '<' => '&lt;',
            '>' => '&gt;',
            '*' => '&#42;',
            '[' => '&#91;',
            '\\' => '&#92;',
            ']' => '&#93;',
            '^' => '&#94;',
            '`' => '&#96;',
            '|' => '&#124;',
            '~' => '&#126;',
        ]);

        // Between letters, these can't make emphasis, and entities would break up an autolink in GFM
        $text = \preg_replace_callback('/(?<![\p{L}\p{N}_])_++|(?<!_)_++(?![\p{L}\p{N}_])/u', static function (array $matches): string {
            return \str_replace('_', '&#95;', $matches[0]);
        }, $text);
        \assert($text !== null);

        // At the start of a line, these could make something other than text of it, or of the line before it
        $text = \preg_replace_callback('/^([^\S\n]*+)([-+#:=])/m', static function (array $matches): string {
            return $matches[1] . '&#' . \ord($matches[2]) . ';';
        }, $text);
        \assert($text !== null);

        return $text;
    }

    private function needsBlankLine(ElementInterface $element, string $markdown, string $trimmed): bool
    {
        // Dashes could make a table along with the line before them, and a table would take in what follows it
        if (LineStart::endsInDashes($markdown) || \preg_match('/(?<!\\\\)\|\z/', $trimmed) === 1) {
            return true;
        }

        // Such as after a heading, but links and emphasis can't have one inside of them
        return \preg_match('/\n[ \t]*+\n/', (string) \substr($markdown, \strlen($trimmed))) === 1
            && ! $this->isInsideLinkOrEmphasis($element);
    }

    private function isInsideLinkOrEmphasis(ElementInterface $element): bool
    {
        for ($parent = $element->getParent(); $parent !== null; $parent = $parent->getParent()) {
            $tag = $parent->getTagName();
            // A link without a destination isn't output as one
            if (\in_array($tag, ['b', 'em', 'i', 'strong'], true) || ($tag === 'a' && $parent->getAttribute('href') !== '')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether anything comes after a block on its line, which can also be after other stripped tags around it
     */
    private function isFollowedInline(ElementInterface $element): bool
    {
        for ($node = $element; $node->getNextSibling() === null; $node = $parent) {
            $parent = $node->getParent();

            // Another block takes care of what follows it
            if ($parent === null || RawHtml::isBlockTag($parent->getTagName()) || \in_array($parent->getTagName(), RawHtml::INLINE_CONTENT_TAGS, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return string[]
     */
    public function getSupportedTags(): array
    {
        return [self::DEFAULT_CONVERTER];
    }
}
