<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown;

use League\HTMLToMarkdown\Converter\StrikethroughConverter;

/**
 * Markdown isn't parsed inside of a block of raw HTML, so code can't be protected by Markdown delimiters there.
 *
 * @internal
 */
final class RawHtml
{
    /**
     * Tags which start an HTML block no matter what follows them on the line, in any version of the spec
     *
     * @see https://spec.commonmark.org/0.31.2/#html-blocks
     */
    private const BLOCK_TAGS = 'address|article|aside|base|basefont|blockquote|body|caption|center|col|colgroup|dd|details|dialog|dir|div|dl|dt|fieldset|figcaption|figure|footer|form|frame|frameset|h[1-6]|head|header|hr|html|iframe|legend|li|link|main|menu|menuitem|meta|nav|noframes|ol|optgroup|option|p|param|pre|script|search|section|source|style|summary|table|tbody|td|textarea|tfoot|th|thead|title|tr|track|ul';

    /**
     * Set on the configuration during a conversion: whether table cells have a converter of their own,
     * which puts each row on one line
     */
    public const FLATTENS_TABLE_CELLS = '__INTERNAL_flattens_table_cells';

    /**
     * Set on the configuration during a conversion: whether no code can be left as Markdown anywhere in the document
     */
    public const KEEPS_ALL_CODE_AS_HTML = '__INTERNAL_keeps_all_code_as_html';

    /**
     * Set on the configuration while an element is converted: whether it's inside of inline Markdown
     */
    public const IS_INSIDE_INLINE_MARKDOWN = '__INTERNAL_is_inside_inline_markdown';

    /**
     * Set on the configuration while an element is converted: whether its Markdown might be left as it is, as part of
     * HTML, rather than parsed
     */
    public const MIGHT_NOT_BE_PARSED = '__INTERNAL_might_not_be_parsed';

