<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown\Converter;

use League\HTMLToMarkdown\Coerce;
use League\HTMLToMarkdown\Configuration;
use League\HTMLToMarkdown\ConfigurationAwareInterface;
use League\HTMLToMarkdown\Element;
use League\HTMLToMarkdown\ElementInterface;
use League\HTMLToMarkdown\EmphasisNeighbors;
use League\HTMLToMarkdown\LineStart;
use League\HTMLToMarkdown\NoBreakSpaces;
use League\HTMLToMarkdown\PreConverterInterface;
use League\HTMLToMarkdown\RawHtml;

class EmphasisConverter implements ConverterInterface, ConfigurationAwareInterface, PreConverterInterface
{
    private const TAGS = ['em', 'i', 'strong', 'b'];

    /** @var Configuration */
    protected $config;

    protected function getNormTag(?ElementInterface $element): string
    {
        if ($element !== null && ! $element->isText()) {
            $tag = $element->getTagName();
            if ($tag === 'i' || $tag === 'em') {
                return 'em';
            }

            if ($tag === 'b' || $tag === 'strong') {
                return 'strong';
            }
        }

        return '';
    }

    protected function getDelimiterFor(string $tag): string
    {
        return Coerce::toString($this->config->getOption($tag === 'em' ? 'italic_style' : 'bold_style'));
    }

    public function setConfig(Configuration $config): void
    {
        $this->config = $config;
    }

    /**
     * Puts the contents of a run of the same kind into one of them, so that <em>foo</em><em>bar</em> becomes *foobar*
     * rather than *foo**bar*, whatever is in each of them
     */
    public function preConvert(ElementInterface $element): void
    {
        // The first of the run has already taken in the rest. A converter extending this one can have tags without a name
        // here, just like any other element, which would all be taken for the same kind.
        $tag = $this->getNormTag($element);
        if (! $element instanceof Element || $tag === '' || $this->getNormTag($element->getPreviousSibling()) === $tag) {
            return;
        }

        $target = null;
        for ($sibling = $element; $sibling instanceof Element && $this->getNormTag($sibling) === $tag; $sibling = $next) {
            $next = $sibling->getNextSibling();

            // Whatever is in a removed one stays out of the output, while the rest of the run carries on around it.
            // It's moved along with the rest, so that what's output before anything inside of it is as close as ever.
            if ($this->isRemoved($sibling)) {
                if ($target !== null) {
                    $target->appendElement($sibling);
                }

                continue;
            }

            if ($target === null) {
                $target = $sibling;
            } else {
                $target->absorb($sibling);
            }
        }
    }

