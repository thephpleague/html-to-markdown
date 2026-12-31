<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown;

use League\HTMLToMarkdown\Converter\StrikethroughConverter;

/**
 * Keeps attribute values inside of the part of a Markdown link or image which they are output as.
 *
 * Each also has to stay inert as regular text, which is what it becomes if the link around it isn't recognized.
 *
 * @internal
 */
final class LinkSyntax
{
    /**
     * Parsers give up on a destination with parentheses nested any deeper than their limit
     */
    private const MAX_PARENTHESES_DEPTH = 3;

    /**
     * For a link title or the alternative text of an image
     */
    public static function escapeText(string $text, ?Configuration $config = null): string
    {
        $text = \str_replace(
            ['&', '\\', '"', '<', '>', '[', ']', '*', '_', '^'],
            ['&amp;', '&#92;', '&quot;', '&lt;', '&gt;', '&#91;', '&#93;', '&#42;', '&#95;', '&#94;'],
            $text
        );

        if ($config !== null && $config->getOption(StrikethroughConverter::IS_ENABLED) === true) {
            $text = \str_replace('~', '&#126;', $text);
        }

        return Backticks::escapeText($text);
    }

    public static function escapeDestination(string $url): string
    {
        $characters = self::hasBalancedParentheses($url) ? '' : '()';

        // A table could replace a `|` with anything, as set by `table_pipe_escape`
        $url = \preg_replace_callback('/[\x00-\x20\x7F|"<>\\\\`\[\]*' . $characters . ']/', static function (array $matches): string {
            return '%' . \strtoupper(\bin2hex($matches[0]));
        }, $url);
        \assert($url !== null);

        // Some parsers would leave this out at either end, which could make a relative URL an absolute one
        $url = \preg_replace_callback('/^[\p{Z}\x{85}\x{FEFF}]++|(?<![\p{Z}\x{85}\x{FEFF}])[\p{Z}\x{85}\x{FEFF}]++$/Du', static function (array $matches): string {
            return \rawurlencode($matches[0]);
        }, $url);
        \assert($url !== null);

        return $url;
    }

    /**
     * Keeps anything in an escaped destination which looks like an entity from being decoded, which could turn a relative
     * URL into a `javascript:` one. Autolinks don't support this, as only some parsers decode entities in those.
     *
     * Along with strikethrough, the same goes for anything which looks like its delimiters.
     */
    public static function escapeEntities(string $destination, ?Configuration $config = null): string
    {
        $destination = \preg_replace('/&(?=#?[A-Za-z0-9]++;)/', '&amp;', $destination);
        \assert($destination !== null);

        if ($config !== null && $config->getOption(StrikethroughConverter::IS_ENABLED) === true) {
            $destination = \str_replace('~~', '%7E%7E', $destination);
        }

        return $destination;
    }

    private static function hasBalancedParentheses(string $url): bool
    {
        $depth = 0;
        foreach (\str_split(\preg_replace('/[^()]/', '', $url) ?? $url) as $character) {
            $depth += $character === '(' ? 1 : ($character === ')' ? -1 : 0);
            if ($depth < 0 || $depth > self::MAX_PARENTHESES_DEPTH) {
                return false;
            }
        }

        return $depth === 0;
    }

    /**
     * Whether any square bracket is without its other half, with or without backslashes before them
     */
    public static function hasUnpairedBrackets(string $text): bool
    {
        $brackets = \preg_replace('/[^\[\]]++/', '', $text) ?? $text;
        $depth    = 0;
        for ($i = 0, $length = \strlen($brackets); $i < $length; $i++) {
            $depth += $brackets[$i] === '[' ? 1 : -1;
            if ($depth < 0) {
                return true;
            }
        }

        return $depth !== 0;
    }
}
