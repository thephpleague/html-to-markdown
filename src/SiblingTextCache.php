<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown;

/** @internal */
final class SiblingTextCache
{
    private const MINIMUM_RUN = 100;

    /** @var \SplObjectStorage<\DOMNode, string>|null */
    private $endings;

    public function __construct()
    {
        $this->endings = new \SplObjectStorage();
    }

    public function lastCharacterBefore(\DOMNode $node): ?string
    {
        if ($this->endings === null) {
            return null;
        }

        $empty = [];
        $last  = '';
        for ($sibling = $node->previousSibling; $sibling !== null; $sibling = $sibling->previousSibling) {
            if (isset($this->endings[$sibling])) {
                $last = $this->endings[$sibling];
                break;
            }

            if ($sibling->nodeType === XML_TEXT_NODE && $sibling->textContent !== '') {
                $last = (string) \substr($sibling->textContent, -1);
                break;
            }

            $empty[] = $sibling;
        }

        if (\count($empty) >= self::MINIMUM_RUN) {
            if ($sibling !== null) {
                // The empty siblings depend on this node until a converter changes it.
                $this->endings[$sibling] = $last;
            }

            foreach ($empty as $sibling) {
                $this->endings[$sibling] = $last;
            }
        }

        return $last;
    }

    public function forgetIfChanged(\DOMNode $node): void
    {
        if (isset($this->endings[$node])) {
            $this->endings = new \SplObjectStorage();
        }
    }

    public function close(): void
    {
        $this->endings = null;
    }
}