    public function convert(ElementInterface $element): string
    {
        $tag   = $this->getNormTag($element);
        $value = $element->getValue();

        // Breaks kept as HTML at either end would be next to the delimiters, like whitespace, so they count as it.
        // They're replaced by as many spaces rather than matched, as a long run of them would run out of the limit.
        $spaced = \strpos($value, '<br>') === false ? $value : \str_replace('<br>', '    ', $value);

        // Delimiters next to any Unicode whitespace, including non-breaking spaces, wouldn't be recognized.
        // Neither match can backtrack through the content, which could otherwise run out of the limit for it.
        \preg_match('~^\s*+~u', $spaced, $matches);
        $start = \strlen($matches[0] ?? '');

        // The lookbehind keeps the trailing whitespace from being tried at every position within a long run of it
        if ($start === \strlen($spaced) || \preg_match('~(?<!\s)\s*+\z~u', $spaced, $matches, \PREG_OFFSET_CAPTURE, $start) !== 1) {
            return $start === \strlen($spaced) ? $this->withoutKeptBreaks($element, $value) : $value;
        }

        $end      = $matches[0][1];
        $leading  = (string) \substr($spaced, 0, $start);
        $content  = (string) \substr($value, $start, $end - $start);
        $trailing = (string) \substr($spaced, $end);
        if ($content === '') {
            return $value;
        }

        $style  = $this->getDelimiterFor($tag);
        $prefix = $this->getOuterWhitespace($leading);
        $suffix = $this->getOuterWhitespace($trailing);

        // Kept as HTML if the delimiters wouldn't be recognized next to what's around them, such as in `**Note:**text`
        if (! $this->config->getOption('strip_tags') && ! (new EmphasisNeighbors($this->config))->allowDelimiters($element, $leading, $content, $trailing, $style)) {
            // Alone on the first line of a paragraph, the tag would start an HTML block. Some parsers count these as whitespace
            // after it, depending on the language they're written in.
            \preg_match('~^[\s\x00-\x1F\x{FEFF}]*+~u', $content, $matches);
            $prefix .= $matches[0] ?? '';
            $content = (string) \substr($content, \strlen($matches[0] ?? ''));
            if ($content === '') {
                return $prefix . $suffix;
            }

            // Some parsers don't know of <strike>, and would start an HTML block at it
            $tagName = $element->getTagName() === 'strike' ? 's' : $element->getTagName();

            return $prefix . '<' . $tagName . '>' . $content . '</' . $tagName . '>' . $suffix;
        }

        if (\trim($style) === '' && LineStart::endsInDashes($content . $trailing)) {
            $suffix = "\n\n";
        }

        if (\trim($style) !== '') {
            $content = $this->keepBlocksOffLineStarts($content);
        }

        return $prefix . $style . $content . $style . $suffix;
    }

    /**
     * With nothing but whitespace and breaks kept as HTML in it, there are no delimiters for those to be inside of,
     * so they're turned back into line breaks, unless they're still inside of other emphasis,
     * or of a heading, which those would end
     */
    private function withoutKeptBreaks(ElementInterface $element, string $value): string
    {
        if (\strpos($value, '<br>') === false) {
            return $value;
        }

        $tagNames = $this->getSupportedTags();
        if ($this->config->getOption(StrikethroughConverter::IS_ENABLED) === true) {
            $tagNames = StrikethroughConverter::addTags(\array_merge($tagNames, self::TAGS), $this->config);
        }

        if (! $element instanceof Element || $element->getLevelsInside($tagNames) > 0 || HeaderConverter::getHeadingAround($element) !== null) {
            return $value;
        }

        return \str_replace('<br>', $this->config->getOption('hard_break') ? "\n" : "  \n", $value);
    }

    /**
     * At the start of a line, the tag of a block would end the paragraph before the closing delimiters, unless a blank line
     * already has
     */
    private function keepBlocksOffLineStarts(string $content): string
    {
        // Other converters can output fenced code, where the lines have to stay as they are
        if (\preg_match('/^[ >]*+(?:`{3,}+[^`\n]*+$|~{3})/m', $content) === 1) {
            return $content;
        }

        $break = $this->config->getOption('hard_break') ? ' *+' : ' {2,}+';

        return \preg_replace_callback('~(?<![ \n])' . $break . '\n {0,3}+(?=</?([a-z][a-z0-9]*+)(?:[\s/>]|$))~i', static function (array $matches): string {
            return RawHtml::isBlockTag($matches[1]) ? '<br>' : $matches[0];
        }, $content) ?? $content;
    }

    private function isRemoved(ElementInterface $element): bool
    {
        $tagsToRemove = \explode(' ', Coerce::toString($this->config->getOption('remove_nodes') ?? ''));

        return \in_array($element->getTagName(), $tagsToRemove, true);
    }

    private function getOuterWhitespace(string $whitespace): string
    {
        $whitespace = \preg_replace('~[^\S' . NoBreakSpaces::CHARACTERS . ']+~u', ' ', $whitespace);
        \assert(\is_string($whitespace));

        return $whitespace;
    }

    /**
     * @return string[]
     */
    public function getSupportedTags(): array
    {
        return self::TAGS;
    }
}
