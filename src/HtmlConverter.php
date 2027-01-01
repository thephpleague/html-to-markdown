<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown;

use League\HTMLToMarkdown\Converter\CodeConverter;
use League\HTMLToMarkdown\Converter\CommentConverter;
use League\HTMLToMarkdown\Converter\ConverterInterface;
use League\HTMLToMarkdown\Converter\DefaultConverter;
use League\HTMLToMarkdown\Converter\DivConverter;
use League\HTMLToMarkdown\Converter\EmphasisConverter;
use League\HTMLToMarkdown\Converter\HardBreakConverter;
use League\HTMLToMarkdown\Converter\HeaderConverter;
use League\HTMLToMarkdown\Converter\HorizontalRuleConverter;
use League\HTMLToMarkdown\Converter\ImageConverter;
use League\HTMLToMarkdown\Converter\LinkConverter;
use League\HTMLToMarkdown\Converter\PreformattedConverter;
use League\HTMLToMarkdown\Converter\StrikethroughConverter;
use League\HTMLToMarkdown\Converter\TableConverter;
use League\HTMLToMarkdown\Converter\TextConverter;

/**
 * A helper class to convert HTML to Markdown.
 *
 * @author Colin O'Dell <colinodell@gmail.com>
 * @author Nick Cernis <nick@cern.is>
 *
 * @link https://github.com/thephpleague/html-to-markdown/ Latest version on GitHub.
 *
 * @license http://www.opensource.org/licenses/mit-license.php MIT
 */
class HtmlConverter implements HtmlConverterInterface
{
    private const ENCODING_HINT = '<?xml encoding="UTF-8">';

    /**
     * An option of libxml which PHP has no constant for
     */
    private const HTML_PARSE_IGNORE_ENC = 1 << 21;

    /**
     * The code of an error of libxml which PHP has no constant for
     */
    private const XML_I18N_CONV_FAILED = 6003;

    private const ROOT_TAGS = ['html', 'head', 'body'];

    private const EMPHASIS = ['b', 'strong', 'i', 'em'];

    /**
     * What some parsers might not recognize a link or image with: certain code, line breaks or another link in its text
     */
    private const UNRELIABLE_LINK = '/``|<br>|&#9[136];|[~\n]|\\\\[`[\]]|`[^`\]]*+\][^`]*+`|(?<!^)(?<!\\\\)(?<!(?<!\\\\)!)\[|<[^\s<>:@]*+[:@]/';

    /** @var Environment */
    protected $environment;

    /**
     * Whether raw HTML has been output which could make up an HTML block reaching the element being converted.
     *
     * Markdown isn't parsed inside of one, so nothing there can be protected by Markdown syntax.
     *
     * @var bool
     */
    private $isAfterRawHtml = false;

    /**
     * Whether raw HTML has been output inside of the parent of the element being converted, at any depth
     *
     * @var bool
     */
    private $hasOutputRawHtml = false;

    /**
     * Whether a tag which only some parsers start an HTML block at has been output at the start of a line, with no blank
     * line since then. Others parse Markdown there, so only what isn't safe in both has to be kept as HTML.
     *
     * @var bool
     */
    private $isAfterUnknownTag = false;

    /**
     * Whether such a tag has been output inside of the parent of the element being converted, at any depth
     *
     * @var bool
     */
    private $hasOutputUnknownTag = false;

    /**
     * Whether the element being converted is inside of a block which some parsers only end at its closing tag, so none of
     * the Markdown in it would be parsed, even after a blank line
     *
     * @var bool
     */
    private $isInsideKeptBlock = false;

    /**
     * Whether nothing has started a block of its own since one which was kept as HTML. There's a blank line in between, but
     * a tag further up could still be open to some parsers, so code there is kept as HTML.
     *
     * @var bool
     */
    private $isAfterKeptBlock = false;

    /**
     * Whether there's any code in the document, which is all that needs protecting from HTML blocks
     *
     * @var bool
     */
    private $hasCode = false;

    /**
     * Whether the element being converted is inside of a table which gets converted without any HTML being kept in it.
     *
     * Any other table's rows can end up next to HTML which was output in a different place within the table.
     *
     * @var bool
     */
    private $isInsideCleanTable = false;

    /**
     * The tag of the element being converted if that's a deletion which had a block in it, as its children don't tell
     * anymore. A subclass could pass on another object for the same element, so that isn't compared.
     *
     * @var string|null
     */
    private $deletionAroundBlock;

    /**
     * Whether the element being converted is inside of inline Markdown, which is worked out once for each element
     * since it can take time proportional to the size of what came before an ancestor
     *
     * @var bool
     */
    private $isInsideInlineMarkdown = false;

    /**
     * Whether a block-level element has been output inside of the parent of the element being converted, at any depth
     *
     * @var bool
     */
    private $hasOutputBlock = false;

    /**
     * Whether anything other than list items has been output directly inside of the parent of the element being
     * converted, without a blank line after it
     *
     * A list item after it can be a part of the same paragraph or HTML block, even at the start of a line, so it gets
     * a blank line before it.
     *
     * @var bool
     */
    private $followsOtherListContent = false;

    /**
     * Whether a list item with nothing on its first line has been output since the last paragraph or heading outside of
     * a list, as some parsers then take that item and the ones after it for a single paragraph
     *
     * @var bool
     */
    private $followsEmptyListItem = false;

    /**
     * Whether the Markdown output for the element converted last starts with a link, or null when nothing was output for it
     *
     * @var bool|null
     */
    private $outputStartsWithLink;

    /**
     * Whether the last element converted has a blank line after something else in it, which trimming what it's in would keep
     *
     * @var bool
     */
    private $outputHasInnerBlankLine = false;

    /**
     * Set where the output for the element converted last starts with a `!` before a link, with only whitespace and
     * then backslashes before it: how many of those there are, and whether one of them was added to escape it
     *
     * @var array{int, bool}|null
     */
    private $leadingExclamationMark;

    /**
     * Constructor
     *
     * @param Environment|array<string, mixed> $options Environment object or configuration options
     */
    public function __construct($options = [])
    {
        if ($options instanceof Environment) {
            $this->environment = $options;
        } elseif (\is_array($options)) {
            $defaults = [
                'header_style' => 'setext', // Set to 'atx' to output H1 and H2 headers as # Header1 and ## Header2
                'suppress_errors' => true, // Set to false to show warnings when loading malformed HTML
                'strip_tags' => false, // Set to true to strip tags that don't have markdown equivalents. N.B. Strips tags, not their content. Useful to clean MS Word HTML output.
                'strip_placeholder_links' => false, // Set to true to remove <a> that doesn't have href.
                'bold_style' => '**', // DEPRECATED: Set to '__' if you prefer the underlined style
                'italic_style' => '*', // DEPRECATED: Set to '_' if you prefer the underlined style
                'remove_nodes' => '', // space-separated list of dom nodes that should be removed. example: 'meta style script'
                'hard_break' => false, // Set to true to turn <br> into `\n` instead of `  \n`
                'list_item_style' => '-', // Set the default character for each <li> in a <ul>. Can be '-', '*', or '+'
                'preserve_comments' => false, // Set to true to preserve comments, or set to an array of strings to preserve specific comments
                'use_autolinks' => true, // Set to true to use simple link syntax if possible. Will always use []() if set to false
                'table_pipe_escape' => '\|', // Replacement string for pipe characters inside markdown table cells
                'table_caption_side' => 'top', // Set to 'top' or 'bottom' to show <caption> content before or after table, null to suppress
                'table_preserve_line_breaks' => false, // Set to true to keep <br> as HTML inside markdown table cells, instead of turning it into spaces
            ];

            $this->environment = Environment::createDefaultEnvironment($defaults);

            $this->environment->getConfig()->merge($options);
        }
    }

    public function getEnvironment(): Environment
    {
        return $this->environment;
    }

    public function getConfig(): Configuration
    {
        return $this->environment->getConfig();
    }

    /**
     * Convert
     *
     * @see HtmlConverter::convert
     *
     * @return string The Markdown version of the html
     */
    public function __invoke(string $html): string
    {
        return $this->convert($html);
    }

