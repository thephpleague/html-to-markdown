<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown\Converter;

use League\HTMLToMarkdown\Coerce;
use League\HTMLToMarkdown\Configuration;
use League\HTMLToMarkdown\ConfigurationAwareInterface;
use League\HTMLToMarkdown\ElementInterface;
use League\HTMLToMarkdown\NoBreakSpaces;
use League\HTMLToMarkdown\PreConverterInterface;

class TableConverter implements ConverterInterface, PreConverterInterface, ConfigurationAwareInterface
{
    /** @var Configuration */
    protected $config;

    public function setConfig(Configuration $config): void
    {
        $this->config = $config;
    }

    /** @var array<string, string> */
    private static $alignments = [
        'left' => ':--',
        'right' => '--:',
        'center' => ':-:',
    ];

    /** @var array<int, string>|null */
    private $columnAlignments = [];

    /** @var string|null */
    private $caption = null;

    public function preConvert(ElementInterface $element): void
    {
        $tag = $element->getTagName();
        // Only table cells and caption are allowed to contain content.
        // Remove all text between other table elements.
        if ($tag === 'th' || $tag === 'td' || $tag === 'caption') {
            return;
        }

        foreach ($element->getChildren() as $child) {
            if ($child->isText()) {
                $child->setFinalMarkdown('');
            }
        }
    }

    public function convert(ElementInterface $element): string
    {
        $value = $element->getValue();

        switch ($element->getTagName()) {
            case 'table':
                $this->columnAlignments = [];
                if ($this->caption !== null && $this->caption !== '') {
                    $side = $this->config->getOption('table_caption_side');
                    // Kept apart from the rows, since it can contain a block of HTML which would take them in
                    if ($side === 'top') {
                        $value = $this->caption . "\n\n" . $value;
                    } elseif ($side === 'bottom') {
                        $value .= "\n" . $this->caption . "\n";
                    }

                    $this->caption = null;
                }

                return $value . "\n";
            case 'caption':
                // A leading no-break space is kept, as whatever follows it wasn't escaped as being at the start of the line
                $this->caption = \ltrim(NoBreakSpaces::rtrim($value));

                return '';
            case 'tr':
                $value .= "|\n";
                if ($this->columnAlignments !== null) {
                    $value .= '|' . \implode('|', $this->columnAlignments) . "|\n";

                    $this->columnAlignments = null;
                }

                return $value;
            case 'th':
            case 'td':
                if ($this->columnAlignments !== null) {
                    $this->columnAlignments[] = self::$alignments[$this->getAlignment($element)] ?? '---';
                }

                $value  = \str_replace("\n", ' ', $value);
                $escape = Coerce::toString($this->config->getOption('table_pipe_escape') ?? '\|');
                // Without anything in its place, what's around the pipe would be joined, such as two backticks into a longer run
                $escape = $escape === '' ? ' ' : $escape;
                $value  = \preg_replace_callback('/(?<!\\\\)(\\\\*)\|/', static function (array $matches) use ($escape): string {
                    // Those in regular text have already been escaped with a backslash
                    return (string) \substr($matches[1], 0, \strlen($matches[1]) - \strlen($matches[1]) % 2) . $escape;
                }, $value);
                \assert($value !== null);

                return '| ' . NoBreakSpaces::trim($value) . ' ';
            case 'thead':
            case 'tbody':
            case 'tfoot':
            case 'colgroup':
            case 'col':
                return $value;
            default:
                return '';
        }
    }

    private function getAlignment(ElementInterface $element): string
    {
        // The last declaration with an alignment Markdown has wins, and wins over the attribute. Others are ignored, and so is the priority of `!important`.
        if (\preg_match_all('/(?:^|;)\s*text-align\s*:\s*(left|right|center)\s*(?:!\s*important\s*)?(?=;|$)/i', $element->getAttribute('style'), $matches) > 0) {
            return \strtolower((string) \end($matches[1]));
        }

        return \strtolower(\trim($element->getAttribute('align')));
    }

    /**
     * Replaces what is kept between the parts of a table, so none of it ends up in another table or document
     *
     * @internal
     *
     * @param array{array<int, string>|null, string|null} $state
     *
     * @return array{array<int, string>|null, string|null} The previous state
     */
    public function swapState(array $state = [[], null]): array
    {
        $previous = [$this->columnAlignments, $this->caption];

        [$this->columnAlignments, $this->caption] = $state;

        return $previous;
    }

    /**
     * @return string[]
     */
    public function getSupportedTags(): array
    {
        return ['table', 'tr', 'th', 'td', 'thead', 'tbody', 'tfoot', 'colgroup', 'col', 'caption'];
    }
}
