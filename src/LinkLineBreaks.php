<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown;

/**
 * Moves line breaks at the start or end of links out of them, as they'd be trimmed along with the whitespace there
 *
 * @internal
 */
final class LinkLineBreaks
{
    /**
     * This has to be done before anything is converted, as what's around a break depends on it
     *
     * @param string[] $tagsToRemove
     */
    public static function moveOutOfLinks(\DOMDocument $document, array $tagsToRemove): void
    {
        if (\array_intersect(['a', 'br'], $tagsToRemove) !== []) {
            return;
        }

        foreach ((new \DOMXPath($document))->query('//a[@href != "" and br and not(ancestor::pre or ancestor::code)]') ?: [] as $link) {
            \assert($link instanceof \DOMElement);

            // With nothing else in the link, this takes all of them
            $lineBreak = self::takeFromEdge($link, true);
            if ($lineBreak !== null) {
                [, $next] = self::findNeighbor($link, true, $tagsToRemove);
                // After any comments, as one at the start of a line would start an HTML block
                if ($next !== null && $next->parentNode !== null) {
                    $next->parentNode->insertBefore($lineBreak, $next);
                }
            }

            $lineBreak = self::takeFromEdge($link, false);
            if ($lineBreak === null) {
                continue;
            }

            [$node, $previous] = self::findNeighbor($link, false, $tagsToRemove);
            if ($previous !== null && $node->parentNode !== null) {
                $node->parentNode->insertBefore($lineBreak, $node);
            }
        }
    }

    /**
     * Removes all line breaks at one end of the link along with the whitespace around them, and returns one of them, as
     * more than one in a row would end the paragraph
     */
    private static function takeFromEdge(\DOMElement $link, bool $isEnd): ?\DOMNode
    {
        $lineBreak = null;
        $nodes     = [];
        for ($node = $isEnd ? $link->lastChild : $link->firstChild; $node !== null; $node = $isEnd ? $node->previousSibling : $node->nextSibling) {
            if ($node->nodeName === 'br') {
                $lineBreak = $node;
            } elseif ($node->nodeType === XML_COMMENT_NODE) {
                continue;
            } elseif (! self::isWhitespace($node)) {
                break;
            }

            $nodes[] = $node;
        }

        if ($lineBreak === null) {
            return null;
        }

        // Removing a child directly takes time proportional to how many siblings come before it, on older versions of PHP
        \assert($link->ownerDocument !== null);
        $fragment = $link->ownerDocument->createDocumentFragment();
        foreach ($nodes as $node) {
            $fragment->appendChild($node);
        }

        return $fragment->removeChild($lineBreak);
    }

    /**
     * Finds what a line break at one end of the link would separate it from, which can be outside of the inline tags around
     * it. There's nothing at the edge of a block, or next to a block or another line break, where it would do nothing.
     *
     * @param string[] $tagsToRemove
     *
     * @return array{\DOMNode, \DOMNode|null} The outermost of those tags or the link itself, and what's next to that
     */
    private static function findNeighbor(\DOMElement $link, bool $isAfter, array $tagsToRemove): array
    {
        for ($node = $link; $node !== null; $node = $node->parentNode) {
            if (RawHtml::isBlockTag($node->nodeName) || \in_array($node->nodeName, $tagsToRemove, true)) {
                break;
            }

            $sibling = $node;
            do {
                $sibling = $isAfter ? $sibling->nextSibling : $sibling->previousSibling;
            } while ($sibling !== null && self::isInvisible($sibling, $tagsToRemove));

            if ($sibling !== null) {
                // Tags with nothing but line breaks in them count as one as well
                $isLineBreak = self::isInvisible($sibling, \array_merge($tagsToRemove, ['br']));

                return [$node, $isLineBreak || RawHtml::isBlockTag($sibling->nodeName) ? null : $sibling];
            }
        }

        return [$link, null];
    }

    /**
     * @param string[] $tagsToRemove
     */
    private static function isInvisible(\DOMNode $node, array $tagsToRemove): bool
    {
        if ($node->nodeType === XML_COMMENT_NODE || self::isWhitespace($node) || \in_array($node->nodeName, $tagsToRemove, true)) {
            return true;
        }

        if ($node->nodeName === 'code') {
            return ! $node->hasChildNodes();
        }

        if (! \in_array($node->nodeName, ['b', 'del', 'em', 'i', 's', 'span', 'strong', 'u'], true)) {
            return false;
        }

        for ($child = $node->firstChild; $child !== null; $child = $child->nextSibling) {
            if (! self::isInvisible($child, $tagsToRemove)) {
                return false;
            }
        }

        return true;
    }

    private static function isWhitespace(\DOMNode $node): bool
    {
        return $node->nodeType === XML_TEXT_NODE && \trim($node->nodeValue ?? '') === '';
    }
}
