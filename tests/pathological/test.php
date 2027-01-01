#!/usr/bin/env php
<?php

declare(strict_types=1);

use Symfony\Component\Process\Exception\ProcessSignaledException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

require_once __DIR__ . '/../../vendor/autoload.php';

// Each size should be at least 4x the one before it, as smaller steps leave too little room
// between the linear time allowed and the quadratic time this is meant to catch
$cases = [
    'Slashes in the URL of a link' => [
        'sizes' => [40000, 160000, 640000],
        'input' => static function (int $n): string {
            $url = 'https://example.com' . str_repeat('/a', $n);

            return '<p><a href="' . $url . '">' . $url . '</a></p>';
        },
    ],
    'Exclamation marks before links inside of raw HTML' => [
        'sizes' => [5000, 20000, 80000],
        'input' => static function (int $n): string {
            return '<div>' . str_repeat('\\<i></i>!<a href="https://example.com/">https://example.com/</a>', $n) . '</div>';
        },
    ],
    'Backslashes before a code span' => [
        // The comments keep each backslash in a text node of its own
        'sizes' => [10000, 40000, 160000],
        'input' => static function (int $n): string {
            return '<p>' . str_repeat('\\<!---->', $n) . '<code>x</code></p>';
        },
    ],
    'Large sibling before a list item' => [
        // The sibling has to be much larger than the number of elements after it
        'sizes' => [5000, 20000, 80000],
        'input' => static function (int $n): string {
            return '<ul>' . str_repeat('x', 20 * $n) . '<li>' . str_repeat('<p>a</p>', $n) . '</li></ul>';
        },
    ],
    'Tags at the start of lines' => [
        'sizes' => [5000, 20000, 80000],
        'input' => static function (int $n): string {
            return '<p>' . str_repeat('<br><label>a</label><b></b>', $n) . '<code>x</code></p>';
        },
    ],
    'Kept blocks before other content' => [
        'sizes' => [5000, 20000, 80000],
        'input' => static function (int $n): string {
            return str_repeat('<div>a</div> <!-- b --><x-y>c</x-y>', $n) . '<div>' . str_repeat('<div>d</div>e', $n) . '</div><code>f</code>';
        },
    ],
    'Blocks in the text of a link' => [
        'sizes' => [5000, 20000, 80000],
        'input' => static function (int $n): string {
            return '<a href="u">' . str_repeat('<h1>a</h1><p>b</p>- c<br><br>', $n) . '</a>';
        },
    ],
    'Line breaks at the edges of links' => [
        'sizes' => [1000, 4000, 16000],
        'input' => static function (int $n): string {
            return '<b>' . str_repeat('<a href="u"><br>a<br></a> <a href="u"><br></a><i><br></i>', $n) . '<a href="u">' . str_repeat('<br> ', $n) . 'a' . str_repeat(' <br>', $n) . '</a></b>';
        },
    ],
    'Empty tags around links with line breaks' => [
        'sizes' => [1000, 4000, 16000],
        'input' => static function (int $n): string {
            $empty = str_repeat('<b><i> </i></b><!-- a -->', $n);

            return '<p>' . str_repeat('<span>', 50) . $empty . str_repeat('<a href="u"><br>a<br></a>', $n) . $empty . str_repeat('</span>', 50) . '</p>';
        },
    ],
    'Tables inside of nested tables' => [
        'extension' => 'table',
        'sizes' => [1000, 4000, 16000],
        'input' => static function (int $n): string {
            return str_repeat('<table>', 150) . str_repeat('<table><span></span></table>', $n);
        },
    ],
    'Preserved line breaks in a table cell' => [
        'options' => ['table_preserve_line_breaks' => true],
        'extension' => 'table',
        'sizes' => [5000, 20000, 80000],
        'input' => static function (int $n): string {
            return '<table><tr><td>' . str_repeat('<br>', $n) . str_repeat('a<br> <b><br></b><h1>b<br></h1>', $n) . str_repeat('<br>', $n) . '</td></tr></table>';
        },
    ],
    'Misplaced table cells' => [
        'extension' => 'table',
        'sizes' => [5000, 20000, 80000],
        'input' => static function (int $n): string {
            return str_repeat('<td>a</td><th>b</th>', $n);
        },
    ],
    'Table cells with a rowspan above empty rows' => [
        'extension' => 'table',
        'sizes' => [2000, 8000, 32000],
        'input' => static function (int $n): string {
            return '<table><tr>' . str_repeat('<td rowspan="65534">a</td>', $n) . '</tr>' . str_repeat('<tr></tr>', $n) . '</table>';
        },
    ],
    'Table cells with a rowspan and colspan' => [
        'extension' => 'table',
        'sizes' => [2000, 8000, 32000],
        'input' => static function (int $n): string {
            return '<table>' . str_repeat('<tr><td rowspan="0" colspan="1000">a</td><td colspan="9" rowspan="0">b</td></tr>', $n) . '</table>';
        },
    ],
    'Comments before the root element' => [
        'sizes' => [5000, 20000, 80000],
        'input' => static function (int $n): string {
            return str_repeat('<!--x-->', $n) . '<p>a</p>';
        },
        'expected' => static function (int $n): string {
            return 'a';
        },
    ],
    'Processing instructions' => [
        'sizes' => [5000, 20000, 80000],
        'input' => static function (int $n): string {
            return '<p>' . str_repeat('<?pi x?>', $n) . '</p>';
        },
    ],
    'Processing instructions around the root element' => [
        'sizes' => [5000, 20000, 80000],
        'input' => static function (int $n): string {
            return str_repeat('<?pi x?>', $n) . '<html><body><p>a</p></body></html>' . str_repeat('<?pi x?>', $n);
        },
        'expected' => static function (int $n): string {
            return 'a';
        },
    ],
    'Repeated root elements' => [
        'sizes' => [5000, 20000, 80000],
        'input' => static function (int $n): string {
            return str_repeat('<html><body><p>a</p></body></html>', $n);
        },
        'expected' => static function (int $n): string {
            return str_repeat("a\n\n", $n);
        },
    ],
    'Repeated bodies' => [
        'sizes' => [5000, 20000, 80000],
        'input' => static function (int $n): string {
            return '<html>' . str_repeat('<body><p>a</p></body>', $n) . '</html>';
        },
        'expected' => static function (int $n): string {
            return str_repeat("a\n\n", $n);
        },
    ],
    'Tildes in text' => [
        'sizes' => [10000, 40000, 160000],
        'input' => static function (int $n): string {
            return '<p>' . str_repeat('~<!---->', $n) . str_repeat('~', $n) . 'a' . str_repeat('- ', $n) . '</p>';
        },
    ],
    'Code after tildes and emphasis' => [
        'sizes' => [2500, 10000, 40000],
        'input' => static function (int $n): string {
            return '<p>~a <b>b</b> ' . str_repeat('<a href="u_~"><code>``</code></a>~<code>~*</code> ', $n) . '</p>';
        },
    ],
    'Paragraphs with tildes inside of nested tags' => [
        'options' => ['strip_tags' => true],
        'sizes' => [2500, 10000, 40000],
        'input' => static function (int $n): string {
            return str_repeat('<section>', 200) . str_repeat('<b></b><p>~a <i>b</i></p>', $n) . str_repeat('</section>', 200);
        },
    ],
    'Underscores and URLs in text' => [
        'sizes' => [5000, 20000, 80000],
        'input' => static function (int $n): string {
            return '<p>' . str_repeat('a_<!---->', $n) . '</p><p>_' . str_repeat('www.', $n) . '</p>';
        },
    ],
    'Brackets in the text of a link' => [
        'sizes' => [5000, 20000, 80000],
        'input' => static function (int $n): string {
            return '<p><a href="u">' . str_repeat('[a](b)![<b>]</b>', $n) . str_repeat('[', $n) . '</a></p>';
        },
    ],
    'Unpaired brackets and code in links' => [
        'sizes' => [5000, 20000, 80000],
        'input' => static function (int $n): string {
            return '<p><a href="u">' . str_repeat('[', $n) . str_repeat('<b>]</b><code>[</code><i>[1]</i>', $n) . '<code>' . str_repeat('[]', $n) . '</code></a></p>';
        },
    ],
    'Links after a URL' => [
        'sizes' => [2500, 10000, 40000],
        'input' => static function (int $n): string {
            return '<p>https://a.b/' . str_repeat('<a href="c_d">e</a>', $n) . '</p>';
        },
    ],
    'List items after an empty one and a tilde' => [
        'sizes' => [2500, 10000, 40000],
        'input' => static function (int $n): string {
            return '<ol><li></li><li>~a</li>' . str_repeat('<li><code>~</code><p>b</p></li>', $n) . '</ol>';
        },
    ],
    'Contents of stripped tags' => [
        'options' => ['strip_tags' => true],
        'sizes' => [5000, 20000, 80000],
        'input' => static function (int $n): string {
            return '<div>' . str_repeat('<style><</style>', $n) . '</div>';
        },
        'expected' => static function (int $n): string {
            return str_repeat('&lt;', $n);
        },
    ],
    'Line separators in a style' => [
        'sizes' => [10000, 40000, 160000],
        'input' => static function (int $n): string {
            return '<p>a <style>' . str_repeat("\u{2028}", $n) . '</style></p>';
        },
    ],
    'Runs of emphasis broken up by removed ones' => [
        'options' => ['remove_nodes' => 'b'],
        'sizes' => [5000, 20000, 80000],
        'input' => static function (int $n): string {
            return '<p>' . str_repeat('<strong>a</strong><b>b</b><strong></strong>', $n) . '</p>';
        },
    ],
    'Code in emphasis removed from a run' => [
        'options' => ['remove_nodes' => 'b'],
        'sizes' => [5000, 20000, 80000],
        'input' => static function (int $n): string {
            return '<p>' . str_repeat('<strong>a</strong><b><code>x</code></b>', $n) . '</p>';
        },
    ],
    'Whitespace in a preserved comment' => [
        'options' => ['preserve_comments' => true],
        'sizes' => [100000, 400000, 1600000],
        'input' => static function (int $n): string {
            return '<p>a<!--' . str_repeat(' ', $n) . 'x--></p>';
        },
    ],
    'Backslashes before a pipe in a table cell, without the PCRE JIT' => [
        // Without the pipe, PCRE gives up on the cell straight away
        'extension' => 'table',
        'ini' => ['pcre.jit' => '0'],
        'sizes' => [10000, 40000, 160000],
        'input' => static function (int $n): string {
            return '<table><tr><td>' . str_repeat('\\', $n) . 'x|</td></tr></table>';
        },
    ],
    'Breaks in emphasis' => [
        'sizes' => [5000, 20000, 80000],
        'input' => static function (int $n): string {
            return '<p><b>' . str_repeat('a<br><br>', $n) . 'b</b></p>';
        },
        'expected' => static function (int $n): string {
            return '**' . str_repeat('a<br><br>', $n) . 'b**';
        },
    ],
    'Breaks in a heading' => [
        'sizes' => [5000, 20000, 80000],
        'input' => static function (int $n): string {
            return '<h3>' . str_repeat('<br>', $n) . 'b</h3>';
        },
        'expected' => static function (int $n): string {
            return '### ' . str_repeat('<br>', $n) . 'b';
        },
    ],
    'Breaks in emphasis, each inside of a stripped tag' => [
        'options' => ['strip_tags' => true],
        'sizes' => [5000, 20000, 80000],
        'input' => static function (int $n): string {
            return '<p><b>a' . str_repeat('<span><br><br></span>', $n) . 'b</b></p>';
        },
    ],
    'Breaks in emphasis, each inside of a removed node' => [
        'options' => ['remove_nodes' => 'span'],
        'sizes' => [5000, 20000, 80000],
        'input' => static function (int $n): string {
            return '<p><b>' . str_repeat('x', 20 * $n) . str_repeat('<span><br></span>', $n) . '</b></p>';
        },
    ],
    'Breaks in emphasis after empty siblings at every level' => [
        'options' => ['strip_tags' => true],
        'sizes' => [200, 800, 3200],
        'input' => static function (int $n): string {
            $levels = str_repeat(str_repeat('<span></span>', 99) . '<span>', 200);

            return str_repeat('<p><b>' . $levels . '<br><br>a' . str_repeat('</span>', 200) . '</b></p>', (int) ($n / 200));
        },
    ],
    'Exclamation marks before links, each inside of a removed node' => [
        'options' => ['strip_tags' => true, 'remove_nodes' => 'span'],
        'sizes' => [5000, 20000, 80000],
        'input' => static function (int $n): string {
            return '<p>' . str_repeat('<span>!<a href="u">x</a></span>', $n) . '</p>';
        },
    ],
    'Exclamation marks before links, each at the start of a stripped tag after whitespace' => [
        'options' => ['strip_tags' => true],
        'sizes' => [2500, 10000, 40000],
        'input' => static function (int $n): string {
            return '<div>' . str_repeat('<i> </i><span>!<a href="u">x</a></span>', $n) . '</div>';
        },
    ],
    'Removed code spans' => [
        'options' => ['remove_nodes' => 'b'],
        'sizes' => [2500, 10000, 40000],
        'input' => static function (int $n): string {
            return '<p>' . str_repeat('<b><code>x</code></b>', $n) . '</p>';
        },
    ],
    'Comments in captions' => [
        'extension' => 'table',
        'options' => ['preserve_comments' => true],
        'sizes' => [2500, 10000, 40000],
        'input' => static function (int $n): string {
            return '<table>' . str_repeat('<caption><!--x--></caption>', $n) . '<tr><td>a</td></tr></table>';
        },
    ],
    'Empty paragraphs at every level of stripped tags' => [
        'options' => ['strip_tags' => true],
        'sizes' => [6, 24, 96],
        'input' => static function (int $n): string {
            return str_repeat(str_repeat('<p></p>', $n) . '<section>', 200) . str_repeat('</section>', 200);
        },
    ],
    'Empty lists at every level' => [
        'sizes' => [6, 24, 96],
        'input' => static function (int $n): string {
            return str_repeat(str_repeat('<ul><p></p></ul>', $n) . '<div>', 200) . str_repeat('</div>', 200);
        },
    ],
    'Empty lists at every level of a list item' => [
        'sizes' => [6, 24, 96],
        'input' => static function (int $n): string {
            return '<ul><li>' . str_repeat(str_repeat('<ul><p></p></ul>', $n) . '<div>', 200) . str_repeat('</div>', 200) . '</li></ul>';
        },
    ],
    'Empty lists after a large sibling in a list item' => [
        'sizes' => [5000, 20000, 80000],
        'input' => static function (int $n): string {
            return '<ul><li><b>' . str_repeat('<br>', 4 * $n) . '</b><div>' . str_repeat('<ul><p></p></ul>', $n) . '</div></li></ul>';
        },
    ],
    'Whitespace between list items' => [
        'sizes' => [2500, 10000, 40000],
        'input' => static function (int $n): string {
            return '<ol><li>a</li>' . str_repeat(' <!---->', $n) . str_repeat('<li></li> <!---->', $n) . '</ol>';
        },
    ],
    'Breaks at the end of emphasis, without the PCRE JIT' => [
        // A pattern which takes a step for each break runs out of the backtrack limit at the largest size
        'ini' => ['pcre.jit' => '0'],
        'sizes' => [25000, 100000, 400000],
        'input' => static function (int $n): string {
            return '<p><b>a' . str_repeat('<br> ', $n) . '</b></p>';
        },
        'expected' => static function (int $n): string {
            return '**a**';
        },
    ],
    'Long text in nested deletions' => [
        'extension' => 'strikethrough',
        'sizes' => [2500, 10000, 40000],
        'input' => static function (int $n): string {
            return '<p>' . str_repeat('<del>', 200) . str_repeat('a<!---->', $n) . str_repeat('</del>', 200) . '</p>';
        },
        'expected' => static function (int $n): string {
            return '~~' . str_repeat('a', $n) . '~~';
        },
    ],
    'Underscores in one long URL' => [
        'sizes' => [40000, 160000, 640000],
        'input' => static function (int $n): string {
            return '<p>https://example.com/' . str_repeat('a_b_', $n) . str_repeat('a@', $n) . '</p>';
        },
    ],
    'URLs in a row without a tilde' => [
        'extension' => 'strikethrough',
        'sizes' => [10000, 40000, 160000],
        'input' => static function (int $n): string {
            return '<p>' . str_repeat('(http://a', $n) . ' ~</p>';
        },
    ],
    'Deletions around empty paragraphs' => [
        'extension' => 'strikethrough',
        'options' => ['strip_tags' => true],
        'sizes' => [5000, 20000, 80000],
        'input' => static function (int $n): string {
            return '<del>' . str_repeat('<p></p>', $n) . '<p>a</p></del>';
        },
        'expected' => static function (int $n): string {
            return 'a';
        },
    ],
    'Nested headings' => [
        'sizes' => [5000, 20000, 80000],
        'input' => static function (int $n): string {
            return str_repeat(str_repeat('<h1>', 200) . 'a' . str_repeat('</h1>', 200), (int) ($n / 200));
        },
        'expected' => static function (int $n): string {
            $heading = 'a';
            foreach (array_merge([1, 5, 13, 29, 61], array_fill(0, 195, 80)) as $length) {
                $heading .= "\n" . str_repeat('=', $length) . "\n\n";
            }

            return str_repeat($heading, (int) ($n / 200));
        },
    ],
    'Long text in nested headings' => [
        'sizes' => [5000, 20000, 80000],
        'input' => static function (int $n): string {
            return str_repeat('<h1>', 200) . str_repeat('a', 5 * $n) . str_repeat('</h1>', 200);
        },
        'expected' => static function (int $n): string {
            return str_repeat('a', 5 * $n) . str_repeat("\n" . str_repeat('=', 80) . "\n\n", 200);
        },
    ],
    'Headings nested through table cells' => [
        'extension' => 'table',
        'sizes' => [5000, 20000, 80000],
        'input' => static function (int $n): string {
            return str_repeat(str_repeat('<h1><td>', 100) . 'a' . str_repeat('</td></h1>', 100), (int) ($n / 200));
        },
    ],
    'Lines in nested blockquotes' => [
        'sizes' => [5000, 20000, 80000],
        'input' => static function (int $n): string {
            return str_repeat('<blockquote>', 240) . '<pre>a' . str_repeat("\n", $n) . 'b</pre>' . str_repeat('</blockquote>', 240);
        },
        'expected' => static function (int $n): string {
            $prefix = str_repeat('> ', 32);

            return $prefix . "```\n" . $prefix . 'a' . str_repeat("\n" . $prefix, $n) . "b\n" . $prefix . '```';
        },
    ],
    'Lines which almost have nothing but a fence on them in a code block' => [
        'sizes' => [40000, 160000, 640000],
        'input' => static function (int $n): string {
            return '<pre>' . str_repeat("  ```  x\n", (int) ($n / 8)) . str_repeat(' ', $n) . '```' . str_repeat(' ', $n) . 'x</pre>';
        },
    ],
    'Lines in nested blockquotes, without the PCRE JIT' => [
        'ini' => ['pcre.jit' => '0'],
        'sizes' => [5000, 20000, 80000],
        'input' => static function (int $n): string {
            return str_repeat('<blockquote>', 240) . str_repeat('a<br>', $n) . 'b' . str_repeat('</blockquote>', 240);
        },
    ],
    'Lists with their own numbers' => [
        'sizes' => [2500, 10000, 40000],
        'input' => static function (int $n): string {
            return str_repeat('<ol reversed><li>a</li></ol>', $n) . '<ol>' . str_repeat('<li value="5">a</li>', $n) . '</ol>';
        },
    ],
    'Lines in nested lists' => [
        'sizes' => [5000, 20000, 80000],
        'input' => static function (int $n): string {
            return str_repeat('<ul><li>', 120) . str_repeat('a<br>', $n) . 'b' . str_repeat('</li></ul>', 120);
        },
        'expected' => static function (int $n): string {
            return str_repeat('-   ', 31) . '- ' . str_repeat("a  \n" . str_repeat(' ', 128), $n) . 'b';
        },
    ],
    'Lines in nested lists with long markers' => [
        'sizes' => [2500, 10000, 40000],
        'input' => static function (int $n): string {
            return str_repeat('<ol start="999999999"><li>a', 120) . '<pre>a' . str_repeat("\n", $n) . 'b</pre>' . str_repeat('</li></ol>', 120);
        },
    ],
    'Stripped placeholder links inside of removed elements' => [
        'sizes' => [5000, 20000, 80000],
        'options' => ['strip_placeholder_links' => true, 'remove_nodes' => 'span'],
        'input' => static function (int $n): string {
            // Each removed element leaves another empty sibling to look back through
            return '<p>' . str_repeat('<span><a><h3></h3><code>x</code></a></span>', $n) . '</p>';
        },
    ],
    'Dashes on a line of their own inside of nested tags' => [
        'sizes' => [2500, 10000, 40000],
        'options' => ['strip_tags' => true],
        'input' => static function (int $n): string {
            return str_repeat('<span>', 200) . 'a<br>' . str_repeat('<b></b>:', $n) . str_repeat('<br>-<u></u>-', $n);
        },
    ],
    'Removed elements after a large sibling' => [
        'sizes' => [2500, 10000, 40000],
        'options' => ['strip_tags' => true, 'remove_nodes' => 's'],
        'input' => static function (int $n): string {
            $tree = "<s><code>x</code>\n:<hr></s>";
            for ($i = 1; $i < $n; $i *= 2) {
                $tree = '<u>' . $tree . '</u><u>' . $tree . '</u>';
            }

            return '<div>' . str_repeat('x', 100 * $n) . $tree . '</div>';
        },
        'expected' => static function (int $n): string {
            return str_repeat('x', 100 * $n);
        },
    ],
    'Empty lists after a large sibling and other empty lists' => [
        'sizes' => [1250, 5000, 20000],
        'options' => ['strip_tags' => true],
        'input' => static function (int $n): string {
            $tree = '<ul><b></b></ul>';
            for ($i = 1; $i < $n; $i *= 2) {
                $tree = '<u>' . $tree . '</u><u>' . $tree . '</u>';
            }

            return '<ul><li>' . str_repeat('x', 100 * $n) . ' ' . $tree . '</li></ul>';
        },
    ],
    'Code after more than one of the same large sibling' => [
        'sizes' => [50000, 200000, 800000],
        'input' => static function (int $n): string {
            $tree = '<noembed><u></u><code>a</code></noembed>';
            while (strlen($tree) < 2 * $n) {
                $tree = '<noembed>' . $tree . $tree . '<u></u></noembed>';
            }

            return '<div>' . str_repeat('<u>' . str_repeat('\\', $n), 2) . $tree;
        },
    ],
    'Nested code after a URL' => [
        'sizes' => [15, 60, 240],
        'input' => static function (int $n): string {
            return 'http://' . str_repeat('<code>', $n) . '&lt;b&gt;' . str_repeat('</code>', $n);
        },
        'expected' => static function (int $n): string {
            return 'http://<code>&#60;b&#62;</code>';
        },
    ],
    'Nested code with text at each level' => [
        'sizes' => [15, 60, 240],
        'input' => static function (int $n): string {
            return str_repeat('a<code>', $n) . 'b' . str_repeat('</code>', $n);
        },
        'expected' => static function (int $n): string {
            return 'a`' . str_repeat('a', $n - 1) . 'b`';
        },
    ],
    'Code elements in a pre with a custom converter for them' => [
        'extension' => 'wrapped-code',
        'sizes' => [4000, 16000, 64000],
        'input' => static function (int $n): string {
            return '<pre>' . str_repeat('<code>a</code>', $n) . '</pre>';
        },
        'expected' => static function (int $n): string {
            return "```\n" . str_repeat('a', $n) . "\n```";
        },
    ],
    'Runs of backticks of many different lengths in code' => [
        'sizes' => [250000, 1000000, 4000000],
        'input' => static function (int $n): string {
            $runs = '';
            for ($i = 1; $i * $i < $n; $i++) {
                $runs .= ' ' . str_repeat('`', $i);
            }

            return '<code>' . str_repeat('` ', (int) ($n / 4)) . $runs . '</code>';
        },
    ],
    'Empty lists after a large sibling which grows when escaped' => [
        'sizes' => [45000, 180000, 720000],
        'options' => ['strip_tags' => true],
        'input' => static function (int $n): string {
            $tree = '<ul><b></b></ul>';
            for ($i = 1; $i < $n / 180; $i *= 2) {
                $tree = '<u>' . $tree . '</u><u>' . $tree . '</u>';
            }

            return '<ul><li>' . str_repeat('~', 4 * $n) . ' ' . $tree . '</li></ul>';
        },
    ],
    'Comments in captions after a large sibling' => [
        'extension' => 'table',
        'sizes' => [1250, 5000, 20000],
        'options' => ['strip_tags' => true, 'preserve_comments' => true],
        'input' => static function (int $n): string {
            $tree = '<caption><!--x--></caption>';
            for ($i = 1; $i < $n; $i *= 2) {
                $tree = '<u>' . $tree . '</u><u>' . $tree . '</u>';
            }

            return '<div>' . str_repeat('x', 100 * $n) . '\\<b></b>\\' . $tree . '</div>';
        },
    ],
    'No-break spaces at the end of nested blockquotes' => [
        'sizes' => [20000, 80000, 320000],
        'input' => static function (int $n): string {
            return str_repeat('<blockquote>', 240) . 'a' . str_repeat("\u{A0}", $n) . str_repeat('</blockquote>', 240);
        },
        'expected' => static function (int $n): string {
            return str_repeat('> ', 32) . 'a';
        },
    ],
    'Text after a long run of breaks following a stripped block' => [
        'options' => ['strip_tags' => true],
        // Both the breaks and the elements after them have to grow, as each of those could look at all of the breaks
        'sizes' => [225, 900, 3600],
        'input' => static function (int $n): string {
            $breaks = str_repeat('<span>' . str_repeat('<br>', (int) ($n / 6)) . '</span>', 90);
            $texts  = str_repeat('<u>' . str_repeat('<u> </u>', 30) . '</u>', (int) ($n / 120));

            return '<section>a</section>' . $breaks . '<section>' . str_repeat('<u>' . $texts . '</u>', 16) . '</section>';
        },
    ],
];

