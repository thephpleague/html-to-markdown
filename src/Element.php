<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown;

class Element implements ElementInterface
{
    /** @var \DOMNode */
    protected $node;

    /** @var ElementInterface|null */
    private $nextCached;

    /** @var \DOMNode|null */
    private $previousSiblingCached;

    /** @var SiblingPositionCache|null */
    private $siblingPositions;

    /** An attribute which no HTML has, as the names of those are always parsed as lowercase */
    private const AROUND_BLOCK = 'aroundBlock';

    /**
     * The number of an item in a list with its own numbering, which no HTML has either
     *
     * @internal
     */
    public const LIST_NUMBER = 'listNumber';

    private const MAX_TEXTS = 200;

    /**
     * Text nodes looked at recently, and the ends of their values, as many elements can come after the same ones and
     * getting a value copies all of it. They're grouped by parent, and only kept until that's converted as well.
     *
     * @var array<int, array{\DOMNode, array<int, array{\DOMNode, string}>}>
     */
    private static $texts = [];

    /** @var int */
    private static $textCount = 0;

    private const BLOCKS = [
        'blockquote' => true,
        'body' => true,
        'div' => true,
        'h1' => true,
        'h2' => true,
        'h3' => true,
        'h4' => true,
        'h5' => true,
        'h6' => true,
        'hr' => true,
        'html' => true,
        'li' => true,
        'p' => true,
        'ol' => true,
        'ul' => true,
    ];

    public function __construct(\DOMNode $node)
    {
        $this->node = $node;

        $this->previousSiblingCached = $this->node->previousSibling;
    }

    public function isBlock(): bool
    {
        return isset(self::BLOCKS[$this->getTagName()]);
    }

    public function isText(): bool
    {
        return $this->getTagName() === '#text';
    }

    public function isWhitespace(): bool
    {
        return $this->getTagName() === '#text' && \trim($this->getValue()) === '';
    }

    public function getTagName(): string
    {
        return $this->node->nodeName;
    }

    public function getValue(): string
    {
        return $this->node->nodeValue ?? '';
    }

    /**
     * @internal
     *
     * A processing instruction's value alone would lose the opening target, e.g. <?php.
     */
    public function getProcessingInstruction(): ?string
    {
        if ($this->node->nodeType !== XML_PI_NODE || $this->node->ownerDocument === null) {
            return null;
        }

        return (string) $this->node->ownerDocument->saveHTML($this->node);
    }

    public function hasParent(): bool
    {
        return $this->node->parentNode !== null;
    }

    public function getParent(): ?ElementInterface
    {
        return $this->node->parentNode ? new self($this->node->parentNode) : null;
    }

    public function getNextSibling(): ?ElementInterface
    {
        return $this->node->nextSibling !== null ? new self($this->node->nextSibling) : null;
    }

    public function getPreviousSibling(): ?ElementInterface
    {
        return $this->previousSiblingCached !== null ? new self($this->previousSiblingCached) : null;
    }

    /**
     * @internal
     *
     * @return iterable<string> The current value of each earlier sibling, nearest first
     */
    public function getPrecedingSiblingValues(): iterable
    {
        $parent = $this->node->parentNode;
        if ($parent === null) {
            return;
        }

        for ($sibling = $this->node->previousSibling; $sibling !== null; $sibling = $sibling->previousSibling) {
            // Anything else was never converted, such as the declarations before the root element
            if ($sibling->nodeType === XML_TEXT_NODE) {
                yield self::getEndOfText($sibling, $parent);
            }
        }
    }

    private static function getEndOfText(\DOMNode $node, \DOMNode $parent): string
    {
        // These can't be reused by other nodes while these are remembered
        $parentId = \spl_object_id($parent);
        $id       = \spl_object_id($node);
        if (isset(self::$texts[$parentId][1][$id])) {
            return self::$texts[$parentId][1][$id][1];
        }

        $text = $node->textContent;
        if ($text === '') {
            return '';
        }

        if (self::$textCount >= self::MAX_TEXTS) {
            self::swapTexts();
        }

        $text = PrecedingMarkdown::shorten($text);
        if (! isset(self::$texts[$parentId])) {
            self::$texts[$parentId] = [$parent, []];
        }

        self::$texts[$parentId][1][$id] = [$node, $text];
        self::$textCount++;

        return $text;
    }