    /**
     * Convert
     *
     * Loads HTML and passes to getMarkdown()
     *
     * @return string The Markdown version of the html
     *
     * @throws \InvalidArgumentException|\RuntimeException
     */
    public function convert(string $html): string
    {
        if (\trim($html) === '') {
            return '';
        }

        $document = $this->createDOMDocument($html);

        // Work on the entire DOM tree (including head and body)
        if (! ($root = $document->getElementsByTagName('html')->item(0))) {
            throw new \InvalidArgumentException('Invalid HTML was provided');
        }

        // Any other converter for a <br> could have output of its own, which belongs where the <br> is
        if ($this->environment->getConverterByTag('a') instanceof LinkConverter && \get_class($this->environment->getConverterByTag('br')) === HardBreakConverter::class) {
            LinkLineBreaks::moveOutOfLinks($document, \explode(' ', Coerce::toString($this->getConfig()->getOption('remove_nodes') ?? '')));
        }

        // A converter could convert other HTML with this same instance partway through an element
        $wasInsideInlineMarkdown = $this->isInsideInlineMarkdown;
        $hadOutputBlock          = $this->hasOutputBlock;
        $followedOtherContent    = $this->followsOtherListContent;
        $previousPre             = PreformattedCode::getContext($this->getConfig());
        $followedEmptyListItem   = $this->followsEmptyListItem;
        $wasLeftAsItIs           = $this->getConfig()->getOption(LineStart::IS_LEFT_AS_IT_IS);
        $wasInsideCleanTable     = $this->isInsideCleanTable;
        $wasAfterRawHtml         = $this->isAfterRawHtml;
        $hadOutputRawHtml        = $this->hasOutputRawHtml;
        $wasAfterUnknownTag      = $this->isAfterUnknownTag;
        $hadOutputUnknownTag     = $this->hasOutputUnknownTag;
        $hadCode                 = $this->hasCode;
        $wasInsideKeptBlock      = $this->isInsideKeptBlock;
        $wasAfterKeptBlock       = $this->isAfterKeptBlock;
        $mightNotBeParsed        = $this->getConfig()->getOption(RawHtml::MIGHT_NOT_BE_PARSED);
        $keptAllCodeAsHtml       = $this->getConfig()->getOption(RawHtml::KEEPS_ALL_CODE_AS_HTML);
        $precedingDelimiters     = $this->getConfig()->getOption(PrecedingMarkdown::DELIMITERS);

        $this->isAfterRawHtml          = false;
        $this->isAfterUnknownTag       = false;
        $this->hasCode                 = $hadCode || $document->getElementsByTagName('code')->length > 0 || $document->getElementsByTagName('pre')->length > 0;
        $this->isAfterKeptBlock        = false;
        $this->isInsideCleanTable      = false;
        $this->isInsideInlineMarkdown  = false;
        $this->followsOtherListContent = false;
        $this->followsEmptyListItem    = false;
        $this->getConfig()->setOption(LineStart::IS_LEFT_AS_IT_IS, null);
        $this->getConfig()->setOption(PreformattedCode::CONTEXT, null);
        $this->getConfig()->setOption(PrecedingMarkdown::DELIMITERS, '');

        $flattensTableCells = ! $this->environment->getConverterByTag('td') instanceof DefaultConverter;
        $this->getConfig()->setOption(RawHtml::FLATTENS_TABLE_CELLS, $flattensTableCells);
        $this->getConfig()->setOption(RawHtml::KEEPS_ALL_CODE_AS_HTML, $this->lacksBlockConverters() || ($flattensTableCells && $this->hasMalformedTable($document)));

        StrikethroughConverter::configure($this->environment);

        $tableConverter = $this->environment->getConverterByTag('table');
        $tableState     = $tableConverter instanceof TableConverter ? $tableConverter->swapState() : null;

        $texts       = Element::swapTexts();
        $rootElement = new Element($root);
        try {
            $this->convertChildren($rootElement);
        } finally {
            $this->isInsideInlineMarkdown  = $wasInsideInlineMarkdown;
            $this->hasOutputBlock          = $hadOutputBlock;
            $this->followsOtherListContent = $followedOtherContent;
            $this->followsEmptyListItem    = $followedEmptyListItem;
            $this->isInsideCleanTable      = $wasInsideCleanTable;
            $this->isAfterRawHtml          = $wasAfterRawHtml || $this->isAfterRawHtml;
            $this->hasOutputRawHtml        = $hadOutputRawHtml;
            $this->isAfterUnknownTag       = $wasAfterUnknownTag || $this->isAfterUnknownTag;
            $this->hasOutputUnknownTag     = $hadOutputUnknownTag;
            $this->hasCode                 = $hadCode;
            $this->isInsideKeptBlock       = $wasInsideKeptBlock;
            $this->isAfterKeptBlock        = $wasAfterKeptBlock || $this->isAfterKeptBlock;
            $this->getConfig()->setOption(LineStart::IS_LEFT_AS_IT_IS, $wasLeftAsItIs);
            $this->getConfig()->setOption(PreformattedCode::CONTEXT, $previousPre);
            $this->getConfig()->setOption(RawHtml::MIGHT_NOT_BE_PARSED, $mightNotBeParsed);
            $this->getConfig()->setOption(RawHtml::KEEPS_ALL_CODE_AS_HTML, $keptAllCodeAsHtml);
            $this->getConfig()->setOption(PrecedingMarkdown::DELIMITERS, $precedingDelimiters);
            if ($tableConverter instanceof TableConverter && $tableState !== null) {
                $tableConverter->swapState($tableState);
            }

            Element::swapTexts($texts);
        }

        // Store the now-modified DOMDocument as a string
        $markdown = $document->saveHTML();

        if ($markdown === false) {
            throw new \RuntimeException('Unknown error occurred during HTML to Markdown conversion');
        }

        return $this->sanitize($markdown);
    }

    /**
     * Whether blocks could be output without what the other converters rely on: a list item's Markdown inside of a list
     * kept as HTML, or text on a line of its own which nothing has escaped or put a marker before
     */
    private function lacksBlockConverters(): bool
    {
        $isMissing = function (string $tag): bool {
            return $this->environment->getConverterByTag($tag) instanceof DefaultConverter;
        };

        if (! $isMissing('li') && ($isMissing('ul') || $isMissing('ol'))) {
            return true;
        }

        return (bool) $this->getConfig()->getOption('strip_tags', false)
            && \array_filter(['blockquote', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'li', 'p'], $isMissing) !== [];
    }

    private function createDOMDocument(string $html): \DOMDocument
    {
        $document                 = new \DOMDocument();
        $suppressErrors           = (bool) $this->getConfig()->getOption('suppress_errors');
        $previousLibxmlErrorState = false;

        if ($suppressErrors) {
            // Suppress conversion errors (from http://bit.ly/pCCRSX)
            $previousLibxmlErrorState = \libxml_use_internal_errors(true);
        }

        try {
            // Without this, libxml decodes the input as Latin-1 (from http://bit.ly/pVDyCt)
            $this->loadHtml($document, $html);
            $document->encoding = 'UTF-8';

            $this->removeEncodingHint($document);
            $this->removeDoctype($document);
            $this->removeProcessingInstructions($document);
            $this->moveContentIntoBody($document);
            $this->replaceMisplacedComments($document);
        } finally {
            if ($suppressErrors) {
                \libxml_clear_errors();
                \libxml_use_internal_errors($previousLibxmlErrorState);
            }
        }

        return $document;
    }

    private function loadHtml(\DOMDocument $document, string $html): void
    {
        $candidates = [$html];
        if (\preg_match('//u', $html) !== 1) {
            // Any other encoding which is declared might be supported, but only applies to what comes after that
            \preg_match_all('/<meta\s[^<]*?charset/i', $html, $matches, PREG_OFFSET_CAPTURE);
            $offsets    = \array_column($matches[0], 1);
            $candidates = $offsets === [] ? [] : [$html];
            // Not everything which looks like a declaration is one, such as in a comment
            foreach (\array_unique([\reset($offsets), \end($offsets)]) as $offset) {
                if ($offset !== false) {
                    $candidates[] = $this->replaceInvalidUtf8((string) \substr($html, 0, $offset)) . (string) \substr($html, $offset);
                }
            }

            $candidates[] = $this->replaceInvalidUtf8($html);
        }

        foreach ($candidates as $i => $candidate) {
            $this->parseHtml($document, $candidate);
            // Some that browsers don't support, such as UTF-7, can turn harmless text into tags. Checking the declarations
            // themselves could miss one, as they can be written in many ways.
            if (! Encodings::isDecodedAsInBrowsers($document->encoding, $candidate) || $this->failsToDecode($document->encoding, $candidate)) {
                // Older versions of libxml could end a comment at any control characters which it would have decoded
                $html = \preg_replace('/[\x01-\x08\x0B\x0E-\x1F]/', "\u{FFFD}", $this->replaceInvalidUtf8($html));
                \assert($html !== null);
                $this->parseHtml($document, $html, true);

                return;
            }

            // Newer versions of libxml ignore the declaration, and replace anything invalid or leave out everything after it
            $isTakenForUtf8 = $document->encoding === 'UTF-8' && \preg_match('//u', $candidate) !== 1;
            if ($i === \count($candidates) - 1 || (! $isTakenForUtf8 && ! $this->hasInvalidUtf8($document))) {
                return;
            }
        }
    }

    private function parseHtml(\DOMDocument $document, string $html, bool $ignoresDeclaredEncoding = false): void
    {
        // Without any option, even one which makes no difference, versions before 2.9.5 leave out the space in `<mark>a</mark> <b>b</b>`
        $options = \LIBXML_VERSION < 20905 ? \LIBXML_NONET : 0;

        // Valid UTF-8 could only be garbled or cut off by a declaration of anything else, which older versions of libxml
        // would otherwise go by. Some encodings only use ASCII though, such as ISO-2022-JP.
        if ($ignoresDeclaredEncoding || \preg_match('/[^\x00-\x7F]/u', $html) === 1) {
            $options |= self::HTML_PARSE_IGNORE_ENC;
        }

        $document->loadHTML(self::ENCODING_HINT . $html, $options);
    }

    /**
     * With some encodings, older versions of libxml leave out everything they had yet to parse when a byte isn't valid,
     * such as the start of an attribute's value or comment, whose contents would then be taken for tags
     */
    private function failsToDecode(?string $encoding, string $html): bool
    {
        // Anything else is the same in all of the encodings which browsers support
        if ($encoding === null || \strtoupper($encoding) === 'UTF-8' || \preg_match('/[\x1B\x80-\xFF]/', $html) !== 1) {
            return false;
        }

        // The errors might not be suppressed, or could include some from before, so this is done separately
        $previousLibxmlErrorState = \libxml_use_internal_errors(true);
        $previousErrors           = \count(\libxml_get_errors());
        try {
            $this->parseHtml(new \DOMDocument(), $html);
            foreach (\array_slice(\libxml_get_errors(), $previousErrors) as $error) {
                if ($error->code === self::XML_I18N_CONV_FAILED) {
                    return true;
                }
            }
        } finally {
            \libxml_use_internal_errors($previousLibxmlErrorState);
        }

        return false;
    }

    /**
     * Older versions of libxml let some invalid bytes through, such as before an encoding is declared. One could take the
     * end of a code span with it once the output is decoded, or cut off the rest.
     */
    private function hasInvalidUtf8(\DOMDocument $document): bool
    {
        $node = $document->firstChild;
        while ($node !== null) {
            if (! $node instanceof \DOMElement) {
                $values = [$node->nodeValue];
            } else {
                $values = [$node->nodeName];
                foreach ($node->attributes as $attribute) {
                    /** @psalm-suppress RedundantCondition */
                    \assert($attribute instanceof \DOMAttr);
                    $values[] = $attribute->nodeName;
                    $values[] = $attribute->nodeValue;
                }
            }

            foreach ($values as $value) {
                if (\preg_match('//u', $value ?? '') !== 1) {
                    return true;
                }
            }

            $next = $node->firstChild;
            while ($next === null && $node !== null) {
                $next = $node->nextSibling;
                $node = $node->parentNode;
            }

            $node = $next;
        }

        return false;
    }

    /**
     * Takes each byte which isn't part of a valid character for Latin-1, as older versions of libxml do for most of them
     */
    private function replaceInvalidUtf8(string $html): string
    {
        $valid = '[\x00-\x7F]++|[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}|\xED[\x80-\x9F][\x80-\xBF]'
            . '|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2}';

        $html = \preg_replace_callback('/(?:' . $valid . ')(*SKIP)(*FAIL)|[\x80-\xFF]/', static function (array $matches): string {
            $byte = \ord($matches[0]);

            return \chr(0xC0 | $byte >> 6) . \chr(0x80 | $byte & 0x3F);
        }, $html);
        \assert($html !== null);

        return $html;
    }

    /**
     * libxml 2.14+ parses HTML per HTML5, which turns the hint into a comment rather than a processing instruction
     */
    private function removeEncodingHint(\DOMDocument $document): void
    {
        foreach ($document->childNodes as $node) {
            /** @psalm-suppress RedundantCondition */
            \assert($node instanceof \DOMNode);
            if (
                ($node->nodeType === XML_PI_NODE && $node->nodeName === 'xml')
                || ($node->nodeType === XML_COMMENT_NODE && $node->nodeValue === '?xml encoding="UTF-8"')
            ) {
                $document->removeChild($node);

                return;
            }
        }
    }

    /**
     * This can't be left until the output is a string, as entities in its identifiers have been decoded by then
     */
    private function removeDoctype(\DOMDocument $document): void
    {
        /** @psalm-suppress RedundantCondition */
        if ($document->doctype !== null) {
            $document->removeChild($document->doctype);
        }
    }

