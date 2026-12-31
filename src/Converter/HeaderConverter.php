<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown\Converter;

use League\HTMLToMarkdown\Configuration;
use League\HTMLToMarkdown\ConfigurationAwareInterface;
use League\HTMLToMarkdown\ElementInterface;
use League\HTMLToMarkdown\LineStart;

class HeaderConverter implements ConverterInterface, ConfigurationAwareInterface
{
    public const STYLE_ATX    = 'atx';
    public const STYLE_SETEXT = 'setext';

    private const MAX_UNDERLINE_LENGTH = 80;

    /** @var Configuration */
    protected $config;

    public function setConfig(Configuration $config): void
    {
        $this->config = $config;
    }

    public function convert(ElementInterface $element): string
    {
        $level = (int) \substr($element->getTagName(), 1, 1);

        if (\trim($element->getValue()) === '') {
            return "\n";
        }

        if (self::isSetext($element, $this->config)) {
            return $this->createSetextHeader($level, $element->getValue(), $this->config->getOption(LineStart::IS_LEFT_AS_IT_IS) !== true);
        }

        return $this->createAtxHeader($level, $element->getValue());
    }

    /**
     * @return string[]
     */
    public function getSupportedTags(): array
    {
        return ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'];
    }

    /**
     * The heading which the element is in, without any other block in between
     *
     * @internal
     *
     * @param int $levels Set to how many levels up it is
     */
    public static function getHeadingAround(ElementInterface $element, int &$levels = 1): ?ElementInterface
    {
        $levels = 1;
        for ($block = $element->getParent(); $block !== null && ! $block->isBlock(); $block = $block->getParent()) {
            $levels++;
        }

        return $block !== null && \preg_match('/^h[1-6]\z/', $block->getTagName()) === 1 ? $block : null;
    }

    /**
     * Whether the heading is output with an underline rather than after a `#`
     *
     * @internal
     */
    public static function isSetext(ElementInterface $element, Configuration $config): bool
    {
        return \in_array($element->getTagName(), ['h1', 'h2'], true)
            && ! $element->isDescendantOf('blockquote')
            && ! self::isInsideLink($element)
            && $config->getOption('header_style', self::STYLE_SETEXT) === self::STYLE_SETEXT;
    }

    /**
     * The underline would be a part of the link's text, and the link itself be broken up by anything after that
     */
    private static function isInsideLink(ElementInterface $element): bool
    {
        for ($parent = $element->getParent(); $parent !== null; $parent = $parent->getParent()) {
            if ($parent->getTagName() === 'a' && $parent->getAttribute('href') !== '') {
                return true;
            }
        }

        return false;
    }

    private function createSetextHeader(int $level, string $content, bool $escapesLines): string
    {
        // Unlike after the `#` of an ATX heading, the content starts the line, where `1. ` or `- ` would start a list.
        // A list or other block inside the heading has to keep its own markers though, and a backslash would show
        // in an HTML block.
        if ($escapesLines) {
            $lines = \preg_split('/\r\n|\r|\n/', $content);
            \assert($lines !== false);

            foreach ($lines as $i => $line) {
                // A marker is still one after leading spaces
                $trimmed   = \ltrim($line, ' ');
                $lines[$i] = \str_repeat(' ', \strlen($line) - \strlen($trimmed)) . LineStart::escape($trimmed);
            }

            $content = \implode("\n", $lines);
        }

        // The content of nested headings includes their underlines, so without a limit each level would double the output
        $length    = \min(self::MAX_UNDERLINE_LENGTH, \function_exists('mb_strlen') ? \mb_strlen($content, 'utf-8') : \strlen($content));
        $underline = $level === 1 ? '=' : '-';

        return $content . "\n" . \str_repeat($underline, $length) . "\n\n";
    }

    private function createAtxHeader(int $level, string $content): string
    {
        $prefix = \str_repeat('#', $level) . ' ';

        // A run of `#` at the end would be taken as the heading's optional closing sequence and dropped
        $content = \preg_replace('~(?:^|(?<=[ \t]))(?=#++\s*+\z)~', '\\\\', $content);
        \assert(\is_string($content));

        return $prefix . $content . "\n\n";
    }
}