    /**
     * Replaces what is remembered, so that a conversion inside of another one doesn't make that one start over
     *
     * @internal
     *
     * @param array{array<int, array{\DOMNode, array<int, array{\DOMNode, string}>}>, int} $state
     *
     * @return array{array<int, array{\DOMNode, array<int, array{\DOMNode, string}>}>, int} The previous state
     */
    public static function swapTexts(array $state = [[], 0]): array
    {
        $previous = [self::$texts, self::$textCount];

        [self::$texts, self::$textCount] = $state;

        return $previous;
    }

    private static function forgetTextsIn(\DOMNode $parent): void
    {
        $id = \spl_object_id($parent);
        if (! isset(self::$texts[$id])) {
            return;
        }

        self::$textCount -= \count(self::$texts[$id][1]);
        unset(self::$texts[$id]);
    }

    /**
     * Escapes a `!` at the end of what was output for the nearest earlier sibling with any output, unless it is escaped already
     *
     * @internal
     *
     * @param bool $mightNotBeParsed Whether this might be where Markdown isn't parsed, so that a backslash could show
     *
     * @return array{int, bool}|null Set where nothing but whitespace and then backslashes was output before the `!`, so that
     *                               any before the parent may count as well: how many there are now, and whether one was added
     */
    public function escapePrecedingExclamationMark(bool $mightNotBeParsed): ?array
    {
        for ($sibling = $this->node->previousSibling; $sibling !== null && $sibling->nodeType === XML_TEXT_NODE; $sibling = $sibling->previousSibling) {
            $markdown = $sibling->textContent;
            if ($markdown === '') {
                continue;
            }

            if (\substr($markdown, -1) !== '!') {
                break;
            }

            $markdown                  = (string) \substr($markdown, 0, -1);
            [$backslashes, $isAtStart] = self::countBackslashesBefore($sibling, $markdown);

            $isAdded = $backslashes % 2 === 0;
            if ($isAdded) {
                $sibling->nodeValue = $markdown . ($mightNotBeParsed ? '&#33;' : '\\!');
                if ($this->node->parentNode !== null) {
                    self::forgetTextsIn($this->node->parentNode);
                }
            }

            if ($mightNotBeParsed) {
                return null;
            }

            return $isAtStart ? [$backslashes + (int) $isAdded, $isAdded] : null;
        }

        return null;
    }

    /**
     * @internal
     *
     * @return array{int, bool} How many backslashes end what was output for the earlier siblings, and whether nothing but
     *                          whitespace, which the parent might trim, was output before them
     */
    public function countPrecedingBackslashes(): array
    {
        return self::countBackslashesBefore($this->node, '');
    }

    /**
     * Only a whole run of backslashes says whether the last one is itself escaped, and it can span several siblings
     *
     * @return array{int, bool}
     */
    private static function countBackslashesBefore(\DOMNode $node, string $markdown): array
    {
        $backslashes = 0;
        $isCounting  = true;
        while (true) {
            if ($isCounting) {
                $trimmed      = \rtrim($markdown, '\\');
                $backslashes += \strlen($markdown) - \strlen($trimmed);
                $markdown     = $trimmed;
                $isCounting   = $markdown === '';
            }

            $isBlank = \trim($markdown) === '';
            $node    = $node->previousSibling;
            if (! $isBlank || $node === null || $node->nodeType !== XML_TEXT_NODE) {
                return [$backslashes, $isBlank && $node === null];
            }

            $markdown = $node->textContent;
        }
    }

    /**
     * @internal
     */
    public function hasAttributes(): bool
    {
        return $this->node->hasAttributes();
    }