    /**
     * Their text isn't escaped, and their names could match any converter. libxml 2.14+ parses them as comments instead.
     *
     * Those inside of code are kept, such as an unescaped `<?php`, since everything there is output as code.
     */
    private function removeProcessingInstructions(\DOMDocument $document): void
    {
        $node = $document->firstChild;
        while ($node !== null) {
            if ($node->firstChild !== null && ! \in_array($node->nodeName, ['pre', 'code'], true)) {
                $node = $node->firstChild;
                continue;
            }

            $next = $node;
            while ($next !== null && $next->nextSibling === null) {
                $next = $next->parentNode;
            }

            $next = $next === null ? null : $next->nextSibling;

            if ($node->nodeType === XML_PI_NODE) {
                $this->detach($node);
            }

            $node = $next;
        }
    }

    /**
     * Anything after </body> or </html> is parsed outside of the first body, or into another root element. Only the first
     * root is converted, and only its body can be left out of the output, so all of it is moved to the end of the body,
     * as browsers do.
     */
    private function moveContentIntoBody(\DOMDocument $document): void
    {
        $roots = [];
        foreach ($document->childNodes as $node) {
            if ($node instanceof \DOMElement) {
                $roots[] = $node;
            }
        }

        $body = null;
        foreach ($roots as $i => $root) {
            $child = $root->firstChild;
            while ($child !== null) {
                $next = $child->nextSibling;
                if ($body !== null) {
                    $this->moveInto($body, $child);
                } elseif ($child->nodeName === 'body') {
                    $body = $child;
                    if ($i > 0) {
                        $roots[0]->appendChild($body);
                    }
                } elseif ($i > 0) {
                    $this->moveInto($roots[0], $child);
                }

                $child = $next;
            }

            if ($i > 0) {
                $this->detach($root);
            }
        }
    }

    private function moveInto(\DOMNode $parent, \DOMNode $node): void
    {
        if ($node->nodeName !== 'head' && $node->nodeName !== 'body') {
            $parent->appendChild($node);

            return;
        }

        while ($node->firstChild !== null) {
            $parent->appendChild($node->firstChild);
        }

        $this->detach($node);
    }

    /**
     * Removing a node directly takes time proportional to how many siblings come before it, on older versions of PHP
     */
    private function detach(\DOMNode $node): void
    {
        \assert($node->ownerDocument !== null);
        $node->ownerDocument->createDocumentFragment()->appendChild($node);
    }

    /**
     * Finds any comment nodes outside <html> element and moves them into <body>, or <head> if that's all there is.
     *
     * @see https://github.com/thephpleague/html-to-markdown/issues/212
     * @see https://3v4l.org/7bC33
     */
    private function replaceMisplacedComments(\DOMDocument $document): void
    {
        $parent = $document->getElementsByTagName('body')->item(0)
            ?? $document->getElementsByTagName('head')->item(0)
            ?? $document->getElementsByTagName('html')->item(0);
        if ($parent === null) {
            return;
        }

        // Collected first, since moving them changes the list
        $misplaced = [];
        foreach ($document->childNodes as $node) {
            // PHPStan 1.x, which is what PHP 7.2 resolves to, has no generic type for
            // DOMNodeList and infers mixed here.
            /** @psalm-suppress RedundantCondition */
            \assert($node instanceof \DOMNode);
            if ($node->nodeType === XML_COMMENT_NODE) {
                $misplaced[] = $node;
            }
        }

        $firstChild = $parent->firstChild;
        foreach ($misplaced as $node) {
            if ($firstChild === null) {
                $parent->appendChild($node);
            } else {
                $parent->insertBefore($node, $firstChild);
            }
        }
    }

