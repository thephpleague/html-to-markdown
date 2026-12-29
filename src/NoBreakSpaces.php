<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown;

/**
 * Spaces which keep the text either side of them on the same line, such as `&nbsp;`
 *
 * @internal
 */
final class NoBreakSpaces
{
    public const CHARACTERS = '\x{00A0}\x{2007}\x{202F}';

    /**
     * Like trim(), but also removes these, along with any other Unicode whitespace
     */
    public static function trim(string $markdown): string
    {
        // The lookbehind keeps the trailing whitespace from being tried at every position within a long run of it
        $markdown = \preg_replace('~^\s++|(?<!\s)\s++\z~u', '', $markdown);
        \assert(\is_string($markdown));

        return $markdown;
    }

    /**
     * Like rtrim(), but also removes these, along with any other Unicode whitespace
     */
    public static function rtrim(string $markdown): string
    {
        // Looking for the end from the start would try every run of whitespace on the way, which is slow for nested
        // elements, as the contents of each one get trimmed again by those around it
        $end = \strlen($markdown);
        while ($end > 0) {
            $start = \max(0, $end - 256);
            while ($start > 0 && (\ord($markdown[$start]) & 0xC0) === 0x80) {
                $start--;
            }

            $trimmed = \preg_replace('~(?<!\s)\s++\z~u', '', (string) \substr($markdown, $start, $end - $start));
            \assert(\is_string($trimmed));

            $end = $start + \strlen($trimmed);
            if ($trimmed !== '') {
                break;
            }
        }

        return (string) \substr($markdown, 0, $end);
    }
}