    /**
     * @internal
     */
    public function appendElement(self $element): void
    {
        $this->node->appendChild($element->node);
    }

    /**
     * @internal
     */
    public function removeChildren(): void
    {
        while ($this->node->firstChild !== null) {
            $this->node->removeChild($this->node->firstChild);
        }
    }

    /**
     * Moves the children of the given element to the end of this one, and takes it out of the document
     *
     * @internal
     */
    public function absorb(self $element): void
    {
        while ($element->node->firstChild !== null) {
            $this->node->appendChild($element->node->firstChild);
        }

        $element->detach();
    }

    /**
     * Replaces any elements with the given names inside of this one with their contents, other than those in a block or code
     *
     * @internal
     *
     * @param string[] $tagNames
     */
    public function unwrapDescendants(array $tagNames): void
    {
        $child = $this->node->firstChild;
        while ($child !== null) {
            if (\in_array($child->nodeName, $tagNames, true)) {
                $next = $child->firstChild ?? $child->nextSibling;
                while ($child->firstChild !== null) {
                    $this->node->insertBefore($child->firstChild, $child);
                }

                (new self($child))->detach();
                $child = $next;
                continue;
            }

            if ($child->nodeName !== 'code' && ! RawHtml::isBlockTag($child->nodeName)) {
                (new self($child))->unwrapDescendants($tagNames);
            }

            $child = $child->nextSibling;
        }
    }

    public function hasChildren(): bool
    {
        return $this->node->hasChildNodes();
    }

    /**
     * @return ElementInterface[]
     */
    public function getChildren(): array
    {
        $ret              = [];
        $siblingPositions = new SiblingPositionCache();
        foreach ($this->node->childNodes as $node) {
            // PHPStan 1.x, which is what PHP 7.2 resolves to, has no generic type for
            // DOMNodeList and infers mixed here.
            /** @psalm-suppress RedundantCondition */
            \assert($node instanceof \DOMNode);
            $child                   = new self($node);
            $child->siblingPositions = $siblingPositions;
            $ret[]                   = $child;
        }

        return $ret;
    }

    /**
     * Numbers the items of a list with a `reversed` or `value` attribute as browsers do. This has to be done before any
     * of them are converted, as the others can't be looked at after that.
     *
     * @internal
     */
    public function numberListItems(): void
    {
        \assert($this->node instanceof \DOMElement);
        $isReversed = $this->node->hasAttribute('reversed');
        $hasNumbers = $isReversed;
        $items      = [];
        foreach ($this->node->childNodes as $child) {
            if (! $child instanceof \DOMElement || $child->nodeName !== 'li') {
                continue;
            }

            $items[]    = $child;
            $hasNumbers = $hasNumbers || $child->hasAttribute('value');
        }

        if (! $hasNumbers) {
            return;
        }

        $number  = self::parseInteger($this->node->getAttribute('start')) ?? ($isReversed ? \count($items) : 1);
        $numbers = [];
        foreach ($items as $item) {
            $number = self::parseInteger($item->getAttribute('value')) ?? $number;
            // Markdown has no marker for this, and numbering only some of the items would be misleading
            if ($number < 0 || $number > 999999999) {
                return;
            }

            $numbers[] = $number;
            $number   += $isReversed ? -1 : 1;
        }

        foreach ($items as $i => $item) {
            $item->setAttribute(self::LIST_NUMBER, (string) $numbers[$i]);
        }
    }

    /**
     * Browsers ignore anything after the digits, and any number which doesn't fit in 32 bits
     */
    private static function parseInteger(string $value): ?int
    {
        if (\preg_match('/^[ \t\n\f\r]*+([-+]?\d++)/', $value, $matches) !== 1) {
            return null;
        }

        // Casting too many digits to an integer would give 0
        $number = (float) $matches[1];

        return $number >= -2147483648 && $number <= 2147483647 ? (int) $number : null;
    }

