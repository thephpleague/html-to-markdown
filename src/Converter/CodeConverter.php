<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown\Converter;

use League\HTMLToMarkdown\Backticks;
use League\HTMLToMarkdown\CodeText;
use League\HTMLToMarkdown\Coerce;
use League\HTMLToMarkdown\Configuration;
use League\HTMLToMarkdown\ConfigurationAwareInterface;
use League\HTMLToMarkdown\ElementInterface;
use League\HTMLToMarkdown\LinkSyntax;
use League\HTMLToMarkdown\PrecedingMarkdown;
use League\HTMLToMarkdown\PreformattedCode;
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
        if ($element->isDescendantOf('pre')) {
            $text   = CodeText::preformatted($element, $this->config);
            $parent = $element->getParent();
            // Alongside anything else, or where a fence won't work, it's left to the parent to wrap all of it
            if ($parent === null || $parent->getTagName() !== 'pre' || RawHtml::cannotBeFenced($element, $this->config)) {
                return $text;
            }

            $context = PreformattedCode::getContext($this->config);
            if ($context === null) {
                if (PreformattedCode::hasContentAfter($element, $this->config)) {
                    return $text;
                }

                $context = new PreformattedCode($parent->getChildren(), $this->config);
            }

            if ($context->code === null) {
                return $text;
            }

            $codeBlock = $context->fence($text);

            return \strspn($codeBlock, '`') > Backticks::MAX_FENCE_LENGTH ? $text : $codeBlock;
        }

        $code = CodeText::inline($element, $this->config);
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
}
