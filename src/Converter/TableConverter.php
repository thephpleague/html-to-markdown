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

    /** @var int */
    private $rowIndex = 0;

    /** @var int */
    private $columnIndex = 0;

    /**
     * The index of the row after the last one that each column is taken up in by a cell with a rowspan
     *
     * @var array<int, int>
     */
    private $rowSpans = [];

    public function preConvert(ElementInterface $element): void
    {
        $tag = $element->getTagName();
        if ($tag === 'table') {
            $this->resetSpans();
        }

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
                // Any columns before the last one taken up from above which the row doesn't reach are filled in as well
                $lastSpannedColumn = $this->rowSpans === [] ? -1 : \max(\array_keys($this->rowSpans));
                $value            .= \str_repeat('|  ', \max($lastSpannedColumn + 1 - $this->columnIndex, 0));

                $this->rowIndex++;
                $this->columnIndex = 0;
                $rowIndex          = $this->rowIndex;
                $this->rowSpans    = \array_filter($this->rowSpans, static function (int $endRow) use ($rowIndex): bool {
                    return $endRow > $rowIndex;
                });

                $value .= "|\n";
                if ($this->columnAlignments !== null) {
                    $value .= '|' . \implode('|', $this->columnAlignments) . "|\n";

                    $this->columnAlignments = null;
                }

                return $value;
            case 'th':
            case 'td':
                // Columns taken up by cells with a rowspan in rows above get an empty cell, and so do the extra ones
                // of a colspan, so that the cells after them stay in their columns
                $skipped = $this->skipSpannedColumns();
                $colspan = \min(\max((int) $element->getAttribute('colspan'), 1), 1000);
                $rowspan = \min(\max((int) $element->getAttribute('rowspan'), 1), 65534);
                for ($i = 0; $i < $colspan; $i++) {
                    if ($rowspan > 1) {
                        $this->rowSpans[$this->columnIndex] = $this->rowIndex + $rowspan;
                    }

                    $this->columnIndex++;
                }

                if ($this->columnAlignments !== null) {
                    $align = $element->getAttribute('align');

                    for ($i = 0; $i < $colspan; $i++) {
                        $this->columnAlignments[] = self::$alignments[$align] ?? '---';
                    }
                }

                $value  = \str_replace("\n", ' ', $value);
                $escape = Coerce::toString($this->config->getOption('table_pipe_escape') ?? '\|');
                $value  = \preg_replace_callback('/(?<!\\\\)(\\\\*)\|/', static function (array $matches) use ($escape): string {
                    // Those in regular text have already been escaped with a backslash
                    return (string) \substr($matches[1], 0, \strlen($matches[1]) - \strlen($matches[1]) % 2) . $escape;
                }, $value);
                \assert($value !== null);

                return $skipped . '| ' . NoBreakSpaces::trim($value) . ' ' . \str_repeat('|  ', $colspan - 1);
            case 'thead':
            case 'tbody':
            case 'tfoot':
                // A rowspan doesn't reach past the end of its row group
                $this->resetSpans();

                return $value;
            case 'colgroup':
            case 'col':
                return $value;
            default:
                return '';
        }
    }

    private function skipSpannedColumns(): string
    {
        $cells = '';
        while (($this->rowSpans[$this->columnIndex] ?? 0) > $this->rowIndex) {
            $cells .= '|  ';
            $this->columnIndex++;
        }

        return $cells;
    }

    private function resetSpans(): void
    {
        $this->rowIndex    = 0;
        $this->columnIndex = 0;
        $this->rowSpans    = [];
    }

    /**
     * @return string[]
     */
    public function getSupportedTags(): array
    {
        return ['table', 'tr', 'th', 'td', 'thead', 'tbody', 'tfoot', 'colgroup', 'col', 'caption'];
    }
}