    /**
     * Whether there's a block-level element anywhere inside of this one. It has to be marked for this to still be known
     * once those have been converted.
     *
     * @internal
     */
    public function containsBlock(): bool
    {
        return self::isMarkedAsAroundBlock($this->node) || self::hasBlockInside($this->node);
    }

    /**
     * @internal
     */
    public function markAsAroundBlock(bool $isAroundBlock): void
    {
        \assert($this->node instanceof \DOMElement);
        if ($isAroundBlock) {
            $this->node->setAttribute(self::AROUND_BLOCK, '');
        } else {
            $this->node->removeAttribute(self::AROUND_BLOCK);
        }
    }

    private static function isMarkedAsAroundBlock(\DOMNode $node): bool
    {
        return $node instanceof \DOMElement && $node->hasAttribute(self::AROUND_BLOCK);
    }

    private static function hasBlockInside(\DOMNode $node): bool
    {
        for ($child = $node->firstChild; $child !== null; $child = $child->nextSibling) {
            // None of the tags inside of code are output
            if ($child->nodeType === XML_ELEMENT_NODE && $child->nodeName !== 'code' && (RawHtml::isBlockTag($child->nodeName) || self::hasBlockInside($child))) {
                return true;
            }
        }

        return false;
    }

    public function getNext(): ?ElementInterface
    {
        if ($this->nextCached === null) {
            $nextNode = $this->getNextNode($this->node);
            if ($nextNode !== null) {
                $this->nextCached = new self($nextNode);
            }
        }

        return $this->nextCached;
    }

    private function getNextNode(\DOMNode $node, bool $checkChildren = true): ?\DOMNode
    {
        if ($checkChildren && $node->firstChild) {
            return $node->firstChild;
        }

        if ($node->nextSibling) {
            return $node->nextSibling;
        }

        if ($node->parentNode) {
            return $this->getNextNode($node->parentNode, false);
        }

        return null;
    }

    /**
     * @internal
     *
     * @param string[] $tagNames
     * @param string[] $withoutTagNames
     *
     * @return int How many levels up the outermost ancestor with one of the names is, out of those before any block,
     *             or 0 if there is none, or if one of them has any of the other names. Any marked as being around
     *             a block don't count.
     */
    public function getLevelsInside(array $tagNames, array $withoutTagNames = []): int
    {
        // Looked up by key, as this is done for each level, which there can be a couple of hundred of
        $tagNames        = \array_flip($tagNames);
        $withoutTagNames = \array_flip($withoutTagNames);

        $levels = 0;
        $level  = 0;
        for ($p = $this->node->parentNode; $p !== null; $p = $p->parentNode) {
            $name = $p->nodeName;
            if (isset(self::BLOCKS[$name]) || isset($withoutTagNames[$name])) {
                return isset(self::BLOCKS[$name]) ? $levels : 0;
            }

            $level++;
            if (isset($tagNames[$name]) && ! self::isMarkedAsAroundBlock($p)) {
                $levels = $level;
            }
        }

        return $levels;
    }

    /**
     * @param string[]|string $tagNames
     */
    public function isDescendantOf($tagNames): bool
    {
        if (! \is_array($tagNames)) {
            $tagNames = [$tagNames];
        }

        for ($p = $this->node->parentNode; $p !== null; $p = $p->parentNode) {
            if (\in_array($p->nodeName, $tagNames, true)) {
                return true;
            }
        }

        return false;
    }

    public function setFinalMarkdown(string $markdown): void
    {
        if ($this->node->ownerDocument === null) {
            throw new \RuntimeException('Unowned node');
        }

        if ($this->node->parentNode === null) {
            throw new \RuntimeException('Cannot setFinalMarkdown() on a node without a parent');
        }

        $markdownNode = $this->node->ownerDocument->createTextNode($markdown);
        $this->node->parentNode->insertBefore($markdownNode, $this->node);

        // Nothing inside of it can be looked at from here on
        self::forgetTextsIn($this->node);

        $this->detach();
    }

