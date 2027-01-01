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
    private const MIN_FILLERS      = 100000;
    private const FILLERS_PER_CELL = 10;
    private const FULL_WIDTH       = 100;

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

    /**
     * How many more rows each column is taken up in by a cell with a rowspan, including the current one
     *
     * @var array<int, int>
     */
    private $rowSpans = [];

    /** @var int */
    private $columnIndex = 0;

    /**
     * The most columns in any row so far
     *
     * @var int
     */
    private $columnCount = 0;

    /**
     * How many more empty cells can be added to the document for spans, which could otherwise make a small one huge.
     * Without any left, the cells after a span move over.
     *
     * @var int
     */
    private $fillersLeft = self::MIN_FILLERS;

    public function preConvert(ElementInterface $element): void
    {
        $tag = $element->getTagName();
        if ($tag === 'thead' || $tag === 'tbody' || $tag === 'tfoot') {
            // No cell reaches into another row group
            $this->rowSpans = [];
        } elseif ($tag === 'table' && ! $element->isDescendantOf('table')) {
            // Rows outside of a table could have left some behind. One inside of another starts with its own state.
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
                $this->resetSpans();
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
                if ($this->rowSpans !== []) {
                    $value .= $this->fillColumns(\max(\array_keys($this->rowSpans)) + 1 - $this->columnIndex);
                }

                foreach ($this->rowSpans as $column => $rows) {
                    if ($rows > 1) {
                        $this->rowSpans[$column] = $rows - 1;
                    } else {
                        unset($this->rowSpans[$column]);
                    }
                }

                $this->columnCount = \max($this->columnCount, $this->columnIndex);
                $this->columnIndex = 0;

                $value .= "|\n";
                if ($this->columnAlignments !== null) {
                    $value .= '|' . \implode('|', $this->columnAlignments) . "|\n";

                    $this->columnAlignments = null;
                }

                return $value;
            case 'th':
            case 'td':
                [$before, $after] = $this->fillSpans($element);

                $value  = \str_replace("\n", ' ', $value);
                $escape = Coerce::toString($this->config->getOption('table_pipe_escape') ?? '\|');
                // Without anything in its place, what's around the pipe would be joined, such as two backticks into a longer run
                $escape = $escape === '' ? ' ' : $escape;
                $value  = \preg_replace_callback('/(?<!\\\\)(\\\\*)\|/', static function (array $matches) use ($escape): string {
                    // Those in regular text have already been escaped with a backslash
                    return (string) \substr($matches[1], 0, \strlen($matches[1]) - \strlen($matches[1]) % 2) . $escape;
                }, $value);
                \assert($value !== null);

                return $before . '| ' . $this->trimCell($value) . ' ' . $after;
            case 'thead':
            case 'tbody':
            case 'tfoot':
                $this->rowSpans = [];

                return $value;
            case 'colgroup':
            case 'col':
                return $value;
            default:
                return '';
        }
    }

    /**
     * Also removes line breaks kept as HTML, which have nothing to separate there
     */
    private function trimCell(string $value): string
    {
        if (! $this->config->getOption('table_preserve_line_breaks')) {
            return NoBreakSpaces::trim($value);
        }

        // They're replaced by as many spaces rather than matched, as a long run of them would run out of the limit
        $spaced  = \str_replace('<br>', '    ', $value);
        $trimmed = NoBreakSpaces::trim($spaced);

        return $trimmed === '' ? '' : (string) \substr($value, (int) \strpos($spaced, $trimmed), \strlen($trimmed));
    }

    /**
     * Returns the empty cells to put before and after a cell, so that those after it are in the right columns
     *
     * @return array{string, string}
     */
    private function fillSpans(ElementInterface $element): array
    {
        $taken = 0;
        while (isset($this->rowSpans[$this->columnIndex + $taken])) {
            $taken++;
        }

        $before = $this->fillColumns($taken);

        $column    = $this->columnIndex++;
        $alignment = '---';
        if ($this->columnAlignments !== null) {
            $alignment                = self::$alignments[$this->getAlignment($element)] ?? '---';
            $this->columnAlignments[] = $alignment;
        }

        $this->fillersLeft += self::FILLERS_PER_CELL;

        // Often larger than the table, to make a cell as wide as the rest of it. How wide that is isn't known in the first row.
        $colspan = self::getSpan($element, 'colspan');
        if ($this->columnCount > 0) {
            $colspan = \min($colspan, $this->columnCount - $column);
        } elseif ($colspan >= self::FULL_WIDTH) {
            $colspan = 1;
        }

        $after = $this->fillColumns($colspan - 1, $alignment);

        $rowspan = self::getSpan($element, 'rowspan');
        for (; $rowspan > 1 && $column < $this->columnIndex; $column++) {
            $this->rowSpans[$column] = \max($rowspan, $this->rowSpans[$column] ?? 0);
        }

        return [$before, $after];
    }

    private function fillColumns(int $count, string $alignment = '---'): string
    {
        if ($count <= 0) {
            return '';
        }

        if ($count > $this->fillersLeft) {
            // Stopping for good keeps the rest of the rows consistent, and leaves no spans to go through for each of them
            $this->fillersLeft = \PHP_INT_MIN;
            $this->rowSpans    = [];

            return '';
        }

        $this->fillersLeft -= $count;
        $this->columnIndex += $count;
        for ($i = 0; $this->columnAlignments !== null && $i < $count; $i++) {
            $this->columnAlignments[] = $alignment;
        }

        return \str_repeat('|  ', $count);
    }

    private static function getSpan(ElementInterface $element, string $attribute): int
    {
        // Unlike a cast, this doesn't take 1e3 for 1000
        $span = \preg_match('/^\s*\+?(\d+)/', $element->getAttribute($attribute), $matches) === 1 ? (int) $matches[1] : 1;
        if ($span > 0) {
            return $span;
        }

        // Only a rowspan can be 0, for all of the rows left in its group
        return $attribute === 'rowspan' ? \PHP_INT_MAX : 1;
    }

    private function resetSpans(): void
    {
        $this->rowSpans    = [];
        $this->columnIndex = 0;
        $this->columnCount = 0;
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
     * Without a state, this starts a new document. One without its last element keeps the number of cells which can still be added.
     *
     * @param array{0: array<int, string>|null, 1: string|null, 2?: array<int, int>, 3?: int, 4?: int, 5?: int} $state
     *
     * @return array{array<int, string>|null, string|null, array<int, int>, int, int, int} The previous state
     */
    public function swapState(array $state = [[], null, [], 0, 0, self::MIN_FILLERS]): array
    {
        $previous = [$this->columnAlignments, $this->caption, $this->rowSpans, $this->columnIndex, $this->columnCount, $this->fillersLeft];

        [$this->columnAlignments, $this->caption, $this->rowSpans, $this->columnIndex, $this->columnCount, $this->fillersLeft] = $state + [2 => [], 3 => 0, 4 => 0, 5 => $this->fillersLeft];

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
