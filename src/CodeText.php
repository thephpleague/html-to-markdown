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
    /** @var string */
    private $text = '';

    /** @var bool */
    private $boundary = false;

    /** @var bool Whether the boundary is the start of a block, where a newline is a line of its own */
    private $atStart = false;

    /** @var string[] */
    private $removed;

    private function __construct(?Configuration $config)
    {
        $this->removed = self::removedTags($config);
    }

    /** @return string[] */
    public static function removedTags(?Configuration $config): array
    {
        $hidden = ['script', 'style', 'template'];
        if ($config === null) {
            return $hidden;
        }

        return \array_merge($hidden, \explode(' ', Coerce::toString($config->getOption('remove_nodes') ?? '')));
    }

    public static function getTagName(ElementInterface $element): string
    {
        // A processing instruction can have the same name as an element.
        if ($element instanceof Element && $element->getProcessingInstruction() !== null) {
            return '#processing-instruction';
        }

        return $element->getTagName();
    }

    public static function inline(ElementInterface $element, ?Configuration $config): string
    {
        $code = new self($config);
        $code->read($element, true);

        return \str_replace("\n", ' ', $code->text);
    }

    public static function preformatted(ElementInterface $element, ?Configuration $config, bool $startsWithCode = false): string
    {
        $code = new self($config);
        $code->read($element, false, ! $startsWithCode && $element->getTagName() === 'pre');

        return $code->text;
    }

    private function read(ElementInterface $element, bool $inline, bool $stripFirstNewline = false): void
    {
        foreach ($element->getChildren() as $index => $child) {
            $instruction = $child instanceof Element ? $child->getProcessingInstruction() : null;
            $tag         = $child->getTagName();
            if ($instruction === null && \in_array($tag, $this->removed, true)) {
                continue;
            }

            if ($child->isText() || $tag === '#cdata-section' || $instruction !== null) {
                $text = \str_replace(["\r\n", "\r"], "\n", $instruction ?? $child->getValue());
                if ($inline) {
                    // Literal newlines in inline code have always been removed.
                    $text = \str_replace("\n", '', $text);
                } elseif ($stripFirstNewline && $index === 0 && \substr($text, 0, 1) === "\n") {
                    // HTML ignores one newline immediately after <pre>, but not a break from a child.
                    $text = (string) \substr($text, 1);
                }

                $this->append($text);
            } elseif ($tag === 'br') {
                // An explicit break adds a line even at a block boundary.
                if ($this->boundary) {
                    $this->startLine();
                }

                $this->boundary = false;
                $this->text    .= "\n";
            } else {
                $block = RawHtml::isBlockTag($tag);
                if ($block) {
                    $this->boundary = $this->atStart = true;
                }

                if ($child->hasChildren()) {
                    $this->read($child, $inline, $tag === 'pre');
                }

                if ($block) {
                    $this->boundary = true;
                    $this->atStart  = false;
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
        if ($this->boundary && ($this->atStart || $text[0] !== "\n")) {
            $this->startLine();
        }

        $this->boundary = false;
        $this->text    .= $text;
    }

    private function startLine(): void
    {
        if ($this->text !== '' && \substr($this->text, -1) !== "\n") {
            $this->text .= "\n";
        }
    }
}