    /**
     * @internal
     */
    public function insertTextBefore(string $text): self
    {
        \assert($this->node->ownerDocument !== null && $this->node->parentNode !== null);
        $node = $this->node->ownerDocument->createTextNode($text);
        $this->node->parentNode->insertBefore($node, $this->node);

        return new self($node);
    }

    private function detach(): void
    {
        \assert($this->node->ownerDocument !== null);

        // Replacing or removing a child directly takes time proportional to how many siblings come before it,
        // on older versions of PHP, whereas the only child of a fragment is found straight away
        $fragment = $this->node->ownerDocument->createDocumentFragment();
        $fragment->appendChild($this->node);
        $fragment->removeChild($this->node);
    }

    public function getChildrenAsString(): string
    {
        // Canonicalizing anything less than a whole document takes time proportional to the size of the document
        // for each node output, so the node is put in a document of its own
        $document = new \DOMDocument();
        $document->appendChild($document->importNode($this->node, true));

        return self::canonicalize($document);
    }

    /**
     * @internal
     *
     * Returns the same as getChildrenAsString() for anything other than an element, and an element without its children
     */
    public function getWithoutChildrenAsString(): string
    {
        $document = new \DOMDocument();
        $document->appendChild($document->importNode($this->node, ! $this->node instanceof \DOMElement));

        return self::canonicalize($document);
    }

    /**
     * Custom converters can use this on what's around the element they're converting, which could still be marked
     */
    private static function canonicalize(\DOMDocument $document): string
    {
        $html     = $document->C14N();
        $isMarked = false;
        foreach ([self::AROUND_BLOCK, self::LIST_NUMBER] as $name) {
            if (\strpos($html, $name) === false) {
                continue;
            }

            $isMarked = true;
            foreach ((new \DOMXPath($document))->query('//*[@' . $name . ']') ?: [] as $element) {
                \assert($element instanceof \DOMElement);
                $element->removeAttribute($name);
            }
        }

        return $isMarked ? $document->C14N() : $html;
    }

    public function getSiblingPosition(): int
    {
        if ($this->node->parentNode === null) {
            return 0;
        }

        if ($this->siblingPositions === null) {
            $this->siblingPositions = new SiblingPositionCache();
        }

        // Siblings are converted in order, so only those since the last one asked about need counting
        $cache    = $this->siblingPositions;
        $own      = self::isWhitespaceNode($this->node) ? 0 : 1;
        $position = $own;
        $previous = $this->node->previousSibling;

        // Anything other than text is yet to be replaced by its Markdown, which could change whether it counts
        $isSettled = true;
        for ($sibling = $previous; $sibling !== null; $sibling = $sibling->previousSibling) {
            if ($sibling === $cache->anchor) {
                $position += $cache->position;
                break;
            }

            if ($sibling->nodeType !== XML_TEXT_NODE) {
                $isSettled = false;
            }

            if (! self::isWhitespaceNode($sibling)) {
                $position++;
            }
        }

        if ($isSettled && $previous !== null) {
            $cache->anchor   = $previous;
            $cache->position = $position - $own;
        }

        return $position;
    }

    private static function isWhitespaceNode(\DOMNode $node): bool
    {
        return $node->nodeName === '#text' && \trim($node->nodeValue ?? '') === '';
    }

    public function getListItemLevel(): int
    {
        $level  = 0;
        $parent = $this->getParent();

        while ($parent !== null && $parent->hasParent()) {
            if ($parent->getTagName() === 'li') {
                $level++;
            }

            $parent = $parent->getParent();
        }

        return $level;
    }

    public function getAttribute(string $name): string
    {
        if ($this->node instanceof \DOMElement) {
            return $this->node->getAttribute($name);
        }

        return '';
    }

    public function equals(ElementInterface $element): bool
    {
        if ($element instanceof self) {
            return $element->node === $this->node;
        }

        return false;
    }
}