    /**
     * Convert Children
     *
     * Recursive function to drill into the DOM and convert each node into Markdown from the inside out.
     *
     * Finds children of each node and convert those to #text nodes containing their Markdown equivalent,
     * starting with the innermost element and working up to the outermost element.
     */
    private function convertChildren(ElementInterface $element, ?PreformattedCode $preContext = null): void
    {
        $this->outputStartsWithLink    = null;
        $this->leadingExclamationMark  = null;
        $this->outputHasInnerBlankLine = false;

        // A pre-converter can take one out of the document, such as by merging it into another
        if (! $element->hasParent()) {
            return;
        }

        // Whatever is left as it is below doesn't start with a link either
        $this->outputStartsWithLink = false;

        // Read highlighted code from the original DOM. Keep explicit removals and custom code converters.
        if ($element->isDescendantOf(['pre', 'code'])) {
            // The outermost code takes the text of any code inside of it, which would otherwise be escaped again at each level
            if (CodeText::getTagName($element) !== 'code' || $element->isDescendantOf('code')) {
                return;
            }

            if ($preContext === null && $this->usesDefaultCodeConversion()) {
                return;
            }
        }

        // Give converter a chance to inspect/modify the DOM before children are converted
        $tag       = $element->getTagName();
        $converter = $this->getConverter($element);
        $separator = $element instanceof Element && $this->isStrippedBlock($element, $converter) ? $this->separateFromInlineContent($element) : null;
        $isPadded  = $separator !== null && \trim($element->getValue()) !== $element->getValue();

        if ($element instanceof Element && $this->ignoresChildren($converter) && $this->isBundled($converter)) {
            // They could otherwise change how what comes next is converted, such as by ending a block of raw HTML
            $element->removeChildren();
        }

        if ($converter instanceof PreConverterInterface) {
            // It could convert other HTML with this same instance
            $mightNotBeParsed = $this->getConfig()->getOption(RawHtml::MIGHT_NOT_BE_PARSED);
            $this->getConfig()->setOption(RawHtml::MIGHT_NOT_BE_PARSED, $this->isWhereMarkdownMightNotBeParsed($element));
            $converter->preConvert($element);
            $this->getConfig()->setOption(RawHtml::MIGHT_NOT_BE_PARSED, $mightNotBeParsed);
        }

        if ($element instanceof Element && (\in_array($tag, self::EMPHASIS, true) || $converter instanceof StrikethroughConverter)) {
            $this->unwrapNestedEmphasis($element, $tag, $converter);
        }

        if (($this->followsEmptyListItem || $this->getConfig()->getOption(PrecedingMarkdown::DELIMITERS) !== '') && $this->startsInlineContent($element)) {
            $this->getConfig()->setOption(PrecedingMarkdown::DELIMITERS, '');
            $this->followsEmptyListItem = false;
        }

        $isAroundBlock     = $converter !== $this->environment->getConverterByTag($tag);
        $wasAfterRawHtml   = $this->isAfterRawHtml;
        $wasAfterKeptBlock = $this->isAfterKeptBlock;
        if ($this->isAfterKeptBlock && ! \in_array($tag, ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p'], true) && $this->startsOnOwnLine($element, $converter)) {
            $this->isAfterKeptBlock = false;
        }

        // This has to be worked out first, since it depends on what came before the element
        $leadingBlankLine = $this->getLeadingBlankLine($element, $converter);
        $canStartList     = ($tag === 'ol' || $tag === 'ul') && ! $this->cannotStartLine($element);
        $startsHtmlBlock  = $this->isKeptAsHtml($element, $converter) && $this->canStartHtmlBlock($element);

        if ($startsHtmlBlock) {
            $this->isAfterRawHtml = true;
        } elseif ($this->startsOnOwnLine($element, $converter)) {
            $this->isAfterRawHtml = false;
        }

        $startsInRawHtml = $this->isAfterRawHtml;

        $hadOutputRawHtml       = $this->hasOutputRawHtml;
        $this->hasOutputRawHtml = false;

        $mightStayOpen      = $this->mightStartUnclosedBlock($element, $converter);
        $isBlock            = $this->isBlock($element, $converter);
        $hasCustomCode      = $tag === 'pre' && $this->hasCustomCode($element);
        $codeAttributes     = $tag === 'pre' && $this->isInsideKeptBlock ? $this->getLanguageAttribute($element) : '';
        $wasAfterUnknownTag = $this->isAfterUnknownTag;
        $isAlwaysRaw        = false;
        if ($this->isAfterUnknownTag) {
            $isAfterBlankLine        = $leadingBlankLine !== '' || ($this->startsOnOwnLine($element, $converter) && $this->followsBlankLine($element));
            $this->isAfterUnknownTag = ! $isAfterBlankLine || $this->mightBeTrimmed($element);
        } elseif ($tag[0] !== '#' && RawHtml::mightStartBlock($tag) && $this->isKeptAsHtml($element, $converter)) {
            $this->isAfterUnknownTag = $this->mightStartLine($element);
            // Some parsers leave everything in these as it is, wherever they are on a line
            $isAlwaysRaw = ! $this->isAfterUnknownTag && \in_array($tag, ['math', 'svg'], true);
        }

        $startsAfterUnknownTag     = $this->isAfterUnknownTag;
        $this->isAfterUnknownTag   = $startsAfterUnknownTag || $isAlwaysRaw;
        $hadOutputUnknownTag       = $this->hasOutputUnknownTag;
        $this->hasOutputUnknownTag = false;

        $isCleanTable = $tag === 'table' && $this->isCleanTable($element, $converter);
        if ($isCleanTable) {
            $this->isInsideCleanTable = true;
        }

        // One inside of another can't use or change what's kept for the one around it
        $isNestedTable   = $converter instanceof TableConverter && $tag === 'table' && $element->isDescendantOf('table');
        $isInFlatCell    = $isNestedTable && $this->isInsideFlatCell($element);
        $outerTableState = $converter instanceof TableConverter && $isNestedTable ? $converter->swapState([$isInFlatCell ? null : [], null]) : null;
        $isAmongRows     = $isNestedTable && ! $isInFlatCell && $this->isDirectlyInsideTable($element);
        if ($converter instanceof TableConverter && $outerTableState !== null && $isAmongRows) {
            // Its rows continue the ones before it, so only the caption is kept apart
            $converter->swapState([$outerTableState[0], null]);
        }

        // If the node has children, convert those to Markdown first
        $wasInsideKeptBlock            = $this->isInsideKeptBlock;
        $isInsideInlineMarkdown        = $this->isInsideInlineMarkdown;
        $childStartsWithLink           = null;
        $exclamationMark               = null;
        $hadOutputBlock                = $this->hasOutputBlock;
        $followsOtherListContent       = $this->followsOtherListContent;
        $this->hasOutputBlock          = false;
        $this->followsOtherListContent = false;
        // Nothing in a removed element is output, and each part of it could otherwise look at everything output before it
        if ($element->hasChildren() && ! $this->isRemoved($tag)) {
            // Any other converter could trim the blank lines which would end the raw HTML before its contents.
            // One which extends the converter for a <div> usually keeps them, as that one does.
            $mightNotBeParsed = $this->getConfig()->getOption(RawHtml::MIGHT_NOT_BE_PARSED);
            $mightBeTrimmed   = ($startsInRawHtml || $startsAfterUnknownTag) && ! $this->isBundled($converter) && ! $converter instanceof DivConverter;
            if ($mightBeTrimmed) {
                $this->getConfig()->setOption(RawHtml::MIGHT_NOT_BE_PARSED, true);
            }

            // One which extends the converter for emphasis puts its delimiters around whatever is in any other tag as well
            $this->isInsideInlineMarkdown = $isInsideInlineMarkdown || $converter instanceof EmphasisConverter || RawHtml::putsContentsInline($element, $this->getConfig()->getOption(RawHtml::FLATTENS_TABLE_CELLS) === true, $followsOtherListContent);
            $isList                       = ($tag === 'ol' || $tag === 'ul') && ! $converter instanceof DefaultConverter;
            $this->isInsideKeptBlock      = $wasInsideKeptBlock || (($isBlock || RawHtml::mightHideMarkdown($tag)) && $this->isKeptAsHtml($element, $converter));
            if ($tag === 'ol' && $element instanceof Element) {
                $element->numberListItems();
            }

            $children = $element->getChildren();

            // Custom converters expect a code child to be converted first. Decide once,
            // before an earlier sibling can disappear or be replaced with text.
            if ($tag === 'pre' && (\get_class($converter) !== PreformattedConverter::class || ! $this->usesDefaultCodeConversion())) {
                $preContext = new PreformattedCode($children, $this->getConfig());
            }

            if ($isAroundBlock && $element instanceof Element) {
                $element->markAsAroundBlock(true);
            }

            foreach ($children as $child) {
                // A custom converter would otherwise find the text of what's left out right next to the fence of the code
                if ($tag === 'pre' && $preContext !== null && $preContext->code !== null && ! $child->isWhitespace() && ! \in_array(CodeText::getTagName($child), ['code', '#comment'], true)) {
                    $child->setFinalMarkdown('');
                    continue;
                }

                // An item ends whatever HTML block is in the one before it, but not one which the whole list is in. After
                // an empty one, or in a list which shares its line with a marker, some parsers don't find where the next starts.
                if ($isList && $child->getTagName() === 'li' && ! $this->followsOtherListContent && ! $this->followsEmptyListItem && ! $this->isInsideInlineMarkdown) {
                    $this->isAfterUnknownTag = $startsAfterUnknownTag;
                }

                $this->convertChildren($child, $tag === 'pre' ? $preContext : null);
                if ($mightBeTrimmed && $this->outputHasInnerBlankLine) {
                    $this->getConfig()->setOption(RawHtml::MIGHT_NOT_BE_PARSED, $mightNotBeParsed);
                }

                if ($childStartsWithLink === null) {
                    $childStartsWithLink = $this->outputStartsWithLink;
                }

                // Only one child can have this set, as nothing but whitespace is output before it
                $exclamationMark = $this->leadingExclamationMark ?? $exclamationMark;
            }

            if ($isAroundBlock && $element instanceof Element) {
                $element->markAsAroundBlock(false);
            }

            $this->isInsideInlineMarkdown = $isInsideInlineMarkdown;
            $this->isInsideKeptBlock      = $wasInsideKeptBlock;
            $this->getConfig()->setOption(RawHtml::MIGHT_NOT_BE_PARSED, $mightNotBeParsed);
        }

        $this->followsOtherListContent = $followsOtherListContent;

        if ($isCleanTable) {
            $this->isInsideCleanTable = false;
        }

        $containsBlock = $this->hasOutputBlock;

        // Escaping would break a block's own Markdown, and would show where Markdown isn't parsed
        $isLeftAsItIs = $containsBlock || $startsInRawHtml;

        // Now that child nodes have been converted, convert the original node.
        // Whatever converter it has, inline code can't be left as Markdown where that might not get parsed.
        // Without one, it isn't converted to Markdown.
        if ($tag === 'code' && ! $converter instanceof DefaultConverter && ! $element->isDescendantOf('pre') && ($this->isInsideKeptBlock || $this->isWhereMarkdownMightNotBeParsed($element))) {
            $markdown = $this->isRemoved($tag) ? '' : RawHtml::fromCode(CodeText::inline($element, $this->getConfig()));
        } else {
            if ($preContext !== null) {
                $this->getConfig()->setOption(PreformattedCode::CONTEXT, $preContext);
            }

            $this->getConfig()->setOption(RawHtml::IS_INSIDE_INLINE_MARKDOWN, $isInsideInlineMarkdown);
            // Already set when a converter is converting other HTML with this same instance, to use in its own output.
            // Tags in code aren't raw HTML, so only what came before a <pre> matters to it.
            $mightNotBeParsed = $this->getConfig()->getOption(RawHtml::MIGHT_NOT_BE_PARSED);
            $this->getConfig()->setOption(RawHtml::MIGHT_NOT_BE_PARSED, $mightNotBeParsed === true || $startsInRawHtml || $startsAfterUnknownTag || ($this->isInsideKeptBlock && \in_array($tag, ['pre', 'code'], true)) || ($tag[0] !== '#' && $this->isWhereMarkdownMightNotBeParsed($element, $tag === 'pre' ? false : null)));
            if ($isLeftAsItIs) {
                $this->getConfig()->setOption(LineStart::IS_LEFT_AS_IT_IS, true);
            }

            $hadCustomFence = $this->getConfig()->getOption(Backticks::HAS_CUSTOM_FENCE);
            $this->getConfig()->setOption(Backticks::HAS_CUSTOM_FENCE, $hasCustomCode);

            $deletionAroundBlock       = $this->deletionAroundBlock;
            $this->deletionAroundBlock = $isAroundBlock ? $tag : null;

            try {
                $markdown = $this->convertToMarkdown($element);
            } finally {
                $this->deletionAroundBlock = $deletionAroundBlock;
                if ($preContext !== null) {
                    $this->getConfig()->setOption(PreformattedCode::CONTEXT, null);
                }

                $this->getConfig()->setOption(Backticks::HAS_CUSTOM_FENCE, $hadCustomFence);
                $this->getConfig()->setOption(RawHtml::IS_INSIDE_INLINE_MARKDOWN, null);
                $this->getConfig()->setOption(RawHtml::MIGHT_NOT_BE_PARSED, $mightNotBeParsed);
                if ($isLeftAsItIs) {
                    $this->getConfig()->setOption(LineStart::IS_LEFT_AS_IT_IS, null);
                }
            }
        }

        if ($converter instanceof TableConverter && $outerTableState !== null) {
            [$alignments, $caption, , , , $outerTableState[5]] = $converter->swapState([[], null]);
            if ($isAmongRows) {
                $outerTableState[0] = $alignments;
            }

            // A custom converter which unwraps the table might not have output its caption
            if ($caption !== null && $caption !== '') {
                $outerTableState[1] .= ($outerTableState[1] === null || $outerTableState[1] === '' ? '' : "\n\n") . $caption;
            }

            $converter->swapState($outerTableState);
        }

        if ($isAroundBlock && $element instanceof Element) {
            // The deletion after it would otherwise be taken for part of the same run, as there are no blocks left in it
            $element->markAsAroundBlock(true);
        }

        // A `~` from another converter could otherwise start a code block along with the delimiters of a deletion inside of it
        if ($this->getConfig()->getOption(StrikethroughConverter::IS_ENABLED) === true && ! $this->isBundled($converter) && ! RawHtml::isBlockTag($tag) && \strpos(\ltrim($element->getValue()), '~') === 0 && ! $element->isDescendantOf('pre')) {
            $markdown = \preg_replace('/^(\s*+)~(?=~~)/', '$1&#126;', $markdown) ?? $markdown;
        }

        $endsHtmlBlock = false;
        // Any code block which can't be fenced is output as HTML as well
        $mightStayOpen = $mightStayOpen || ($tag === 'pre' && \substr($markdown, 0, 5) === '<pre>' && \substr($markdown, -1) !== "\n" && ! $this->isInsideFlatTable($element) && $this->mightStartLine($element));

        if ($mightStayOpen && $markdown !== '') {
            $isFollowed = $this->isFollowedOnLine($element);
            if (! $isBlock) {
                $markdown = ($this->hasCode && ($isFollowed || \strpos($markdown, "\n") !== false) ? '<wbr>' : '') . $markdown;
            } elseif ($isFollowed && ! ($isInsideInlineMarkdown && $this->isInsideDelimiters($element))) {
                // Inside of delimiters, one of those could end the line of a block after this one instead of its tag
                if ($isInsideInlineMarkdown || ($tag !== '#comment' && $this->isInsideKeptTag($element))) {
                    // Whatever comes after a blank line which is already there is parsed as Markdown
                    $markdown = \substr($markdown, -2) === "\n\n" ? $markdown : \rtrim($markdown, "\n") . "\n";
                } else {
                    $markdown      = \rtrim($markdown, "\n") . "\n\n";
                    $endsHtmlBlock = true;
                }
            }
        }

        if ($tag === 'pre' && $this->isInsideKeptBlock && ! $converter instanceof DefaultConverter && \strpos($markdown, '<pre>') === 0) {
            $markdown = \rtrim($markdown, "\n");
            if ($codeAttributes !== '' && \substr($markdown, -\strlen('</pre>')) === '</pre>') {
                // Only right after the <pre> is a newline discarded
                $contents = \preg_replace('/^(?:&#10;|\n)/', '', (string) \substr($markdown, \strlen('<pre>'), -\strlen('</pre>')));
                $markdown = '<pre><code' . $codeAttributes . '>' . $contents . '</code></pre>';
            }

            $markdown .= $isInsideInlineMarkdown ? '' : "\n\n";
        }

        if ($tag === 'head' && $this->hasCode && \strpos($markdown, '<head><') === 0 && ! $this->isRemovedHead($element)) {
            $markdown = "<head>\n" . (string) \substr($markdown, \strlen('<head>'));
        }

        $this->addDelimiters($element, $converter, $markdown);
        if ($tag === 'li' && \preg_match('~^\s*+(?:(?:(?:[-*+]|\d++\.)[^\S\n]*+)++|\S++[^\S\n]*+)(?:\n|\z)~u', $markdown) !== 0) {
            $this->followsEmptyListItem = true;
        }

        // This doesn't depend on which converter the emphasis or heading has, as breaks inside of it are kept either way
        if ($element instanceof Element && (\in_array($tag, self::EMPHASIS, true) || $converter instanceof StrikethroughConverter || \preg_match('/^h[1-6]\z/', $tag) === 1)) {
            $markdown = $this->withoutLoneBreaks($element, $markdown);
        }

        // Text is by far the most common node, so it's ruled out before the tag is looked up
        $this->hasOutputBlock = $hadOutputBlock || ($markdown !== '' && ($containsBlock || ($tag[0] !== '#' && RawHtml::isBlockTag($tag))));

        if ($endsHtmlBlock) {
            $this->isAfterRawHtml = false;
        } elseif ($startsHtmlBlock) {
            // Its closing tag can start one too
            $this->isAfterRawHtml = true;
        } elseif ($this->endsOnBlankLine($element, $converter, $markdown)) {
            $this->isAfterRawHtml = false;
        } elseif (RawHtml::startsBlock($markdown) || $this->isTableRows($element, $converter)) {
            // Anything else output as HTML, such as a comment, as well as table rows which no blank line follows,
            // since whatever comes next would be taken as another row, cells and all
            $this->isAfterRawHtml = true;
        }

        if ($endsHtmlBlock) {
            $this->isAfterKeptBlock = true;
        } elseif ($this->isAfterKeptBlock && $this->endsOnBlankLine($element, $converter, $markdown)) {
            $this->isAfterKeptBlock = false;
        }

        if ($isAlwaysRaw || $endsHtmlBlock || $this->endsOnBlankLine($element, $converter, $markdown)) {
            $this->isAfterUnknownTag = false;
        }

        if ($markdown === '') {
            $this->isAfterKeptBlock = $wasAfterKeptBlock;
        }

        // Nothing inside of a removed element was output at all, and one can also be left out for what it contains
        if ($this->isRemoved($tag) || ($startsHtmlBlock && $markdown === '')) {
            $this->isAfterRawHtml = $wasAfterRawHtml;
        }

        if ($isInsideInlineMarkdown && \trim($markdown) === '') {
            $leadingBlankLine = '';
            $canStartList     = false;
        } elseif ($isInsideInlineMarkdown && $leadingBlankLine !== '') {
            // In a list which comes first in an item, the lines after that are already indented further than its contents
            $markdown = \ltrim($markdown, " \n");
        }

        if ($leadingBlankLine === '' && $canStartList && ! $converter instanceof DefaultConverter && $this->needsBlankLineToStartList($element, $markdown)) {
            $leadingBlankLine = $this->getMissingBlankLine($element);
            if ($leadingBlankLine !== '' && \strpos($markdown, "\n") === 0) {
                // The first item of a nested list already ends the line before it
                $leadingBlankLine = (string) \substr($leadingBlankLine, 1);
            }
        }

        $this->followsOtherListContent = $this->isFollowedAsOtherListContent($element, $converter, $markdown);

        if ($markdown !== '') {
            $markdown = $leadingBlankLine . $markdown;

            // Otherwise whatever came next could be taken as part of it
            if ($this->isOutsideOfItsContainer($element, $converter)) {
                $markdown .= "\n";
            }
        }

        // Text is escaped on its own, and is by far the most common node
        if ($tag !== '#text' && $this->needsSeparator($element, $markdown)) {
            $markdown = ' ' . $markdown;
        }

        // List items trim the blank line which ended the raw HTML, and any converter which isn't bundled might.
        // Where there was raw HTML in them, only one after the last tag counts.
        $containsRawHtml = $this->hasOutputRawHtml;
        if (! $this->isAfterRawHtml && ($wasAfterRawHtml || $containsRawHtml) && ($tag === 'li' || ! $this->isBundled($converter))) {
            $start                = $containsRawHtml ? (int) \strrpos($markdown, '<') : 0;
            $this->isAfterRawHtml = \strpos($markdown, "\n\n", $start) === false;
        }

        // A code block output as HTML has its own blank line after it, which could get trimmed as well
        $isHtmlCodeBlock        = $tag === 'pre' && RawHtml::startsBlock(\ltrim($markdown));
        $this->hasOutputRawHtml = $hadOutputRawHtml || $containsRawHtml || $endsHtmlBlock || $isHtmlCodeBlock || $this->isAfterRawHtml;

        $containsUnknownTag = $this->hasOutputUnknownTag;
        if ($markdown === '') {
            $this->isAfterUnknownTag = $wasAfterUnknownTag;
        } elseif (! $this->isAfterUnknownTag && ($wasAfterUnknownTag || $containsUnknownTag) && ($tag === 'li' || ! $this->isBundled($converter))) {
            $start                   = $containsUnknownTag ? (int) \strrpos($markdown, '<') : 0;
            $this->isAfterUnknownTag = \strpos($markdown, "\n\n", $start) === false;
        }

        $this->hasOutputUnknownTag = $hadOutputUnknownTag || $containsUnknownTag || $this->isAfterUnknownTag;

        // A `!` right before a link would make an image out of it. This is checked here rather than for the link
        // itself, since only now is it known whether anything output around the link separates the two.
        // A `[` in text is escaped on its own. One at the start of a table can be from a caption, which is only output there.
        // One at the start of a stripped link can be from a link inside of it, if there was whitespace before that.
        $isLink         = $converter instanceof LinkConverter;
        $startsWithLink = $markdown !== '' && $markdown[0] === '[' && ($isLink || $childStartsWithLink === true || $converter instanceof TableConverter);
        if ($startsWithLink && $element instanceof Element) {
            $exclamationMark = $element->escapePrecedingExclamationMark($this->isWhereMarkdownMightNotBeParsed($element, $wasAfterRawHtml));
        } elseif ($exclamationMark !== null && $element instanceof Element) {
            [$markdown, $exclamationMark] = $this->escapeLeadingExclamationMark($element, $markdown, $exclamationMark);
        }

        // Create a DOM text node containing the Markdown equivalent of the original node

        // Replace the old $node e.g. '<h3>Title</h3>' with the new $markdown_node e.g. '### Title'
        $element->setFinalMarkdown($markdown);

        // Nothing has to be kept apart if there's no output, or if that has a separator of its own. A converter could have replaced it.
        if ($separator !== null && $separator->getParent() !== null && (\trim($markdown) === '' || \strpos($markdown, $separator->getValue()) === 0)) {
            // Whitespace in the block was left out because of the separator, but it can still be needed before what comes next
            $output = $markdown === '' && $isPadded ? $separator->getNextSibling() : null;
            $next   = $output !== null ? $output->getNext() : null;
            $separator->setFinalMarkdown($next !== null && ! $next->isBlock() ? ' ' : '');
        }

        $this->outputStartsWithLink    = $markdown === '' ? null : $startsWithLink;
        $this->leadingExclamationMark  = $exclamationMark;
        $this->outputHasInnerBlankLine = \strpos(\ltrim($markdown), "\n\n") !== false;
    }

    /**
     * Another pair of delimiters inside of the same kind of emphasis would change what the outer ones mean, such as
     * `**foo**` for italics inside of italics
     */
    private function unwrapNestedEmphasis(Element $element, string $tag, ConverterInterface $converter): void
    {
        // Any other converter could do something else with some of them, such as those with a certain attribute
        $class = EmphasisConverter::class;
        $tags  = $tag === 'b' || $tag === 'strong' ? ['b', 'strong'] : ['em', 'i'];
        if ($converter instanceof StrikethroughConverter) {
            $class = StrikethroughConverter::class;
            $tags  = StrikethroughConverter::addTags([], $this->getConfig());
        }

        $tags = \array_filter($tags, function (string $tag) use ($class): bool {
            return \get_class($this->environment->getConverterByTag($tag)) === $class && ! $this->isRemoved($tag);
        });

        if (\in_array($tag, $tags, true)) {
            $element->unwrapDescendants($tags);
        }
    }

    /**
     * Whether a backtick or backslash output before the element would merge with or escape the start of its code or HTML
     *
     * Converters already keep code and comments apart from those, but anything around them could have trimmed that away
     * again. For tags kept as HTML, this is the only check.
     */
    private function needsSeparator(ElementInterface $element, string $markdown): bool
    {
        // Inside of a <pre>, a space would change the code
        if (\preg_match('~^\\\\*+(?:`|<(?!br>))~', $markdown) !== 1 || $element->isDescendantOf('pre')) {
            return false;
        }

        if ($markdown[0] === '`' && $this->getConfig()->getOption(StrikethroughConverter::IS_ENABLED) === true && PrecedingMarkdown::endsInTilde($element)) {
            return true;
        }

        return $markdown[0] === '`' ? PrecedingMarkdown::endsInDelimiterHazard($element) : PrecedingMarkdown::endsInEscape($element);
    }

    /**
     * A break kept as HTML would start an HTML block if it ended up on a line of its own, such as between two lists,
     * and nothing up to the next blank line would be parsed as Markdown. Whether it does is only known once everything
     * inside of the emphasis or heading has been converted. The same goes for one after nothing but the marker of a list
     * item or other block, which there are many kinds of in different parsers, so any text with a space after it could
     * be one.
     */
    private function withoutLoneBreaks(Element $element, string $markdown): string
    {
        if (\strpos($markdown, '<br>') === false || $element->getLevelsInside(StrikethroughConverter::addTags(self::EMPHASIS, $this->getConfig())) > 0 || HeaderConverter::getHeadingAround($element) !== null || HardBreakConverter::isPreservedInCell($element, $this->getConfig())) {
            return $markdown;
        }

        // Some parsers allow any whitespace after it, going by what `\s` matches in JavaScript or Python. Control
        // characters count as well, since older versions of libxml leave most of them out of the final output.
        $pattern = '~(*ANYCRLF)^[^<\r\n]*+(?<![^\s\x00-\x1F>\x{FEFF}])\K<br>(?=[\h\x00-\x09\x0B\x0C\x0E-\x1F\x{85}\x{2028}\x{2029}\x{FEFF}]*+(?:[\r\n]|\z))~mu';

        // It can't be matched against invalid UTF-8, which another converter could have output
        return \preg_replace($pattern, '', $markdown) ?? \str_replace('<br>', '', $markdown);
    }

    /**
     * Settles whether a `!` at the start of an element is escaped, now that it's known what is output right before it
     *
     * @param array{int, bool} $exclamationMark
     *
     * @return array{string, array{int, bool}|null} The Markdown, and what the parent needs to do the same
     */
    private function escapeLeadingExclamationMark(Element $element, string $markdown, array $exclamationMark): array
    {
        [$backslashes, $isAdded] = $exclamationMark;

        // Anything else output before them keeps the backslashes before the element apart from the ones inside of it
        $start = \strspn($markdown, " \t\n\r\0\x0B");
        if (\strspn($markdown, '\\', $start) !== $backslashes || \substr($markdown, $start + $backslashes, 2) !== '![') {
            return [$markdown, null];
        }

        [$count, $isAtStart] = $element->countPrecedingBackslashes();

        // As does whitespace, unless it's at the start of the parent as well, which might trim it
        if ($start > 0) {
            return [$markdown, $isAtStart && $count === 0 ? $exclamationMark : null];
        }

        if ($count % 2 === 1) {
            $markdown     = $isAdded ? (string) \substr($markdown, 1) : '\\' . $markdown;
            $backslashes += $isAdded ? -1 : 1;
            $isAdded      = ! $isAdded;
        }

        return [$markdown, $isAtStart ? [$backslashes + $count, $isAdded] : null];
    }

    /**
     * Strikethrough can't go around blocks, so a deletion with any of those in it gets the default converter instead
     */
    private function getConverter(ElementInterface $element): ConverterInterface
    {
        $converter = $this->environment->getConverterByTag($element->getTagName());

        return $converter instanceof StrikethroughConverter && StrikethroughConverter::isAroundBlock($element) && ! $this->isRemoved($element->getTagName())
            ? $this->environment->getConverterByTag(DefaultConverter::DEFAULT_CONVERTER)
            : $converter;
    }

    /**
     * Convert to Markdown
     *
     * Converts an individual node into a #text node containing a string of its Markdown equivalent.
     *
     * Example: An <h3> node with text content of 'Title' becomes a text node with content of '### Title'
     *
     * @return string The converted HTML as Markdown
     */
    protected function convertToMarkdown(ElementInterface $element): string
    {
        $tag = $element->getTagName();

        // Strip nodes named in remove_nodes
        if ($this->isRemoved($tag)) {
            return '';
        }

        $converter = $this->environment->getConverterByTag($tag === $this->deletionAroundBlock ? DefaultConverter::DEFAULT_CONVERTER : $tag);
        $markdown  = $converter->convert($element);

        // Escape only literal text at a new paragraph, before it mixes with Markdown from other converters.
        // Spaces there would hide a marker from being escaped, or add up to the indentation of a code block.
        if ($converter instanceof TextConverter && $this->getConfig()->getOption('strip_tags') && $this->followsBlankLine($element, true)) {
            return LineStart::escape(\ltrim($markdown, ' '));
        }

        return $markdown;
    }

    /**
     * These have no children in HTML, but older versions of libxml leave out the prefix of a tag such as `<x:br>`,
     * which can have some
     */
    private function ignoresChildren(ConverterInterface $converter): bool
    {
        return $converter instanceof HardBreakConverter || $converter instanceof HorizontalRuleConverter || $converter instanceof ImageConverter;
    }

    private function isBundled(ConverterInterface $converter): bool
    {
        // An anonymous class is named after the interface it implements, or the class it extends, followed by an `@`
        return \preg_match('~^' . \preg_quote(__NAMESPACE__, '~') . '\\\\Converter\\\\\w++\z~', \get_class($converter)) === 1;
    }

    private function isRemoved(string $tag): bool
    {
        $tagsToRemove = Coerce::toString($this->getConfig()->getOption('remove_nodes') ?? '');

        // No tag name is empty, and this is asked several times for every node
        return $tagsToRemove !== '' && \in_array($tag, \explode(' ', $tagsToRemove), true);
    }

    /**
     * Whether any part of a table is somewhere other than where the table converter expects it.
     *
     * Rows and cells are then output wherever they happen to be, which nothing else here accounts for.
     */
    private function hasMalformedTable(\DOMDocument $document): bool
    {
        $notRow     = 'not(self::tr)';
        $notSection = 'not(self::caption or self::colgroup or self::thead or self::tbody or self::tfoot or self::tr)';
        $other      = $this->getConfig()->getOption('preserve_comments') ? 'node()[self::processing-instruction() or self::comment()]' : 'processing-instruction()';

        $paths = [
            // `//table//table` would go through the contents of each table again for every table around it
            '//table[ancestor::table]',
            '//tr[not(parent::table or parent::thead or parent::tbody or parent::tfoot)]',
            '//td[not(parent::tr)]',
            '//th[not(parent::tr)]',
            '//col[not(ancestor::table)]',
            '//caption[not(parent::table)]',
            '//colgroup[not(parent::table)]',
            '//thead[not(parent::table)]',
            '//tbody[not(parent::table)]',
            '//tfoot[not(parent::table)]',
            '//table/*[' . $notSection . ']',
            '//thead/*[' . $notRow . ']',
            '//tbody/*[' . $notRow . ']',
            '//tfoot/*[' . $notRow . ']',
            '//tr/*[not(self::td or self::th)]',
            '//colgroup/*[not(self::col)]',
            '//col/*',
            '//table/' . $other,
            '//thead/' . $other,
            '//tbody/' . $other,
            '//tfoot/' . $other,
            '//tr/' . $other,
            '//colgroup/' . $other,
            '//col/' . $other,
        ];

        // Unlike a query, counting doesn't put the nodes in document order, which can take time
        // proportional to the square of how many there are, as can combining them in a union
        $xpath = new \DOMXPath($document);
        foreach ($paths as $path) {
            $count = $xpath->evaluate('count(' . $path . ')');
            if (! \is_float($count) || $count > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param bool|null $isAfterRawHtml Whether what came right before the element is raw HTML, if not the current state
     */
    private function isWhereMarkdownMightNotBeParsed(ElementInterface $element, ?bool $isAfterRawHtml = null): bool
    {
        if (($isAfterRawHtml ?? ($this->isAfterRawHtml || $this->isAfterUnknownTag || $this->isAfterKeptBlock)) || $this->getConfig()->getOption(RawHtml::KEEPS_ALL_CODE_AS_HTML) === true) {
            return true;
        }

        // Set for everything which a converter from elsewhere has inside of raw HTML, or converts with this same instance
        if ($this->getConfig()->getOption(RawHtml::MIGHT_NOT_BE_PARSED) === true) {
            return true;
        }

        return $this->getConfig()->getOption(RawHtml::FLATTENS_TABLE_CELLS) === true
            && RawHtml::isInsideTable($element)
            && ! $this->isInsideCleanTable;
    }

    private function usesDefaultCodeConversion(): bool
    {
        return \get_class($this->environment->getConverterByTag('code')) === CodeConverter::class
            // A subclass can convert code itself
            && (new \ReflectionMethod($this, 'convertToMarkdown'))->getDeclaringClass()->getName() === self::class;
    }

    /**
     * Whether a table is converted to rows which start on their own lines, with no HTML output anywhere among them
     */
    private function isCleanTable(ElementInterface $element, ConverterInterface $converter): bool
    {
        return ! $converter instanceof DefaultConverter
            && ! $this->isInsideInlineMarkdown()
            && ! $this->containsHtml($element);
    }

    private function containsHtml(ElementInterface $element): bool
    {
        if (! $element->hasChildren()) {
            return false;
        }

        foreach ($element->getChildren() as $child) {
            if ($child->isText()) {
                continue;
            }

            // A caption is output apart from the rows, and anything which isn't an element could be output as it is
            $tag = $child->getTagName();
            if ($tag[0] === '#' || \in_array($tag, ['caption', 'pre', 'table'], true)) {
                return true;
            }

            // None of the tags inside of it are output
            if ($tag === 'code' && $this->usesDefaultCodeConversion()) {
                continue;
            }

            if ($this->isKeptAsHtml($child, $this->getConverter($child)) || $this->containsHtml($child)) {
                return true;
            }
        }

        return false;
    }

    private function isInsideInlineMarkdown(): bool
    {
        return $this->isInsideInlineMarkdown;
    }

    /**
     * Code could gain spaces in a fence in a list which comes first in an item, and anything after raw HTML decides how the
     * code after it is output, so only other blocks can start a line there
     */
    private function cannotStartLine(ElementInterface $element): bool
    {
        return $this->isInsideInlineMarkdown && (
            $element->getTagName() === 'pre'
            || $this->isAfterRawHtml
            || $this->isAfterUnknownTag
            || $this->isInsideDelimiters($element)
            || RawHtml::isInsideInlineMarkdown($element, $this->getConfig()->getOption(RawHtml::FLATTENS_TABLE_CELLS) === true, false)
        );
    }

    private function isKeptAsHtml(ElementInterface $element, ConverterInterface $converter): bool
    {
        $tag = $element->getTagName();
        if (! RawHtml::isValidTagName($tag) || $this->isRemoved($tag)) {
            return false;
        }

        if ($converter instanceof LinkConverter) {
            return $element->getAttribute('href') === '' && ! $this->getConfig()->getOption('strip_placeholder_links');
        }

        if (! $converter instanceof DefaultConverter && ! $converter instanceof DivConverter) {
            return false;
        }

        if ($this->getConfig()->getOption('strip_tags', false)) {
            return false;
        }

        // sanitize() removes these from the start of the output when they have no attributes
        if ($tag === 'html' || $tag === 'body') {
            return ! $element instanceof Element || $element->hasAttributes() || ! $this->isRootOrItsBody($element);
        }

        return true;
    }

    private function isRootOrItsBody(Element $element): bool
    {
        $parent = $element->getParent();
        if ($parent === null || $element->getTagName() === 'html') {
            return $parent !== null && $parent->getTagName() === '#document';
        }

        // After anything other than a tag, such as </head>, the body's own tag could be at the start of a line
        return $parent->getTagName() === 'html' && \in_array((string) \substr(PrecedingMarkdown::getEndOfSiblings($element), -1), ['', '>'], true);
    }

    /**
     * Whether either tag of an element which is kept as HTML could start an HTML block
     */
    private function canStartHtmlBlock(ElementInterface $element): bool
    {
        // Any other tag only starts one when it's alone on its line
        return RawHtml::isBlockTag($element->getTagName()) || $this->canOutputLineBreak($element);
    }

    private function canOutputLineBreak(ElementInterface $element): bool
    {
        // Nodes without any have no child list at all on older versions of PHP
        if (! $element->hasChildren()) {
            return false;
        }

        foreach ($element->getChildren() as $child) {
            if ($child->isText()) {
                // Other text has its line breaks collapsed
                if ($this->environment->getConverterByTag('#text') instanceof DefaultConverter && \strpbrk($child->getValue(), "\r\n") !== false) {
                    return true;
                }

                continue;
            }

            $tag = $child->getTagName();
            if (\in_array($tag, ['code', 'img'], true)) {
                continue;
            }

            $isInline = \in_array($tag, StrikethroughConverter::addTags(['a', 'b', 'em', 'i', 'strong'], $this->getConfig()), true)
                || ($tag[0] !== '#' && ! RawHtml::isBlockTag($tag) && $this->environment->getConverterByTag($tag) instanceof DefaultConverter);

            if (! $isInline || $this->canOutputLineBreak($child)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the element's Markdown is certain to start on a line of its own where Markdown is parsed
     */
    private function startsOnOwnLine(ElementInterface $element, ConverterInterface $converter): bool
    {
        if ($converter instanceof DefaultConverter || $this->isInsideInlineMarkdown()) {
            return false;
        }

        switch ($element->getTagName()) {
            case 'blockquote':
            case 'ol':
            case 'pre':
            case 'table':
            case 'ul':
                // These get a blank line put before them
                return true;
            case 'li':
                $parent = $element->getParent();

                return $parent !== null && \in_array($parent->getTagName(), ['ol', 'ul'], true) && ($this->followsOtherListContent || RawHtml::startsLine($element));
            case 'h1':
            case 'h2':
            case 'h3':
            case 'h4':
            case 'h5':
            case 'h6':
            case 'p':
                // Which only matters when there is something to reset
                return $this->isAfterRawHtml && $this->followsBlankLine($element);
            default:
                return false;
        }
    }

    /**
     * These aren't recognized unless they start on their own line, outside of any HTML block
     */
    private function getLeadingBlankLine(ElementInterface $element, ConverterInterface $converter): string
    {
        $tag = $element->getTagName();

        // These would otherwise be run into the inline Markdown before them, such as an image.
        // On the same line as raw HTML, they can't be parsed as Markdown either way.
        $isParagraphLike = \in_array($tag, ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'hr', 'p'], true);
        if ($isParagraphLike && $this->isAfterRawHtml) {
            return '';
        }

        if (! $isParagraphLike && ! \in_array($tag, ['blockquote', 'ol', 'pre', 'table', 'ul'], true) && ! ($tag === 'li' && $this->followsOtherListContent) && ! $this->isOutsideOfItsContainer($element, $converter)) {
            return '';
        }

        if ($converter instanceof DefaultConverter || $this->cannotStartLine($element) || $this->followsBlankLine($element)) {
            return '';
        }

        // A list inside of another is already put on a line of its own, which is enough to continue the outer one
        $parent   = $element->getParent();
        $isNested = $parent !== null && ($parent->getTagName() === 'li' || (\in_array($parent->getTagName(), ['ol', 'ul'], true) && ! $this->followsOtherListContent && RawHtml::startsLine($element)));
        if (! $this->isAfterRawHtml && \in_array($tag, ['ol', 'ul', 'li', 'tr'], true) && $isNested) {
            return '';
        }

        return $this->getMissingBlankLine($element);
    }

    /**
     * Whether whatever the element is in could trim a blank line put before it, as nothing else has been output in there
     */
    private function mightBeTrimmed(ElementInterface $element): bool
    {
        if ($this->followsOtherListContent) {
            return false;
        }

        for ($node = $element; $node !== null; $node = $node->getParent()) {
            $converter = $this->getConverter($node);
            if ($node !== $element && $this->isKeptAsHtml($node, $converter)) {
                return false;
            }

            if ($node !== $element && ! $converter instanceof DefaultConverter && ! $converter instanceof DivConverter) {
                return true;
            }

            if (PrecedingMarkdown::hasContent($node)) {
                return false;
            }
        }

        return false;
    }

    private function isStrippedBlock(ElementInterface $element, ConverterInterface $converter): bool
    {
        $tag = $element->getTagName();

        return RawHtml::isBlockTag($tag)
            && ! \in_array($tag, ['pre', 'script', 'style'], true)
            && ($converter instanceof DefaultConverter || $converter instanceof DivConverter)
            // Any other could output something inline for it, such as a cell of a table
            && $this->isBundled($converter)
            && $element->hasChildren()
            && ! $this->isRemoved($tag)
            && (bool) $this->getConfig()->getOption('strip_tags', false);
    }

    /**
     * The text of a stripped block would otherwise run into what's before it
     *
     * @return Element|null What was put before the block, if anything
     */
    private function separateFromInlineContent(Element $element): ?Element
    {
        $separator = $this->isInsideInlineMarkdown() ? ' ' : "\n\n";
        $siblings  = 0;
        $node      = $element;
        while (true) {
            $end = PrecedingMarkdown::getEndOfSiblings($node, $siblings);
            if ($siblings > PrecedingMarkdown::MAX_SIBLINGS || \in_array(\substr($end, -1), ["\n", $separator], true)) {
                return null;
            }

            if ($end !== '' && PrecedingMarkdown::hasContent($node)) {
                return PrecedingMarkdown::endsInNewline($node, []) ? null : $element->insertTextBefore($separator);
            }

            $node = $node->getParent();
            if ($node === null) {
                return null;
            }

            // Another stripped block around it has already been kept apart, with nothing but whitespace output since then
            $converter = $this->getConverter($node);
            if (! $converter instanceof DefaultConverter || ! $this->isBundled($converter) || $this->isStrippedBlock($node, $converter)) {
                return null;
            }
        }
    }

    /**
     * After a paragraph, only a bullet or a number of 1 with something after it can start a list. On its own, a `-` would
     * make a heading out of the paragraph instead.
     *
     * @see https://spec.commonmark.org/0.31.2/#example-285
     */
    private function needsBlankLineToStartList(ElementInterface $element, string $markdown): bool
    {
        if ($element->getTagName() === 'ol') {
            return \preg_match('~^\s*+1\. {1,2}\S~', $markdown) !== 1;
        }

        if ($element->getTagName() !== 'ul' || \preg_match('~^\s*+[-*+][ \t]*+(?:\n|\z)~', $markdown) !== 1) {
            return false;
        }

        // Directly inside of another list, it either comes after an item, which can't be continued by a marker, or is at
        // the start of that list, which gets the blank line itself
        $parent = $element->getParent();

        return $parent === null || ! \in_array($parent->getTagName(), ['ol', 'ul'], true);
    }

    private function getMissingBlankLine(ElementInterface $element): string
    {
        if ($this->followsBlankLine($element)) {
            return '';
        }

        return \substr(PrecedingMarkdown::getEndOfSiblings($element), -1) === "\n" ? "\n" : "\n\n";
    }

    /**
     * Whether what comes after the element in its parent follows something other than list items without a blank line
     */
    private function isFollowedAsOtherListContent(ElementInterface $element, ConverterInterface $converter, string $markdown): bool
    {
        // A comment ends its own HTML block, so it only matters to what's on the same line
        if (\trim($markdown) === '' || $element->getTagName() === '#comment') {
            return $this->followsOtherListContent;
        }

        if ($element->getTagName() === 'li' && ! $converter instanceof DefaultConverter) {
            return false;
        }

        return ! $this->endsOnBlankLine($element, $converter, $markdown);
    }

    /**
     * Whether it's a table row or list item with no table or list around it to keep it apart from what's next to it
     */
    private function isOutsideOfItsContainer(ElementInterface $element, ConverterInterface $converter): bool
    {
        if ($converter instanceof DefaultConverter) {
            return false;
        }

        $tag = $element->getTagName();
        if ($tag === 'tr') {
            return ! $element->isDescendantOf('table');
        }

        if ($tag !== 'li') {
            return false;
        }

        $parent = $element->getParent();

        return $parent === null || ! \in_array($parent->getTagName(), ['ol', 'ul'], true);
    }

    private function isTableRows(ElementInterface $element, ConverterInterface $converter): bool
    {
        if ($converter instanceof DefaultConverter) {
            return false;
        }

        return $element->getTagName() === 'table' || $this->isOutsideOfItsContainer($element, $converter);
    }

    /**
     * Whether nothing output before the element could be part of the same paragraph as its contents
     */
    private function startsInlineContent(ElementInterface $element): bool
    {
        if ($this->isInsideInlineMarkdown || $this->environment->getConverterByTag($element->getTagName()) instanceof DefaultConverter) {
            return false;
        }

        // Some parsers take in every line before the underline of a heading inside of an item, even those of nested items
        $tag = $element->getTagName();
        if (! \in_array($tag, ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'li', 'p'], true) || $element->isDescendantOf('li')) {
            return false;
        }

        if ($tag === 'li') {
            $parent = $element->getParent();

            return ! $this->followsEmptyListItem && $parent !== null && \in_array($parent->getTagName(), ['ol', 'ul'], true);
        }

        return $this->followsBlankLine($element);
    }

    /**
     * Remembers the delimiters which were output for the element itself, as opposed to its contents
     */
    private function addDelimiters(ElementInterface $element, ConverterInterface $converter, string $markdown): void
    {
        $tag = $element->getTagName();
        if ($tag === 'code') {
            return;
        }

        // Some parsers would pair it with the delimiter of code in a later item
        if ($tag === '#cdata-section' && $this->followsEmptyListItem && \strpos($markdown, '`') !== false) {
            $config     = $this->getConfig();
            $delimiters = Coerce::toString($config->getOption(PrecedingMarkdown::DELIMITERS) ?? '');
            if (\strpos($delimiters, '`') === false) {
                $config->setOption(PrecedingMarkdown::DELIMITERS, $delimiters . '`');
            }
        }

        // The contents of a <script> or <style> are output as text with `strip_tags`
        $isText = \in_array($tag, ['#text', '#cdata-section'], true);

        $config     = $this->getConfig();
        $delimiters = $previous = Coerce::toString($config->getOption(PrecedingMarkdown::DELIMITERS) ?? '');
        if (! $isText && \strpos($markdown, '[') === 0 && \strpos($delimiters, '[') === false && $this->startsLine($element)) {
            $delimiters .= '[';
            $previous    = $delimiters;
            $config->setOption(PrecedingMarkdown::DELIMITERS, $delimiters);
        }

        if (! $isText && ! \in_array($tag, self::EMPHASIS, true) && ! $converter instanceof StrikethroughConverter && $this->isBundled($converter)) {
            // Those in a URL only matter where a parser might not recognize the link, for what's in its text
            $isLink = $converter instanceof LinkConverter || $converter instanceof ImageConverter;
            if (! $isLink) {
                return;
            }

            // Inside of another link, some parsers would take a backslash before it for one which escapes its bracket
            $isUnreliable = \preg_match(self::UNRELIABLE_LINK, $markdown) === 1
                || PrecedingMarkdown::getEndOfInlineContent($element) === '\\'
                || PrecedingMarkdown::endsInUrl($element, '');
            if (! $isUnreliable) {
                return;
            }

            // Its text could then end in later code instead
            if (\strpos($delimiters, ']') === false) {
                $delimiters .= ']';
            }
        }

        $contents = null;
        foreach (['~', '*', '_'] as $delimiter) {
            if (\strpos($delimiters, $delimiter) !== false || \strpos($markdown, $delimiter) === false) {
                continue;
            }

            if ($isText) {
                // Any `*` or `_` in text is usually escaped, unlike a `~`
                $isAdded = $delimiter === '~'
                    || \preg_match('/(?<!\\\\)[' . $delimiter . ']/', $markdown) === 1
                    || PrecedingMarkdown::hasDelimiterAfterUrl($element, $markdown, $delimiter);
            } else {
                $contents = $contents ?? $element->getValue();
                $isAdded  = \substr_count($markdown, $delimiter) > \substr_count($contents, $delimiter);
            }

            if ($isAdded) {
                $delimiters .= $delimiter;
            }
        }

        if ($delimiters !== $previous) {
            $config->setOption(PrecedingMarkdown::DELIMITERS, $delimiters);
        }
    }

    /**
     * Whether some parsers could take everything after the element for a part of the HTML block which its tag starts, as
     * they only end one at a line which ends with the closing tag, rather than at a blank line
     */
    private function mightStartUnclosedBlock(ElementInterface $element, ConverterInterface $converter): bool
    {
        $tag    = $element->getTagName();
        $isKept = $tag[0] === '#'
            ? $converter instanceof CommentConverter && CommentConverter::isKept($element, $this->getConfig())
            : RawHtml::mightStartBlock($tag) && ! RawHtml::isVoidTag($tag) && $this->isKeptAsHtml($element, $converter) && ! $this->isRemovedHead($element);

        return $isKept && ! $this->isInsideFlatTable($element) && $this->mightStartLine($element);
    }

    /**
     * Whether the closest table around the element has it somewhere other than in a cell or caption
     */
    private function isDirectlyInsideTable(ElementInterface $element): bool
    {
        for ($parent = $element->getParent(); $parent !== null; $parent = $parent->getParent()) {
            if (\in_array($parent->getTagName(), ['table', 'td', 'th', 'caption'], true)) {
                return $parent->getTagName() === 'table';
            }
        }

        return false;
    }

    /**
     * Whether the element is in a cell which puts everything on one line, so a table in it can't have a delimiter row
     */
    private function isInsideFlatCell(ElementInterface $element): bool
    {
        $isInCaption = false;
        for ($parent = $element->getParent(); $parent !== null; $parent = $parent->getParent()) {
            $tag = $parent->getTagName();
            if ($tag === 'caption' || $tag === 'table') {
                // A caption is output with its table, even when it's misplaced in one of the cells
                $isInCaption = $tag === 'caption';
            } elseif (($tag === 'td' || $tag === 'th') && ! $isInCaption && \get_class($this->environment->getConverterByTag($tag)) === TableConverter::class) {
                return true;
            }
        }

        return false;
    }

    private function isInsideFlatTable(ElementInterface $element): bool
    {
        return $this->getConfig()->getOption(RawHtml::FLATTENS_TABLE_CELLS) === true && RawHtml::isInsideTable($element);
    }

    /**
     * Whether the element is output as a block, rather than as a part of the paragraph around it
     */
    private function isBlock(ElementInterface $element, ConverterInterface $converter): bool
    {
        $tag = $element->getTagName();
        if ($tag === '#comment') {
            return $this->isDirectlyInsideBlock($element);
        }

        if (\in_array($tag, self::ROOT_TAGS, true)) {
            return false;
        }

        return RawHtml::isBlockTag($tag) || ($this->isKeptAsHtml($element, $converter) && $this->containsBlock($element));
    }

    private function containsBlock(ElementInterface $element): bool
    {
        if (! $element->hasChildren()) {
            return false;
        }

        foreach ($element->getChildren() as $child) {
            // None of the tags inside of code are output
            if ($child->isText() || ($child->getTagName() === 'code' && $this->usesDefaultCodeConversion())) {
                continue;
            }

            if (RawHtml::isBlockTag($child->getTagName()) || $this->containsBlock($child)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns the class of a code block's language as an attribute, which its contents no longer have once converted
     */
    private function getLanguageAttribute(ElementInterface $element): string
    {
        $code = $this->getOnlyCode($element);

        return $code !== null && \preg_match('/(?:^|\s)(language-[\w+#.-]++)(?:\s|\z)/', $code->getAttribute('class'), $matches) === 1 ? ' class="' . $matches[1] . '"' : '';
    }

    /**
     * Whether a custom converter outputs the fence of a code block, which could have more than a language after it
     */
    private function hasCustomCode(ElementInterface $element): bool
    {
        return $this->getOnlyCode($element) !== null && ! $this->isBundled($this->environment->getConverterByTag('code'));
    }

    private function getOnlyCode(ElementInterface $element): ?ElementInterface
    {
        return (new PreformattedCode($element->getChildren(), $this->getConfig()))->code;
    }

    /**
     * Whether anything could be output between the element and the end of its line, including the end of what it's in
     */
    private function isFollowedOnLine(ElementInterface $element): bool
    {
        $node = $element;
        while (true) {
            for ($next = $node->getNextSibling(); $next !== null; $next = $next->getNextSibling()) {
                if (! $next->isWhitespace()) {
                    return $next->getTagName() !== 'br' || $this->isInsideInlineMarkdown || $element->getTagName() === '#comment';
                }
            }

            $node = $node->getParent();
            if ($node === null) {
                return false;
            }

            $tag       = $node->getTagName();
            $converter = $this->environment->getConverterByTag($tag);
            if (! RawHtml::isBlockTag($tag) || $this->isKeptAsHtml($node, $converter)) {
                return true;
            }

            // Without a tag of its own, nothing ends the line after what's in it
            if (! $converter instanceof DefaultConverter) {
                return false;
            }
        }
    }

    /**
     * Whether sanitize() removes the opening tag, which only happens at the start of the output
     */
    private function isRemovedHead(ElementInterface $element): bool
    {
        if ($element->getTagName() !== 'head' || ! $element instanceof Element || $element->hasAttributes()) {
            return false;
        }

        $parent = $element->getParent();

        return $parent !== null && ! $this->isKeptAsHtml($parent, $this->environment->getConverterByTag('html')) && PrecedingMarkdown::getEndOfSiblings($element) === '';
    }

    private function isDirectlyInsideBlock(ElementInterface $element): bool
    {
        $parent = $element->getParent();

        return ! $this->isInsideInlineMarkdown && ($parent === null || RawHtml::isBlockTag($parent->getTagName()));
    }

    private function isInsideDelimiters(ElementInterface $element): bool
    {
        for ($node = $element->getParent(); $node !== null; $node = $node->getParent()) {
            $converter = $this->getConverter($node);
            if ($converter instanceof EmphasisConverter || $converter instanceof LinkConverter) {
                return true;
            }
        }

        return false;
    }

    private function isInsideKeptTag(ElementInterface $element): bool
    {
        for ($node = $element->getParent(); $node !== null; $node = $node->getParent()) {
            $tag = $node->getTagName();
            if ($tag !== 'html' && $tag !== 'body' && $this->isKeptAsHtml($node, $this->getConverter($node))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the element's own tag could be the first thing on its line, or come right after the marker of a block
     */
    private function mightStartLine(ElementInterface $element): bool
    {
        $siblings = 0;
        $node     = $element;
        while (true) {
            $isFirst = PrecedingMarkdown::isFirstOnLine($node, $siblings);
            if ($isFirst !== null) {
                return $isFirst;
            }

            $parent = $node->getParent();
            if ($parent === null) {
                return true;
            }

            $tag       = $parent->getTagName();
            $converter = $this->getConverter($parent);
            if ($tag === 'head') {
                // Its own tag is removed from the start of the output, or put on a line of its own
                return true;
            }

            if ($this->isKeptAsHtml($parent, $converter) || ($converter instanceof LinkConverter && $parent->getAttribute('href') !== '')) {
                return false;
            }

            if (\get_class($converter) === EmphasisConverter::class) {
                $style = $this->getConfig()->getOption(\in_array($tag, ['b', 'strong'], true) ? 'bold_style' : 'italic_style');
                if (\trim(Coerce::toString($style)) !== '') {
                    return false;
                }
            } elseif (\get_class($converter) === HeaderConverter::class) {
                return HeaderConverter::isSetext($parent, $this->getConfig());
            } elseif (RawHtml::isBlockTag($tag) && $tag !== 'html' && $tag !== 'body') {
                return true;
            }

            $node = $parent;
        }
    }

    private function startsLine(ElementInterface $element): bool
    {
        $end = PrecedingMarkdown::getEndOfInlineContent($element);

        return $end === '' || $end === "\n"
            || ($end === ' ' && (! PrecedingMarkdown::hasContent($element) || PrecedingMarkdown::endsInNewline($element, [])));
    }

    /**
     * @param bool $allowSpaces Whether there can be spaces or line breaks after the blank line, such as from a <br>
     */
    private function followsBlankLine(ElementInterface $element, bool $allowSpaces = false): bool
    {
        $siblings = 0;
        $node     = $element;
        while (true) {
            $end = PrecedingMarkdown::getEndOfSiblings($node, $siblings);
            if ($end === "\n\n") {
                return true;
            }

            // The blank line can also be before whitespace at the start of an element around it
            if ($end !== '' && (! $allowSpaces || PrecedingMarkdown::hasContent($node, $siblings) || $siblings > PrecedingMarkdown::MAX_SIBLINGS)) {
                return $allowSpaces && PrecedingMarkdown::endsInBlankLine($node);
            }

            $parent = $node->getParent();
            if ($parent === null) {
                return true;
            }

            // Only those which output nothing before their contents can be looked past
            $converter = $this->getConverter($parent);
            if ($this->isKeptAsHtml($parent, $converter) || ! ($converter instanceof DefaultConverter || $converter instanceof DivConverter)) {
                return false;
            }

            $node = $parent;
        }
    }

    private function endsOnBlankLine(ElementInterface $element, ConverterInterface $converter, string $markdown): bool
    {
        $tags = ['blockquote', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'hr', 'ol', 'p', 'pre', 'table', 'ul'];

        return \in_array($element->getTagName(), $tags, true)
            && ! $converter instanceof DefaultConverter
            && ! $this->isInsideInlineMarkdown()
            && \substr($markdown, -2) === "\n\n";
    }

    protected function sanitize(string $markdown): string
    {
        $markdown = \html_entity_decode($markdown, ENT_QUOTES, 'UTF-8');
        $markdown = \trim($markdown); // Remove blank spaces at the beggining of the html

        /*
         * Removing unwanted tags. Tags should be added to the array in the order they are expected.
         * XML, html and body opening tags should be in that order. Same case with closing tags
         */
        $unwanted = ['<html>', '</html>', '<body>', '</body>', '<head>', '</head>', '&#xD;'];

        foreach ($unwanted as $tag) {
            if (\strpos($tag, '/') === false) {
                // Opening tags
                if (\strpos($markdown, $tag) === 0) {
                    $markdown = (string) \substr($markdown, \strlen($tag));
                }
            } else {
                // Closing tags, which code before them could also contain once decoded
                if (\substr($markdown, -\strlen($tag)) === $tag) {
                    $markdown = (string) \substr($markdown, 0, -\strlen($tag));
                }
            }
        }

        $markdown = \trim($markdown, "\n\r\0\x0B");

        // Everything up to another one of these would be taken for front matter, and left out along with the start of any
        // code block which that one is inside of. Some parsers ignore a byte order mark before the first, and take any of
        // these bytes for a line break before the other, even as part of a character such as `Å`.
        if (
            \preg_match('/^(\xEF\xBB\xBF)?+---[ \t]*+\n/', $markdown, $matches) === 1
            && \preg_match('/[\n\r\x0B\f\x85](?:---|\.\.\.)/', $markdown, $unused, 0, \strlen($matches[0]) - 1) === 1
        ) {
            return \substr_replace($markdown, '***', \strlen($matches[1] ?? ''), 3);
        }

        return $markdown;
    }

    /**
     * Pass a series of key-value pairs in an array; these will be passed
     * through the config and set.
     * The advantage of this is that it can allow for static use (IE in Laravel).
     * An example being:
     *
     * HtmlConverter::setOptions(['strip_tags' => true])->convert('<h1>test</h1>');
     *
     * @param array<string, mixed> $options
     *
     * @return $this
     */
    public function setOptions(array $options)
    {
        $config = $this->getConfig();

        foreach ($options as $key => $option) {
            $config->setOption($key, $option);
        }

        return $this;
    }
}
