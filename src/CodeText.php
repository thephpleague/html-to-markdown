<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown;

/**
 * Reads code before any syntax highlighting or nested code is converted to Markdown.
 *
 * @internal
 */
final class CodeText
{
    public const CUSTOM_CODE = '__INTERNAL_custom_code';

    /** @var string */
    private $text = '';

    /** @var string|null */
    private $boundary;

    /** @var string[] */
    private $removed;

    private function __construct(?Configuration $config)
    {
        $this->removed = $config === null ? [] : \explode(' ', Coerce::toString($config->getOption('remove_nodes') ?? ''));
    }

    public static function getOnlyCodeChild(ElementInterface $element): ?ElementInterface
    {
        $code = null;
        foreach ($element->getChildren() as $child) {
            if ($child->isWhitespace()) {
                continue;
            }

            if ($code !== null || $child->getTagName() !== 'code') {
                return null;
            }

            $code = $child;
        }

        return $code;
    }

    public static function inline(ElementInterface $element, ?Configuration $config): string
    {
        $code = new self($config);
        $code->read($element, true);

        return \str_replace("\n", ' ', $code->text);
    }

    public static function preformatted(ElementInterface $element, ?Configuration $config): string
    {
        $code = new self($config);
        $code->read($element, false);

        return $code->text;
    }

    private function read(ElementInterface $element, bool $inline): void
    {
        foreach ($element->getChildren() as $index => $child) {
            $tag = $child->getTagName();
            if (\in_array($tag, $this->removed, true)) {
                continue;
            }

            if ($child->isText() || $tag === '#cdata-section') {
                $text = \str_replace(["\r\n", "\r"], "\n", $child->getValue());
                if ($inline) {
                    // Literal newlines in inline code have always been removed.
                    $text = \str_replace("\n", '', $text);
                } elseif ($index === 0 && $element->getTagName() === 'pre' && \substr($text, 0, 1) === "\n") {
                    // HTML ignores one newline immediately after <pre>, but not a break from a child.
                    $text = (string) \substr($text, 1);
                }

                $this->append($text);
            } elseif ($tag === 'br') {
                // A break at the start of a new block represents a blank line in that block.
                if ($this->boundary === 'start') {
                    $this->startLine();
                }

                $this->boundary = null;
                $this->text    .= "\n";
            } else {
                $block = RawHtml::isBlockTag($tag);
                if ($block) {
                    $this->boundary = 'start';
                }

                if ($child->hasChildren()) {
                    $this->read($child, $inline);
                }

                if ($block) {
                    $this->boundary = 'end';
                }
            }
        }
    }

    private function append(string $text): void
    {
        if ($text === '') {
            return;
        }

        // A newline in the source already separates the blocks.
        if ($this->boundary !== null && $text[0] !== "\n") {
            $this->startLine();
        }

        $this->boundary = null;
        $this->text    .= $text;
    }

    private function startLine(): void
    {
        if ($this->text !== '' && \substr($this->text, -1) !== "\n") {
            $this->text .= "\n";
        }
    }
}