$isCi = isset($_ENV['CI']) || isset($_SERVER['CI']);

print 'Running ' . count($cases) . " pathological test cases\n\n";

$failures = [];
foreach ($cases as $name => $case) {
    print "\033[1m" . $name . "\033[0m\n";

    $lastRunTime   = null;
    $lastInputSize = null;
    foreach ($case['sizes'] as $size) {
        printf('  - %s: ', number_format($size));

        $input     = $case['input']($size);
        $inputSize = strlen($input);

        if ($lastRunTime === null || $lastInputSize === null) {
            $timeout = 5;
        } else {
            // These should take linear time, with some margin for error (more in CI), but at least 5 seconds and at most 60
            $timeout = ceil($lastRunTime * $inputSize / $lastInputSize * ($isCi ? 2 : 1.5));
            $timeout = max(5, min(60, $timeout));
        }

        $command = [PHP_BINARY, '-d', 'memory_limit=1G'];
        foreach ($case['ini'] ?? [] as $key => $value) {
            $command[] = '-d';
            $command[] = $key . '=' . $value;
        }

        $command[] = 'convert.php';
        $command[] = (string) json_encode($case['options'] ?? []);
        if (isset($case['extension'])) {
            $command[] = $case['extension'];
        }

        $process = new Process($command, __DIR__, null, $input, $timeout);

        $startTime = microtime(true);
        try {
            $result        = $process->run();
            $executionTime = microtime(true) - $startTime;

            if ($lastRunTime !== null) {
                printf("%.3f seconds (%.1fx slower)\n", $executionTime, $executionTime / $lastRunTime);
            } else {
                printf("%.3f seconds\n", $executionTime);
            }

            $lastRunTime = $executionTime;

            if ($result !== 0) {
                printf("    \033[31m%s\033[0m\n", 'Process failed: ' . $process->getErrorOutput());
                $failures[$name] = 'Process failed';
            } elseif (isset($case['expected']) && trim($case['expected']($size)) !== trim($process->getOutput())) {
                printf("    \033[31m%s\033[0m\n", 'Unexpected output');
                $failures[$name] = 'Unexpected output';
            }
        } catch (ProcessTimedOutException $e) {
            printf("\033[31m%s\033[0m\n", 'Max execution time (' . $e->getExceededTimeout() . 's) exceeded');
            $failures[$name] = 'Max execution time exceeded';
        } catch (ProcessSignaledException $e) {
            printf("\033[31m%s\033[0m\n", 'Process signaled: ' . $e->getSignal());
            $failures[$name] = 'Process signaled';
        } finally {
            $lastInputSize = $inputSize;
        }
    }

    print "\n";
}

print count($failures) . ' failure(s) out of ' . count($cases) . " test(s)\n";

exit(count($failures) > 0 ? 1 : 0);