    /**
     * Tags whose contents are always put on the line they start on, so code is never fenced inside of them
     */
    public const INLINE_CONTENT_TAGS = ['a', 'b', 'em', 'i', 'strong', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p'];

    /**
     * Tags whose contents are only text to browsers, though older versions of libxml parse some of them like any other.
     * GitHub Flavored Markdown escapes all of these tags, but not their contents.
     *
     * @see https://github.github.com/gfm/#disallowed-raw-html-extension-
     */
    private const TEXT_ONLY_TAGS = ['iframe', 'noembed', 'noframes', 'plaintext', 'script', 'style', 'textarea', 'title', 'xmp'];

    /**
     * Tags which hardly any parser starts an HTML block at when there's more on the line. Some do for any tag they don't
     * know of, and don't know every one that's inline in HTML, such as <label>, <data> or <strike>.
     */
    private const INLINE_TAGS = 'a|abbr|acronym|b|bdo|big|blink|cite|code|del|em|font|i|ins|kbd|listing|mark|nobr|q|rp|rt|ruby|s|small|spacer|span|strong|sub|sup|time|tt|u|var|wbr';

    private const TABLE_TAGS = ['caption', 'col', 'colgroup', 'table', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr'];

    public static function isInsideTable(ElementInterface $element): bool
    {
        return $element->isDescendantOf(self::TABLE_TAGS);
    }

    public static function isBlockTag(string $tagName): bool
    {
        return \preg_match('~^(?:' . self::BLOCK_TAGS . ')$~i', $tagName) === 1;
    }

    public static function isVoidTag(string $tagName): bool
    {
        return \in_array($tagName, ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source'], true);
    }

    /**
     * Whether some parsers don't parse any Markdown inside of the tag, even though it can be inline
     */
    public static function mightHideMarkdown(string $tagName): bool
    {
        return \in_array($tagName, ['audio', 'canvas', 'hgroup', 'math', 'noscript', 'object', 'svg', 'video'], true);
    }

    /**
     * Whether some parsers would start an HTML block at the tag when it's at the start of a line, whatever comes after it
     */
    public static function mightStartBlock(string $tagName): bool
    {
        return \preg_match('~^(?:' . self::INLINE_TAGS . ')$~i', $tagName) !== 1;
    }

    /**
     * Whether the given output would start an HTML block when at the start of a line
     */
    public static function startsBlock(string $markdown): bool
    {
        return \preg_match('~^[ \t]*+<(?:[!?]|/?(?:' . self::BLOCK_TAGS . ')(?:[\s/>]|$))~i', $markdown) !== 0;
    }

    /**
     * Whether a fenced code block for the element wouldn't reliably be recognized as one
     */
    public static function cannotBeFenced(ElementInterface $element, ?Configuration $config): bool
    {
        if ($config === null) {
            return self::isInsideInlineMarkdown($element, false);
        }

        if ($config->getOption(self::KEEPS_ALL_CODE_AS_HTML) === true || $config->getOption(self::MIGHT_NOT_BE_PARSED) === true) {
            return true;
        }

        $isInsideInlineMarkdown = $config->getOption(self::IS_INSIDE_INLINE_MARKDOWN);

        return \is_bool($isInsideInlineMarkdown)
            ? $isInsideInlineMarkdown
            : self::isInsideInlineMarkdown($element, $config->getOption(self::FLATTENS_TABLE_CELLS) === true);
    }

    /**
     * Whether the element is inside of something which puts its contents on the line it starts on,
     * where nothing which has to start a line of its own would be recognized
     *
     * @param bool $flattensTableCells Whether table cells are converted to Markdown, which puts each row on one line
     * @param bool $includesLists      Whether that includes lists which come first in an item
     */
    public static function isInsideInlineMarkdown(ElementInterface $element, bool $flattensTableCells, bool $includesLists = true): bool
    {
        for ($node = $element->getParent(); $node !== null; $node = $node->getParent()) {
            if (! $includesLists && \in_array($node->getTagName(), ['ol', 'ul'], true)) {
                continue;
            }

            if (self::putsContentsInline($node, $flattensTableCells)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the element puts its own contents on the line it starts on, regardless of what's around it
     *
     * @param bool $getsBlankLine Whether a blank line is put before the element if it's a list item
     */
    public static function putsContentsInline(ElementInterface $node, bool $flattensTableCells, bool $getsBlankLine = false): bool
    {
        $tag = $node->getTagName();

        if (\in_array($tag, self::INLINE_CONTENT_TAGS, true)) {
            return true;
        }

        // As HTML, these make up a block which a blank line doesn't end
        if (\in_array($tag, ['script', 'style', 'textarea'], true)) {
            return true;
        }

        if ($flattensTableCells && \in_array($tag, self::TABLE_TAGS, true)) {
            return true;
        }

        // A list item anywhere else isn't output as part of a list which starts on its own line
        if ($tag === 'li' && (($parent = $node->getParent()) === null || ! \in_array($parent->getTagName(), ['ol', 'ul'], true))) {
            return true;
        }

        // Nor is one which follows something other than a list item
        if ($tag === 'li' && ! $getsBlankLine && ! self::startsLine($node)) {
            return true;
        }

        // A list at the very start of a list item shares its line, which leaves the rest of it misaligned
        return ($tag === 'ol' || $tag === 'ul') && self::startsListItem($node);
    }

    /**
     * Whether a list item comes first in its list, or after something which ended its line, as a list item does
     */
    public static function startsLine(ElementInterface $listItem): bool
    {
        // Giving up on a long run of empty siblings gives spaces, as whatever is before them could be on the same line
        $end = PrecedingMarkdown::getEndOfSiblings($listItem);

        return $end === '' || \substr($end, -1) === "\n";
    }

    private static function startsListItem(ElementInterface $element): bool
    {
        if (! $element->isDescendantOf('li')) {
            return false;
        }

        $siblings = 0;
        for ($node = $element; ($parent = $node->getParent()) !== null; $node = $parent) {
            if (PrecedingMarkdown::hasContent($node, $siblings)) {
                return false;
            }

            // Code is only sure to stay code when it isn't fenced, so that's what an unknown position has to lead to
            if ($siblings > PrecedingMarkdown::MAX_SIBLINGS) {
                return true;
            }

            if ($parent->getTagName() === 'li') {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether anything comes after a block on its line without a space of its own, which can also be after other
     * stripped tags or emphasis around it
     */
    public static function isFollowedInline(ElementInterface $element, Configuration $config): bool
    {
        $node = $element;
        while (($next = $node->getNextSibling()) === null) {
            $node = $node->getParent();

            // Another block takes care of what follows it
            if ($node === null || self::isBlockTag($node->getTagName())) {
                return false;
            }

            // A link would keep the space inside of it, unless only its text is output
            if ($node->getTagName() === 'a' && ($node->getAttribute('href') !== '' || ! $config->getOption('strip_placeholder_links'))) {
                return false;
            }
        }

        // TextConverter can leave out text which is only spaces
        return ! $next->isText() || \preg_match('/^\s++\S/u', $next->getValue()) !== 1;
    }

    /**
     * Whether Markdown parsers would recognize the tag, rather than taking all of it for text
     *
     * @see https://spec.commonmark.org/0.31.2/#tag-name
     */
    public static function isValidTagName(string $tagName): bool
    {
        return \preg_match('/^[A-Za-z][A-Za-z0-9-]*+\z/', $tagName) === 1;
    }

    /**
     * Keeps the element as HTML around the Markdown which its children were converted to
     *
     * Any part of a tag which Markdown parsers don't recognize would make all of it text, and so Markdown of its own which
     * could break up a code span after it. That leaves out an attribute, or both tags if it's their name.
     *
     * @param bool $keepsComments Whether there can be comments in the output
     */
    public static function fromElement(ElementInterface $element, bool $keepsComments = false, ?Configuration $config = null): string
    {
        if (\in_array($element->getTagName(), self::TEXT_ONLY_TAGS, true) && self::mightBeParsed($element->getValue(), $keepsComments, $element->isDescendantOf('a'))) {
            return '';
        }

        $value = $element->getValue();
        if (\in_array($element->getTagName(), ['script', 'style'], true) && \strpbrk($value, "\r\n") !== false && $element->isDescendantOf('a')) {
            // The link's text can't have every line break in it, and only in CSS do those mean the same as a space
            if ($element->getTagName() === 'script') {
                return '';
            }

            $value = \preg_replace('/\s++/', ' ', $value) ?? '';
        }

        $html = self::getOwnHtml($element);
        if (\preg_match('/^<([^ >\/!?=]++)/', $html, $matches) === 1 && ($attributes = self::filterAttributes($html, $config)) !== null) {
            if (! self::isValidTagName($matches[1])) {
                return $value;
            }

            return '<' . $matches[1] . $attributes . '>' . $value . '</' . $matches[1] . '>';
        }

        // Nodes which aren't elements have no tag to keep
        if (\preg_match('/^<[^!?]/', $html) !== 1) {
            return \html_entity_decode($html);
        }

        $tag = $element->getTagName();
        if (! self::isValidTagName($tag)) {
            return $value;
        }

        return '<' . $tag . '>' . $value . '</' . $tag . '>';
    }

    /**
     * Only an element's own tag is needed from this, and copying its children would take time proportional to their size
     */
    private static function getOwnHtml(ElementInterface $element): string
    {
        return $element instanceof Element ? $element->getWithoutChildrenAsString() : $element->getChildrenAsString();
    }

    /**
     * Returns the attributes of the tag which the HTML starts with, each after a space, or null if it doesn't start with one
     */
    private static function filterAttributes(string $html, ?Configuration $config): ?string
    {
        // The attributes must stay encoded, otherwise their values could break out of their quotes.
        // Only a space comes before each one, while names can contain other whitespace, such as a vertical tab.
        if (\preg_match('/^<[^ >\/!?=]++((?: [^ =>]++="[^"]*+")*+)>/', $html, $matches) !== 1) {
            return null;
        }

        // The others are matched as well, so that nothing inside of their values is taken for an attribute
        $attributes = \preg_replace('/( [A-Za-z_:][A-Za-z0-9_.:-]*+="[^"]*+")| [^ =>]++="[^"]*+"/', '$1', $matches[1]);
        \assert($attributes !== null);

        if ($config !== null && $config->getOption(StrikethroughConverter::IS_ENABLED) === true) {
            $attributes = \str_replace('~~', '&#126;&#126;', $attributes);
        }

        // Some parsers don't recognize every tag, and would then take a link in one of these for an actual one
        return \strtr(Backticks::escapeText($attributes), ['[' => '&#91;', ']' => '&#93;']);
    }

    /**
     * Whether text inside of a tag could be taken for HTML, or for Markdown which affects what's outside of the tag:
     * a tag or comment, a code fence, or the delimiter row of a table, which has the line before it as its header.
     *
     * Some parsers only escape the tag, as with the tagfilter extension of GFM, so the same goes for a link, or a definition
     * of where links with its label go. A selector such as `[a]:hover` in CSS looks like one of those, but is harmless.
     */
    private static function mightBeParsed(string $text, bool $keepsComments, bool $isInsideLink): bool
    {
        // The link could end early, along with a definition in the text for where it goes instead
        if ($isInsideLink && \preg_match('/[`\[\]]|\\\\\z/', $text) === 1) {
            return true;
        }

        // Code after the tag is kept as HTML, but the start of a comment could end up inside of a code span, or escaped
        if ($keepsComments && \preg_match('/`|\\\\\z/', $text) === 1) {
            return true;
        }

        // The last one of an odd number of backslashes would escape the closing tag
        if (\preg_match('/(?<!\\\\)(?:\\\\\\\\)*+\\\\\z/', $text) !== 0) {
            return true;
        }

        // Any of the lines could be in a list item, blockquote or description list. The label of a definition could also
        // start in an earlier tag, as it can have tags in it.
        $isFence        = '\R[ \t>*+\-0-9.):]*+(?:```|~~~)';
        $isSelector     = ':?+(?!(?:javascript|vbscript|data|file|https?|ftp|mailto):)[a-z-]++(?![&\\\\])';
        $isDefinition   = '(?:^|\R)[ \t>*+\-0-9.):~]*+\[[^\[\]]++(?:(?<=\\\\)[\[\]]|\]:(?!' . $isSelector . '))';
        $endsDefinition = '^(?:[^\[\]\\\\]++|\\\\[\s\S])*+\]:(?!' . $isSelector . ')';
        $isDelimiterRow = '\R(?=\V*\|)[ \t>*+0-9.):|]*+-[ \t>*+\-0-9.):|]*+(?=\R)';

        return \preg_match('/<[A-Za-z\/!?]|\]\(|' . $isFence . '|' . $isDefinition . '|' . $endsDefinition . '|' . $isDelimiterRow . '/iu', $text) !== 0;
    }

    /**
     * Returns the attributes which the element's tag can be kept with, each after a space
     */
    public static function getAttributes(ElementInterface $element, ?Configuration $config = null): string
    {
        return self::filterAttributes(self::getOwnHtml($element), $config) ?? '';
    }

    /**
     * Keeps <code> or <pre> as HTML, along with its attributes but none of the tags inside of it
     *
     * @param string|null $codeAttributes Set if all of the contents were in a <code> with these attributes
     */
    public static function fromCodeElement(ElementInterface $element, ?string $codeAttributes = null, ?Configuration $config = null): string
    {
        $tag        = $element->getTagName();
        $attributes = self::getAttributes($element, $config);
        $html       = self::fromCode($element->getValue(), $tag, $attributes);
        if ($html === '' || $codeAttributes === null) {
            return $html;
        }

        $start = \strlen('<' . $tag . $attributes . '>');

        return (string) \substr($html, 0, $start) . '<code' . $codeAttributes . '>' . (string) \substr($html, $start, -\strlen('</' . $tag . '>')) . '</code></' . $tag . '>';
    }

    /**
     * Puts inline code on one line, with a space where only the line break kept the text on either side of it apart
     */
    public static function joinLines(string $code): string
    {
        $code = \preg_replace(['/(?<=\S)[\r\n]++(?=\S)/', '/[\r\n]++/'], [' ', ''], $code);
        \assert($code !== null);

        return $code;
    }

    /**
     * Returns an element holding the code which is safe both as raw HTML and as inline HTML surrounded by Markdown
     */
    public static function fromCode(string $code, string $tag = 'code', string $attributes = ''): string
    {
        $code = \preg_replace_callback('/[!-\/:-@\[-`{-~]/', static function (array $matches): string {
            return '&#' . \ord($matches[0]) . ';';
        }, $code);
        \assert($code !== null);

        // An actual line break could end the HTML block which this is in
        $code = $tag === 'pre' ? \preg_replace('/\r\n|\r|\n/', '&#10;', $code) : self::joinLines($code);
        \assert($code !== null);

        return $code === '' ? '' : '<' . $tag . $attributes . '>' . $code . '</' . $tag . '>';
    }
}
