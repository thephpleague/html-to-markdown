<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown\Converter;

use League\HTMLToMarkdown\Backticks;
use League\HTMLToMarkdown\Coerce;
use League\HTMLToMarkdown\Configuration;
use League\HTMLToMarkdown\ConfigurationAwareInterface;
use League\HTMLToMarkdown\ElementInterface;
use League\HTMLToMarkdown\LinkSyntax;
use League\HTMLToMarkdown\PrecedingMarkdown;
use League\HTMLToMarkdown\RawHtml;

class CodeConverter implements ConverterInterface, ConfigurationAwareInterface
{
    /** @var Configuration|null */
    protected $config;

    public function setConfig(Configuration $config): void
    {
        $this->config = $config;
    }

    public function convert(ElementInterface $element): string
    {
        $language = '';

        // Checking for language class on the code block
        $classes = $element->getAttribute('class');

        if ($classes) {
            // Since tags can have more than one class, we need to find the one that starts with 'language-'
            $classes = \preg_split('/\s+/', $classes, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            foreach ($classes as $class) {
                if (\strpos($class, 'language-') === 0) {
                    // Found one, save it as the selected language and stop looping over the classes.
                    $language = Backticks::fenceLanguage((string) \substr($class, \strlen('language-')));
                    break;
                }
            }
        }

        $code = RawHtml::getCode($element);

        if ($this->isInsidePre($element)) {
            // Alongside anything else, or where a fence won't work, it's left to the parent to wrap all of it
            if (! $this->isOnlyChild($element) || RawHtml::cannotBeFenced($element, $this->config)) {
                return $code;
            }

            $fence = Backticks::fenceFor($code);
            if (\strlen($fence) > Backticks::MAX_FENCE_LENGTH) {
                return $code;
            }

            // Code block detected, newlines will be added in parent

            // The last line of code already ends in a newline when the HTML has one before </code>, as Markdown
            // renderers output, and adding another would leave an extra blank line at the end of the code block
            if ($code !== '' && \substr($code, -1) !== "\n") {
                $code .= "\n";
            }

            return $fence . $language . "\n" . $code . $fence;
        }

        // One line of code, removing new lines
        $code = \preg_replace('/\r\n|\r|\n/', '', $code);
        \assert($code !== null);
        if ($code === '') {
            return '';
        }

        // Keep it apart from a backtick it would merge with, or a backslash which would escape it
        $span = Backticks::wrapSpan($code);

        // At the start of a line, a longer delimiter starts a code block unless there are more backticks on that line,
        // which these characters keep some parsers from finding
        $mightBeFence = \strpos($span, '```') === 0 && \preg_match('~\xC2\x85|\xE2\x80[\xA8\xA9]~', $code) === 1;

        // Some parsers have a limit for runs of backticks inside of it as well, and take the rest of one for another run
        $isTooLong = Backticks::longestRun($span) > Backticks::MAX_SPAN_DELIMITER_LENGTH;

        // At the start of a line, `[` from the link and this would define where links with that label go
        $delimiters   = $this->config !== null ? Coerce::toString($this->config->getOption(PrecedingMarkdown::DELIMITERS) ?? '') : '';
        $isDefinition = \preg_match('/\][ \t]?:/', $code) === 1 && (\strpos($delimiters, '[') !== false || $element->isDescendantOf('a'));

        // Some parsers would take these for the end of the link's text, or not find where that is
        $mightEndLink = (\strpos($code, '](') !== false && $element->isDescendantOf('a'))
            || ((\strpos($code, '`') !== false || LinkSyntax::hasUnpairedBrackets($code)) && $this->isInsideLink($element));

        // Some parsers skip any whitespace first, and would take the closing delimiter for the code
        $isBlank = \trim($code, " \t") === '';

        // Some parsers end emphasis at the first delimiter for it, even one inside of code. The text before this isn't
        // escaped for strikethrough, so that could start anywhere. Others lose track of which delimiters are inside of code.
        $mightEndEmphasis = \strpos($code, '~~') !== false
            || $this->hasPrecedingDelimiter($code, $delimiters)
            || ($this->hasEmphasisDelimiter($code) && $element->isDescendantOf(['b', 'em', 'i', 'strong']));

        // Some parsers split the first row of a table at every `|`, even an escaped one in code
        $mightBeSplit = \strpos($code, '|') !== false && $element->isDescendantOf('table') && PrecedingMarkdown::isInFirstRow($element);

        if ($isTooLong || $mightBeSplit || $mightBeFence || $isDefinition || $mightEndLink || $isBlank || $mightEndEmphasis || $this->mightAffectStrikethrough($element, $code) || PrecedingMarkdown::endsInEscapedBackslash($element) || PrecedingMarkdown::endsInTilde($element) || PrecedingMarkdown::endsInUrl($element, $span)) {
            $span = RawHtml::fromCode($code);
        }

        return (PrecedingMarkdown::endsInDelimiterHazard($element) ? ' ' : '') . $span;
    }

    /**
     * @return string[]
     */
    public function getSupportedTags(): array
    {
        return ['code'];
    }

    /**
     * Inside of a deletion, some parsers would also mix up a single `~` in the code with its delimiters, or take the opening
     * backtick for text right after those, which aren't output yet
     */
    private function mightAffectStrikethrough(ElementInterface $element, string $code): bool
    {
        $levels = $this->config !== null ? StrikethroughConverter::getLevelsInside($element, $this->config) : 0;

        return $levels > 0 && (\strpos($code, '~') !== false || PrecedingMarkdown::isAtStartOfEmphasis($element, $levels));
    }

    private function hasEmphasisDelimiter(string $code): bool
    {
        $delimiters = '*';
        if ($this->config !== null) {
            $delimiters = Coerce::toString($this->config->getOption('bold_style')) . Coerce::toString($this->config->getOption('italic_style'));
        }

        return $delimiters !== '' && \strpbrk($code, $delimiters) !== false;
    }

    private function hasPrecedingDelimiter(string $code, string $delimiters): bool
    {
        $delimiters = \str_replace('[', '', $delimiters);

        // All code has a backtick to end it with
        return \strpos($delimiters, '`') !== false || ($delimiters !== '' && \strpbrk($code, $delimiters) !== false);
    }

    private function isInsideLink(ElementInterface $element): bool
    {
        for ($parent = $element->getParent(); $parent !== null; $parent = $parent->getParent()) {
            // One without a destination isn't output as a link
            if ($parent->getTagName() === 'a' && $parent->getAttribute('href') !== '') {
                return true;
            }
        }

        return false;
    }

    private function isInsidePre(ElementInterface $element): bool
    {
        $parent = $element->getParent();

        return $parent !== null && $parent->getTagName() === 'pre';
    }

    private function isOnlyChild(ElementInterface $element): bool
    {
        for ($sibling = $element->getNextSibling(); $sibling !== null; $sibling = $sibling->getNextSibling()) {
            if (! $sibling->isWhitespace()) {
                return false;
            }
        }

        // The rest only needs checking for the last one, which matters when there are many of them
        $parent = $element->getParent();
        \assert($parent !== null);

        $count = 0;
        foreach ($parent->getChildren() as $child) {
            if (! $child->isWhitespace() && ++$count > 1) {
                return false;
            }
        }

        return true;
    }
}
