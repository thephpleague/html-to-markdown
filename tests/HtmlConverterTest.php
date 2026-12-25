<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown\Test;

use League\HTMLToMarkdown\Converter\ConverterInterface;
use League\HTMLToMarkdown\Converter\TableConverter;
use League\HTMLToMarkdown\Converter\TextConverter;
use League\HTMLToMarkdown\ElementInterface;
use League\HTMLToMarkdown\Environment;
use League\HTMLToMarkdown\HtmlConverter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class HtmlConverterTest extends TestCase
{
    /**
     * @param array<string, mixed> $options
     * @param ConverterInterface[] $converters
     */
    private function assertHtmlGivesMarkdown(string $html, string $expectedMarkdown, array $options = [], array $converters = []): void
    {
        $markdown = new HtmlConverter($options);
        foreach ($converters as $converter) {
            $markdown->getEnvironment()->addConverter($converter);
        }

        $result = $markdown->convert($html);
        $this->assertSame($expectedMarkdown, $result);
    }

    public function testEmptyInput(): void
    {
        $this->assertHtmlGivesMarkdown('', '');
        $this->assertHtmlGivesMarkdown('     ', '');
    }

    public function testPlainText(): void
    {
        $this->assertHtmlGivesMarkdown('test', 'test');
        $this->assertHtmlGivesMarkdown('<p>test</p>', 'test');

        //expected result is in the comment for better readability
        $this->assertHtmlGivesMarkdown('<p>*test*</p>', '\\*test\\*'); // \*test\*
        $this->assertHtmlGivesMarkdown('<p>_test_</p>', '\\_test\\_'); // \_test\_
        $this->assertHtmlGivesMarkdown('<p>\\*test\\*</p>', '\\\\\\*test\\\\\\*'); // \\\*test\\\*
        $this->assertHtmlGivesMarkdown('<p>test[test]</p>', 'test\\[test\\]'); // test\[test\]

        // Text inside of a <div> is parsed as Markdown wherever the <div> doesn't keep it in an HTML block
        $this->assertHtmlGivesMarkdown('<div>_test_</div>', '<div>_test_</div>');
        $this->assertHtmlGivesMarkdown('<div># a</div>', '<div>&#35; a</div>');
        $this->assertHtmlGivesMarkdown('<div><p>a</p># b</div>', "<div>a\n\n&#35; b</div>");
        $this->assertHtmlGivesMarkdown('<div># a</div>', '\\# a', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<div>*te\\st* [a] | b</div>', '<div>&#42;te&#92;st&#42; &#91;a&#93; &#124; b</div>');
        $this->assertHtmlGivesMarkdown('<div>[x](y)</div>', '\\[x\\](y)', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<div><p>a</p>[x](y)</div>', "<div>a\n\n&#91;x&#93;(y)</div>");
        $this->assertHtmlGivesMarkdown('<b><div>[x](y)</div></b>', '**<div>&#91;x&#93;(y)</div>**');
        $this->assertHtmlGivesMarkdown('<a href="u"><div>x](y)</div></a>', '[<div>x&#93;(y)</div>](u)');
        $this->assertHtmlGivesMarkdown('<a href="u"><div>x](y)</div></a>', '[x\\](y)](u)', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<table><tr><td><div>[x](y)|</div></td></tr></table>', "| <div>&#91;x&#93;(y)&#124;</div> |\n|---|", [], [new TableConverter()]);

        $this->assertHtmlGivesMarkdown('<p>\ ` * _ { } [ ] ( ) &gt; > # + - . !</p>', '\\\\ &#96; \* \_ { } \[ \] ( ) &gt; &gt; # + - . !');
    }

    public function testLineBreaks(): void
    {
        $this->assertHtmlGivesMarkdown("test\nanother line", 'test another line');
        $this->assertHtmlGivesMarkdown("<p>test\nanother line</p>", 'test another line');
        $this->assertHtmlGivesMarkdown("<p>test<br>\nanother line</p>", "test  \nanother line");
        $this->assertHtmlGivesMarkdown("<p>test<br>\n another line</p>", "test  \n another line");
        $this->assertHtmlGivesMarkdown("<p>test<br>\n<em>another</em> line</p>", "test  \n*another* line");
        $this->assertHtmlGivesMarkdown('<p>test<br>another line</p>', "test  \nanother line");
        $this->assertHtmlGivesMarkdown('<p>test<br/>another line</p>', "test  \nanother line");
        $this->assertHtmlGivesMarkdown('<p>test<br />another line</p>', "test  \nanother line");
        $this->assertHtmlGivesMarkdown('<p>test<br  />another line</p>', "test  \nanother line");
        $this->assertHtmlGivesMarkdown('<p>test<br>another line</p>', "test\nanother line", ['hard_break' => true]);
        $this->assertHtmlGivesMarkdown('<p>test<br/>another line</p>', "test\nanother line", ['hard_break' => true]);
        $this->assertHtmlGivesMarkdown('<p>test<br />another line</p>', "test\nanother line", ['hard_break' => true]);
        $this->assertHtmlGivesMarkdown('<p>test<br  />another line</p>', "test\nanother line", ['hard_break' => true]);
        $this->assertHtmlGivesMarkdown('<p>foo</p><table><tr><td>bar</td></tr></table><p>baz</p>', "foo\n\n<table><tr><td>bar</td></tr></table>\n\nbaz");
    }

    public function testHeaders(): void
    {
        $this->assertHtmlGivesMarkdown('<h1>Test</h1>', "Test\n====");
        $this->assertHtmlGivesMarkdown('<h2>Test</h2>', "Test\n----");
        $this->assertHtmlGivesMarkdown('<blockquote><h1>Test</h1></blockquote>', '> # Test');
        $this->assertHtmlGivesMarkdown('<blockquote><h2>Test</h2></blockquote>', '> ## Test');
        $this->assertHtmlGivesMarkdown('<h3>Test</h3>', '### Test');
        $this->assertHtmlGivesMarkdown('<h4>Test</h4>', '#### Test');
        $this->assertHtmlGivesMarkdown('<h5>Test</h5>', '##### Test');
        $this->assertHtmlGivesMarkdown('<h6>Test</h6>', '###### Test');
        $this->assertHtmlGivesMarkdown('<h1></h1>', '');
        $this->assertHtmlGivesMarkdown('<h2></h2>', '');
        $this->assertHtmlGivesMarkdown('<h3></h3>', '');
        $this->assertHtmlGivesMarkdown('<h1># Test</h1>', "\# Test\n=======");
        $this->assertHtmlGivesMarkdown('<h1># Test #</h1>', "\# Test #\n=========");
        $this->assertHtmlGivesMarkdown('<h1>1. Introduction</h1>', "1\\. Introduction\n================");
        $this->assertHtmlGivesMarkdown('<h2>2) Setup</h2>', "2\\) Setup\n---------");
        $this->assertHtmlGivesMarkdown('<h2>- Draft</h2>', "\\- Draft\n--------");
        $this->assertHtmlGivesMarkdown('<h1>+ Plus</h1>', "\\+ Plus\n=======");
        $this->assertHtmlGivesMarkdown('<h2>---</h2>', "\\---\n----");
        $this->assertHtmlGivesMarkdown('<h1>Foo<br>1. Bar</h1>', "Foo  \n1\\. Bar\n=============");
        $this->assertHtmlGivesMarkdown('<h2>1.5 kg</h2>', "1.5 kg\n------");

        // A marker is still one after leading spaces
        $this->assertHtmlGivesMarkdown("<p>Foo</p><h2>\n  1. Introduction\n</h2>", "Foo\n\n 1\\. Introduction \n------------------");
        $this->assertHtmlGivesMarkdown('<h1>Foo<br>  1. Bar</h1>', "Foo  \n 1\\. Bar\n==============");
        $this->assertHtmlGivesMarkdown("<h2>\t- Draft</h2><p>Foo</p>", " \\- Draft\n---------\n\nFoo");
        $this->assertHtmlGivesMarkdown('<h1><span>Foo<br>- Bar</span></h1>', "<span>Foo  \n\\- Bar</span>\n=========================");

        // Blocks inside of a heading keep their own markers
        $this->assertHtmlGivesMarkdown('<h1><ul><li>Foo</li><li>Bar</li></ul></h1>', "- Foo\n- Bar\n\n\n=============");
        $this->assertHtmlGivesMarkdown('<h1><ol><li>Foo</li><li>Bar</li></ol></h1>', "1. Foo\n2. Bar\n\n\n===============");
        $this->assertHtmlGivesMarkdown('<h2><blockquote>Foo</blockquote></h2>', "> Foo\n\n\n-------");
        $this->assertHtmlGivesMarkdown('<h1><span><ul><li>Foo</li><li>Bar</li></ul></span></h1>', "<span>- Foo\n- Bar\n\n</span>\n==========================");
        $this->assertHtmlGivesMarkdown('<h1><div>Foo<br>- Bar</div></h1>', "<div>Foo  \n- Bar</div>\n======================");
        $this->assertHtmlGivesMarkdown("<h1><style>a {}\n- b {}</style></h1>", "<style>a {}\n- b {}</style>\n==========================");
        $this->assertHtmlGivesMarkdown('<h1><div>Foo</div>- Bar</h1>', "\\- Bar\n======", ['remove_nodes' => 'div']);
        $this->assertHtmlGivesMarkdown('<h1><ul><li>Foo</li></ul></h1><h2>- Bar</h2>', "- Foo\n\n\n=======\n\n\\- Bar\n------");

        // A backslash would show where the heading runs on from raw HTML, but not once a blank line has ended that
        $this->assertHtmlGivesMarkdown('<div><h2>- Draft</h2></div>', "<div>- Draft\n-------\n\n</div>");
        $this->assertHtmlGivesMarkdown('<section><h2>1. Foo<br>2. Bar</h2></section>', "<section>1. Foo  \n2. Bar\n---------------\n\n</section>");
        $this->assertHtmlGivesMarkdown('<div><p>Foo</p><h2>- Draft</h2></div>', "<div>Foo\n\n\\- Draft\n--------\n\n</div>");
        $this->assertHtmlGivesMarkdown('<div><h2>- Draft</h2></div>', "\\- Draft\n--------", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<h1>1. Introduction</h1>', '# 1. Introduction', ['header_style' => 'atx']);
        $this->assertHtmlGivesMarkdown('<h3>Mismatched Tags</h4>', '### Mismatched Tags');
        $this->assertHtmlGivesMarkdown('<h3>C #</h3>', '### C \#');
        $this->assertHtmlGivesMarkdown('<h3>Test ##</h3>', '### Test \##');
        $this->assertHtmlGivesMarkdown('<h3>Test #<br></h3>', '### Test \#  ');
        $this->assertHtmlGivesMarkdown('<h1>Test #</h1>', '# Test \#', ['header_style' => 'atx']);
        $this->assertHtmlGivesMarkdown('<blockquote><h2>Test #</h2></blockquote>', '> ## Test \#');
        $this->assertHtmlGivesMarkdown('<h3>C#</h3>', '### C#');
        $this->assertHtmlGivesMarkdown('<h3># Test</h3>', '### \# Test');
    }

    public function testLongHeaders(): void
    {
        // The limit is on characters rather than bytes
        foreach (['a', 'é'] as $character) {
            $this->assertHtmlGivesMarkdown('<h1>' . \str_repeat($character, 79) . '</h1>', \str_repeat($character, 79) . "\n" . \str_repeat('=', 79));
            $this->assertHtmlGivesMarkdown('<h1>' . \str_repeat($character, 80) . '</h1>', \str_repeat($character, 80) . "\n" . \str_repeat('=', 80));
            $this->assertHtmlGivesMarkdown('<h2>' . \str_repeat($character, 81) . '</h2>', \str_repeat($character, 81) . "\n" . \str_repeat('-', 80));
        }
    }

    public function testNestedHeaders(): void
    {
        $this->assertHtmlGivesMarkdown('<h1><h1>Foo</h1></h1>', "Foo\n===\n\n\n=========");
        $this->assertHtmlGivesMarkdown('<h1>Foo <h2>Bar</h2></h1>', "Foo Bar\n---\n\n\n=============");
        $this->assertHtmlGivesMarkdown('<h2><h1>Foo</h1></h2>', "Foo\n===\n\n\n---------");

        $underlines = '';
        foreach (\array_merge([1, 5, 13, 29, 61], \array_fill(0, 21, 80)) as $length) {
            $underlines .= "\n" . \str_repeat('=', $length) . "\n\n";
        }

        $this->assertHtmlGivesMarkdown(\str_repeat('<h1>', 26) . 'x' . \str_repeat('</h1>', 26), 'x' . \rtrim($underlines));
    }

    /**
     * @dataProvider provideElementsBetweenNestedHeaders
     */
    #[DataProvider('provideElementsBetweenNestedHeaders')]
    public function testNestedHeadersInsideOfOtherElements(string $open, string $close): void
    {
        $converter = new HtmlConverter();
        $converter->getEnvironment()->addConverter(new TableConverter());

        $markdown = $converter->convert(\str_repeat('<h1>' . $open . '<h2>', 10) . 'x' . \str_repeat('</h2>' . $close . '</h1>', 10));

        $this->assertLessThan(5000, \strlen($markdown));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideElementsBetweenNestedHeaders(): iterable
    {
        yield 'div' => ['<div>', '</div>'];
        yield 'bold' => ['<b>', '</b>'];
        yield 'list item' => ['<ul><li>', '</li></ul>'];

        // Cells put their contents on one line, underlines included. A <table> would end the heading it's in.
        yield 'table cell' => ['<td>', '</td>'];
    }

    public function testSpans(): void
    {
        $this->assertHtmlGivesMarkdown('<em>Test</em>', '*Test*');
        $this->assertHtmlGivesMarkdown('<i>Test</i>', '*Test*');
        $this->assertHtmlGivesMarkdown('<strong>Test</strong>', '**Test**');
        $this->assertHtmlGivesMarkdown('<b>Test</b>', '**Test**');
        $this->assertHtmlGivesMarkdown('<em>Test</em>', '*Test*', ['italic_style' => '*']);
        $this->assertHtmlGivesMarkdown('<em>Italic</em> and a <strong>bold</strong>', '*Italic* and a __bold__', ['italic_style' => '*', 'bold_style' => '__']);
        $this->assertHtmlGivesMarkdown('<i>Test</i>', '_Test_', ['italic_style' => '_']);
        $this->assertHtmlGivesMarkdown('<strong>Test</strong>', '__Test__', ['bold_style' => '__']);
        $this->assertHtmlGivesMarkdown('<b>Test</b>', '__Test__', ['bold_style' => '__']);
        $this->assertHtmlGivesMarkdown('<span>Test</span>', '<span>Test</span>');
        $this->assertHtmlGivesMarkdown('<b>Bold</b> <i>Italic</i>', '**Bold** *Italic*');
        $this->assertHtmlGivesMarkdown('<b>Bold</b><i>Italic</i>', '**Bold***Italic*');
        $this->assertHtmlGivesMarkdown('<em>This is <strong>a test</strong></em>', '*This is **a test***');
        $this->assertHtmlGivesMarkdown('<em>This is </em><strong>a </strong>test', '*This is* **a** test');
        $this->assertHtmlGivesMarkdown('Emphasis with no<em> </em>text<strong> preserves</strong> spaces.', 'Emphasis with no text **preserves** spaces.');
        $this->assertHtmlGivesMarkdown("Emphasis discards<em> \n</em>line breaks", 'Emphasis discards line breaks');
        $this->assertHtmlGivesMarkdown('Emphasis preserves<em><br/></em>HTML breaks', "Emphasis preserves  \nHTML breaks");
        $this->assertHtmlGivesMarkdown('<em>0</em>', '*0*');
        $this->assertHtmlGivesMarkdown('<strong>0</strong>', '**0**');
        $this->assertHtmlGivesMarkdown('<p>value <em>0</em> here</p>', 'value *0* here');
    }

    /**
     * @dataProvider provideEmphasisWithConsecutiveBreaks
     *
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideEmphasisWithConsecutiveBreaks')]
    public function testEmphasisWithConsecutiveBreaks(string $html, string $expected, array $options = []): void
    {
        $this->assertHtmlGivesMarkdown($html, $expected, $options);
        $this->assertHtmlGivesMarkdown($html, \str_replace("  \n", "\n", $expected), $options + ['hard_break' => true]);
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2?: array<string, mixed>}>
     */
    public static function provideEmphasisWithConsecutiveBreaks(): iterable
    {
        yield 'bold' => ['<b>Hello<br><br>World</b>', '**Hello<br><br>World**'];
        yield 'strong' => ['<strong>Hello<br><br>World</strong>', '**Hello<br><br>World**'];
        yield 'italic' => ['<i>Hello<br><br>World</i>', '*Hello<br><br>World*'];
        yield 'emphasis' => ['<em>Hello<br><br>World</em>', '*Hello<br><br>World*'];
        yield 'three breaks' => ['<b>Hello<br><br><br>World</b>', '**Hello<br><br><br>World**'];
        yield 'single break' => ['<b>Hello<br>World</b>', "**Hello  \nWorld**"];

        // Older versions of libxml, such as 2.9.4, drop the whitespace here unless it has a character reference
        yield 'whitespace between breaks' => ["<b>Hello<br>&#32;\t\n<br>World</b>", '**Hello<br> <br>World**'];
        yield 'comment between breaks' => ['<b>Hello<br><!--x--><br>World</b>', '**Hello<br><br>World**'];
        yield 'preserved comments between breaks' => ['<b>Hello<br><!--x--><!--y--><br>World</b>', "**Hello<br><!--x--><!--y-->  \nWorld**", ['preserve_comments' => true]];
        yield 'break before a preserved comment' => ['<b>Hello<br><!--x-->World</b>', '**Hello<br><!--x-->World**', ['preserve_comments' => true]];
        yield 'preserved comment before a break in nested emphasis' => ['<b>Hello<br><!--x--><i><br></i>World</b>', "**Hello<br><!--x-->  \nWorld**", ['preserve_comments' => true]];
        yield 'break before a dropped comment' => ['<b>Hello<br><!--x-->World</b>', "**Hello  \nWorld**"];
        yield 'break before a comment which is not preserved' => ['<b>Hello<br><!--x-->World</b>', "**Hello  \nWorld**", ['preserve_comments' => ['y']]];
        yield 'break before a comment which cannot be kept' => ['<b>Hello<br><!--x--y-->World</b>', "**Hello  \nWorld**", ['preserve_comments' => true]];
        yield 'break before a comment preserved by name' => ['<b>Hello<br><!-- y -->World</b>', '**Hello<br><!-- y -->World**', ['preserve_comments' => ['y']]];
        yield 'removed node between breaks' => ['<b>Hello<br><span>x</span><br>World</b>', '**Hello<br><br>World**', ['remove_nodes' => 'span']];
        yield 'removed emphasis between breaks' => ['<b>Hello<br><i>x</i><br>World</b>', '**Hello<br><br>World**', ['remove_nodes' => 'i']];
        yield 'breaks in a removed node' => ['<b>Hello<span><br><br></span>World</b>', '**HelloWorld**', ['remove_nodes' => 'span']];
        yield 'stripped tag between breaks' => ['<b>Hello<br><foo></foo><br>World</b>', "**Hello  \n<br>World**", ['strip_tags' => true]];
        yield 'empty element between breaks' => ['<b>Hello<br><span></span><br>World</b>', "**Hello  \n<span></span>  \nWorld**"];
        yield 'image between breaks' => ['<b>Hello<br><img src="x"><br>World</b>', "**Hello  \n![](x)  \nWorld**"];
        yield 'non-breaking space between breaks' => ['<b>Hello<br>&nbsp;<br>World</b>', "**Hello  \n\u{a0}  \nWorld**"];
        yield 'nested emphasis' => ['<b>Hello<br><br><em>World</em></b>', '**Hello<br><br>*World***'];
        yield 'inside nested emphasis' => ['<b>A<i>Hello<br><br>World</i>B</b>', '**A*Hello<br><br>World*B**'];
        yield 'merged emphasis' => ['<b>Hello<br></b><strong><br>World</strong>', '**Hello<br><br>World**'];
        yield 'inside a link' => ['<b><a href="x">Hello<br><br>World</a></b>', '**[Hello<br><br>World](x)**'];
        yield 'list item' => ['<ul><li><b>Hello<br><br>World</b></li></ul>', '- **Hello<br><br>World**'];
        yield 'blockquote' => ['<blockquote><b>Hello<br><br>World</b></blockquote>', '> **Hello<br><br>World**'];
        yield 'link and code' => ['<b><a href="x">Hello</a><br><br><code>World</code></b>', '**[Hello](x)<br><br>`World`**'];
        yield 'image after' => ['<b>Hello<br><br><img src="x"></b>', '**Hello<br><br>![](x)**'];
        yield 'outer whitespace' => ['before<b> Hello<br><br>World </b>after', 'before **Hello<br><br>World** after'];
        yield 'leading breaks' => ['before<b><br><br>Hello</b>', 'before **Hello**'];
        yield 'trailing breaks' => ['<b>Hello<br><br></b>after', '**Hello** after'];
        yield 'leading breaks and non-breaking space' => ['before<b><br>&nbsp;<br><br>Hello</b>', "before \u{a0} **Hello**"];
        yield 'trailing breaks and non-breaking space' => ['<b>Hello<br><br>&nbsp;<br></b>after', "**Hello** \u{a0} after"];
        yield 'only breaks' => ['before<b><br><br></b>after', "before  \n  \nafter"];
        yield 'only breaks in nested emphasis' => ['before<b><i><br><br></i></b>after', "before  \n  \nafter"];
        yield 'only breaks before a break' => ['<p><b><br><span></span><br></b><br>after <b>all</b></p>', 'after **all**', ['strip_tags' => true]];
        yield 'code at the end' => ['<b>Hello<br><br><code>&lt;br&gt;</code></b>after', '<b>Hello<br><br>`<br>`</b>after'];
        yield 'code at the start' => ['<b><code>&lt;br&gt;</code><br><br>Hello</b>', '**`<br>`<br><br>Hello**'];
        yield 'text which looks like a break' => ['<b>Hello<br><br>&lt;br&gt;</b>', '**Hello<br><br>&lt;br&gt;**'];
        yield 'heading' => ['<h3><b>Hello<br><br>World</b></h3>', '### **Hello<br><br>World**'];
        yield 'after many empty siblings' => ['<b>Hello' . \str_repeat('<!--x-->', 101) . '<br>World</b>', '**Hello<br>World**'];
        yield 'trailing breaks in a span' => ['<b><span>Hello<br><br></span>World</b>', '**<span>Hello<br><br></span>World**'];
        yield 'blank line in raw HTML' => ["<b>Hello<style>b{}\n\nc{}</style>World</b>", "**Hello<style>b{}\n\nc{}</style>World**"];
        yield 'outside of emphasis' => ['Hello<br><br>World', "Hello  \n  \nWorld"];
        yield 'underscores' => ['<b>Hello<br><br><i>World</i></b>', '__Hello<br><br>_World___', ['bold_style' => '__', 'italic_style' => '_']];
        yield 'list after breaks' => ['<b>Items:<br><br><ul><li>one</li><li>two</li></ul></b>', "**Items:<br>  \n  \n- one\n- two** "];
        yield 'list after a break' => ['<b>Items:<br><ul><li>one</li><li>two</li></ul></b>', "**Items:  \n- one\n- two** "];
        yield 'heading after breaks at the end of nested emphasis' => ['<b>A<i><br><br></i><h3>B</h3></b>', "**A<br>  \n  \n### B** "];
        yield 'list after a break at the end of nested emphasis' => ['<b>Items:<br><i><br></i><ul><li>one</li></ul></b>', "**Items:  \n  \n- one** "];
        yield 'list after breaks in nested emphasis' => ['<b>Items:<i><br></i><br><ul><li>one</li></ul></b>', "**Items:<br>  \n  \n- one** "];
        yield 'rule after breaks' => ['<b>Above<br><br><hr>Below</b>', "**Above<br>  \n  \n---\n\nBelow**"];
        yield 'blockquote after breaks' => ['<b>Quote:<br><br><br><blockquote>one</blockquote></b>', "**Quote:<br><br>  \n  \n> one** "];
        yield 'block after a list' => ['<b><ul><li>A</li></ul>X</b>', "**- A\n\nX**"];
        yield 'breaks in nested emphasis' => ['<b>Hello<i><br><br></i>World</b>', '**Hello<br><br>World**'];
        yield 'break in nested emphasis after a break' => ['<b>A<br><i><br></i>B</b>', "**A  \n<br>B**"];
        yield 'break in nested emphasis before a break' => ['<b>Hello<i><br></i><br>World</b>', '**Hello<br><br>World**'];
        yield 'break in a stripped tag after a break' => ['<b>Hello<br><span><br></span>World</b>', "**Hello  \n<br>World**", ['strip_tags' => true]];
        yield 'break in a kept tag after a break' => ['<b>Hello<br><u><br>World</u></b>', "**Hello  \n<u>  \nWorld</u>**"];
        yield 'breaks in separate stripped tags' => ['<b>Hello<span><br></span><span><br></span>World</b>', "**Hello  \n<br>World**", ['strip_tags' => true]];
        yield 'trailing breaks before empty emphasis' => ['<b>A<br><br><i><!--c--></i></b>after', '**A** after'];
        yield 'trailing breaks before an empty stripped tag' => ['<b>A<br><br><span><!--c--></span></b>after', '**A** after', ['strip_tags' => true]];
        yield 'trailing breaks before a preserved comment' => ['<b>A<br><br><!--c--></b> x', '**A<br><br><!--c-->** x', ['preserve_comments' => true]];
        yield 'nested runs' => ['<i>A<br><br><b>B<br><br>C</b><br><br>D</i>', '*A<br><br>**B<br><br>C**<br><br>D*'];
    }

    public function testConsecutiveSpans(): void
    {
        $this->assertHtmlGivesMarkdown('<em>Foo</em><em>Bar</em>', '*FooBar*');
        $this->assertHtmlGivesMarkdown('<i>Foo</i><i>Bar</i>', '*FooBar*');
        $this->assertHtmlGivesMarkdown('<em>Foo</em><i>Bar</i><em>Foo</em>', '*FooBarFoo*');
        $this->assertHtmlGivesMarkdown('<strong>Foo</strong><strong>Bar</strong>', '**FooBar**');
        $this->assertHtmlGivesMarkdown('<b>Foo</b><b>Bar</b>', '**FooBar**');
        $this->assertHtmlGivesMarkdown('<strong>Foo</strong><b>Bar</b><strong>Foo</strong>', '**FooBarFoo**');
        $this->assertHtmlGivesMarkdown('<em>Foo</em> <em>Bar</em>', '*Foo* *Bar*');
        $this->assertHtmlGivesMarkdown('<strong>Foo</strong> <strong>Bar</strong>', '**Foo** **Bar**');
        $this->assertHtmlGivesMarkdown('<strong>Foo</strong><b>Bar</b><em>Foo</em>', '**FooBar***Foo*');
        $this->assertHtmlGivesMarkdown('<strong> </strong><strong>hello</strong>', ' **hello**');
        $this->assertHtmlGivesMarkdown('<strong>hello</strong><strong> </strong>', '**hello**');
        $this->assertHtmlGivesMarkdown('<strong>a</strong><strong></strong><strong>b</strong>', '**ab**');
        $this->assertHtmlGivesMarkdown('<b></b><b>a</b><b>b</b>', '**ab**');
        $this->assertHtmlGivesMarkdown('<strong>a</strong><strong><img src="b.png"></strong><strong>c</strong>', '**a![](b.png)c**');
        $this->assertHtmlGivesMarkdown('<em>Foo</em><em><br></em><em>Bar</em>', "*Foo  \nBar*");
        $this->assertHtmlGivesMarkdown('<b>a</b><b><i>b</i></b><b>c</b>', '**a*b*c**');
        $this->assertHtmlGivesMarkdown('<b><i>a</i></b><b><i>b</i></b>', '***ab***');
        $this->assertHtmlGivesMarkdown('<em> </em><i>a</i> <b></b><b>b</b>', ' _a_ __b__', ['italic_style' => '_', 'bold_style' => '__']);
        $this->assertHtmlGivesMarkdown('<ul><li><b>a</b><b></b><b>b</b></li></ul>', '- **ab**');
        $this->assertHtmlGivesMarkdown('<strong>a</strong><b>b</b><strong>c</strong>', '**ac**', ['remove_nodes' => 'b']);
        $this->assertHtmlGivesMarkdown('<b>a</b><strong>b</strong><strong>c</strong>', '**bc**', ['remove_nodes' => 'b']);
        $this->assertHtmlGivesMarkdown('<p><code><b>a</b><b>b</b></code></p>', '`<b>a</b><b>b</b>`');
    }

    /**
     * @dataProvider provideEmphasisNextToText
     *
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideEmphasisNextToText')]
    public function testEmphasisNextToText(string $html, string $expected, array $options = []): void
    {
        $this->assertHtmlGivesMarkdown($html, $expected, $options);
    }

    /**
     * @return iterable<string, array<mixed>>
     */
    public static function provideEmphasisNextToText(): iterable
    {
        yield 'punctuation before text' => ['<p><strong>Note:</strong>text</p>', '<strong>Note:</strong>text'];
        yield 'punctuation after text' => ['<p>foo<em>(bar)</em></p>', 'foo<em>(bar)</em>'];
        yield 'symbol after text' => ['<p>Price<b>€5</b></p>', 'Price<b>€5</b>'];
        yield 'attributes' => ['<p><b style="color: red">Note:</b>text</p>', '<b>Note:</b>text'];
        yield 'whitespace inside' => ['<p>foo<em>(bar) </em>baz</p>', 'foo<em>(bar)</em> baz'];
        yield 'line break inside' => ['<p>foo<em><br>(bar)</em>baz</p>', 'foo <em>(bar)</em>baz'];
        yield 'text in a later element' => ['<p><b>Note:</b><!-- c --><span></span><i>text</i></p>', '**Note:**<span></span>*text*'];
        yield 'text in another emphasis' => ['<p><strong>Note:</strong><em>text</em></p>', '<strong>Note:</strong>*text*'];
        yield 'text in an earlier emphasis' => ['<p><em>text</em><strong>(note)</strong></p>', '*text*<strong>(note)</strong>'];
        yield 'nested' => ['<p><em>foo <strong>bar.</strong></em>baz</p>', '<em>foo <strong>bar.</strong></em>baz'];
        yield 'stripped tags around' => ['<p><b>Note:</b><span>text</span></p>', '**Note:**text', ['strip_tags' => true]];
        yield 'underscores inside a word' => ['<p>foo<em>bar</em>baz <b>a</b>b</p>', 'foo<em>bar</em>baz <b>a</b>b', ['italic_style' => '_', 'bold_style' => '__']];
        yield 'empty code before text' => ['<p><b>Note:</b><code></code>text</p>', '<b>Note:</b>text'];
        yield 'code with only a comment in it before text' => ['<p><b>Note:</b><code><!-- c --></code>text</p>', '<b>Note:</b>text'];
        yield 'code with only empty code in it before text' => ['<p><b>Note:</b><code><code></code></code>text</p>', '<b>Note:</b>text'];
        yield 'empty emphasis of the other kind before text' => ['<p><b>Note:</b><em><code>' . "\n" . '</code></em>text</p>', '<b>Note:</b>text', ['italic_style' => '_']];
        yield 'dropped comment before text' => ['<p><b>Note:</b><!--drop-->text</p>', '<b>Note:</b>text', ['preserve_comments' => ['keep']]];
        yield 'comment which cannot be kept before text' => ['<p><b>Note:</b><!--a--b-->text</p>', '<b>Note:</b>text', ['preserve_comments' => true]];
        yield 'stripped placeholder link after' => ['<p><b>Note:</b><a name="a">text</a></p>', '<b>Note:</b>text', ['strip_placeholder_links' => true]];
        yield 'inside of a stripped placeholder link' => ['<p>foo<a><em>(bar)</em></a></p>', 'foo<em>(bar)</em>', ['strip_placeholder_links' => true]];

        // These are recognized
        yield 'asterisks inside a word' => ['<p>foo<em>bar</em>baz</p>', 'foo*bar*baz'];
        yield 'whitespace before text' => ['<p><strong>Note:</strong> text</p>', '**Note:** text'];
        yield 'whitespace at the end' => ['<p><strong>Note: </strong>text</p>', '**Note:** text'];
        yield 'nothing around' => ['<p><strong>Note:</strong></p><p>text</p>', "**Note:**\n\ntext"];
        yield 'line break after' => ['<p><strong>Note:</strong><br>text</p>', "**Note:**  \ntext"];
        yield 'punctuation after' => ['<p>(<strong>"a"</strong>)</p>', '(**"a"**)'];
        yield 'link after' => ['<p><strong>Note:</strong><a href="/a">text</a></p>', '**Note:**[text](/a)'];
        yield 'inside of a link' => ['<p>a<a href="/a"><strong>Note:</strong></a>b</p>', 'a[**Note:**](/a)b'];
        yield 'escaped punctuation' => ['<p>*<em>a*</em>.</p>', '\\**a\\**.'];
        yield 'underscores' => ['<p><em>foo</em>, <b>"bar"</b></p>', '_foo_, __"bar"__', ['italic_style' => '_', 'bold_style' => '__']];
        yield 'code with only an element in it after' => ['<p><b>Note:</b><code><i></i></code>text</p>', '**Note:**`<i></i>`text'];
        yield 'emphasis of the other kind after' => ['<p><b>Note:</b><em>text</em></p>', '**Note:**_text_', ['italic_style' => '_']];
        yield 'whitespace in emphasis of the other kind after' => ['<p><b>Note:</b><em> text</em></p>', '**Note:** _text_', ['italic_style' => '_']];
        yield 'preserved comment after' => ['<p><b>Note:</b><!-- keep -->text</p>', '**Note:**<!-- keep -->text', ['preserve_comments' => ['keep']]];
        yield 'placeholder link after' => ['<p><b>Note:</b><a>text</a></p>', '**Note:**<a>text</a>'];
        yield 'inside of a placeholder link' => ['<p>foo<a><em>(bar)</em></a></p>', 'foo<a>*(bar)*</a>'];

        // Only so many levels are looked through, past which the delimiters are used as before
        $nested = static function (int $levels, string $content): string {
            return \str_repeat('<i><b>', $levels) . $content . \str_repeat('</b></i>', $levels);
        };

        yield 'nested in many levels' => ['<p>x' . $nested(5, '.a.') . '</p>', 'x' . $nested(5, '.a.')];
        yield 'nested in too many levels' => ['<p>x' . $nested(6, '.a.') . '</p>', 'x' . $nested(5, '***.a.***')];
    }

    public function testNesting(): void
    {
        $this->assertHtmlGivesMarkdown('<span><span>Test</span></span>', '<span><span>Test</span></span>');
    }

    /**
     * @dataProvider provideTextStartingItemOrQuote
     */
    #[DataProvider('provideTextStartingItemOrQuote')]
    public function testTextStartingItemOrQuote(string $html, string $expected): void
    {
        $this->assertHtmlGivesMarkdown($html, $expected);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideTextStartingItemOrQuote(): iterable
    {
        yield 'bullet' => ['<ul><li>- foo</li><li>+</li></ul>', "- \\- foo\n- \\+"];
        yield 'number' => ['<ul><li>1986. A great year</li><li>2) foo</li></ul>', "- 1986\\. A great year\n- 2\\) foo"];
        yield 'number in an ordered list' => ['<ol><li>1. foo</li></ol>', '1. 1\\. foo'];
        yield 'thematic break' => ['<ul><li>---</li></ul>', '- \\---'];
        yield 'code fence' => ['<ul><li>~~~</li></ul>', '- &#126;&#126;&#126;'];
        yield 'whitespace before' => ["<ul><li>\n  - foo</li></ul>", '- \\- foo'];
        yield 'nested list' => ['<ul><li>foo<ul><li>- bar</li></ul></li></ul>', "- foo\n    - \\- bar"];
        yield 'blockquote' => ['<blockquote>- foo</blockquote>', '> \\- foo'];

        // These don't start anything
        yield 'no marker' => ['<ul><li>-5 degrees</li><li>3.5 kg</li></ul>', "- -5 degrees\n- 3.5 kg"];
        yield 'after other text' => ['<ul><li><b>foo</b> - bar</li></ul>', '- **foo** - bar'];
        yield 'inside of a paragraph' => ['<ul><li><p>- foo</p></li></ul>', '- \\- foo'];
        yield 'after many empty siblings' => ['<ul><li>foo' . \str_repeat('<!-- c -->', 101) . ' bar</li></ul>', '- foo bar'];
        yield 'after many empty siblings in a blockquote' => ['<blockquote>foo' . \str_repeat('<!-- c -->', 101) . ' bar</blockquote>', '> foo bar'];
    }

    public function testScript(): void
    {
        $this->assertHtmlGivesMarkdown("<script>alert('test');</script>", "<script>alert('test');</script>");
    }

    public function testImage(): void
    {
        $this->assertHtmlGivesMarkdown('<img src="/path/img.jpg" alt="alt text" title="Title" />', '![alt text](/path/img.jpg "Title")');
    }

    public function testAnchor(): void
    {
        $this->assertHtmlGivesMarkdown('<a href="http://modernnerd.net">http://modernnerd.net</a>', '<http://modernnerd.net>');
        $this->assertHtmlGivesMarkdown('<a href="http://modernnerd.net" title="Title">Modern Nerd</a>', '[Modern Nerd](http://modernnerd.net "Title")');
        $this->assertHtmlGivesMarkdown('<a href="http://modernnerd.net" title="Title">Modern Nerd</a> <a href="http://modernnerd.net" title="Title">Modern Nerd</a>', '[Modern Nerd](http://modernnerd.net "Title") [Modern Nerd](http://modernnerd.net "Title")');
        $this->assertHtmlGivesMarkdown('<a href="http://modernnerd.net"><h3>Modern Nerd</h3></a>', '[### Modern Nerd](http://modernnerd.net)');
        $this->assertHtmlGivesMarkdown('The <a href="http://modernnerd.net">Modern Nerd </a>(MN)', 'The [Modern Nerd ](http://modernnerd.net)(MN)');
        $this->assertHtmlGivesMarkdown('<a href="http://modernnerd.net/" title="Title"><img src="/path/img.jpg" alt="alt text" title="Title"/></a>', '[![alt text](/path/img.jpg "Title")](http://modernnerd.net/ "Title")');
        $this->assertHtmlGivesMarkdown('<a href="http://modernnerd.net/" title="Title"><img src="/path/img.jpg" alt="alt text" title="Title"/> Test</a>', '[![alt text](/path/img.jpg "Title") Test](http://modernnerd.net/ "Title")');

        // Placeholder links and fragment identifiers
        $this->assertHtmlGivesMarkdown('<a>Test</a>', '<a>Test</a>');
        $this->assertHtmlGivesMarkdown('<a href="">Test</a>', '<a href="">Test</a>');
        $this->assertHtmlGivesMarkdown('<a href="#nerd" title="Title">Test</a>', '[Test](#nerd "Title")');
        $this->assertHtmlGivesMarkdown('<a href="#nerd">Test</a>', '[Test](#nerd)');

        // Strip placeholder links
        $this->assertHtmlGivesMarkdown('<a>Test</a>', 'Test', ['strip_placeholder_links' => true]);
        $this->assertHtmlGivesMarkdown('<a href="">Test</a>', 'Test', ['strip_placeholder_links' => true]);
        $this->assertHtmlGivesMarkdown('<a href="#nerd" title="Title">Test</a>', '[Test](#nerd "Title")', ['strip_placeholder_links' => true]);
        $this->assertHtmlGivesMarkdown('<a href="#nerd">Test</a>', '[Test](#nerd)', ['strip_placeholder_links' => true]);

        // Autolinking
        $this->assertHtmlGivesMarkdown('<a href="test">test</a>', '[test](test)');
        $this->assertHtmlGivesMarkdown('<a href="google.com">google.com</a>', '[google.com](google.com)');
        $this->assertHtmlGivesMarkdown('<a href="https://www.google.com">https://www.google.com</a>', '<https://www.google.com>');
        $this->assertHtmlGivesMarkdown('<a href="ftp://files.example.com">ftp://files.example.com</a>', '<ftp://files.example.com>');
        $this->assertHtmlGivesMarkdown('<a href="https://example.com/?a=1&amp;b=2">https://example.com/?a=1&amp;b=2</a>', '<https://example.com/?a=1&b=2>');
        $this->assertHtmlGivesMarkdown('<a href="https://example.com/?a=1&b=foo%2Fbar">https://example.com/?a=1&amp;b=foo/bar</a>', '<https://example.com/?a=1&b=foo%2Fbar>');
        $this->assertHtmlGivesMarkdown('<a href="https://example.com/caf%C3%A9">https://example.com/café</a>', '<https://example.com/caf%C3%A9>');
        $this->assertHtmlGivesMarkdown('<a href="https://example.com/a b">https://example.com/a b</a>', '<https://example.com/a%20b>');
        $this->assertHtmlGivesMarkdown('<a href="https://example.com/a%2fb">https://example.com/a%2Fb</a>', '<https://example.com/a%2fb>');
        $this->assertHtmlGivesMarkdown('<a href="https://example.com/?q=a+b">https://example.com/?q=a b</a>', '[https://example.com/?q=a b](https://example.com/?q=a+b)');
        $this->assertHtmlGivesMarkdown('<a href="https://example.com/&lt;b&gt;">https://example.com/&lt;b&gt;</a>', '<https://example.com/%3Cb%3E>');
        $this->assertHtmlGivesMarkdown('<a href="https://example.com/a_b*c">https://example.com/a_b*c</a>', '<https://example.com/a_b%2Ac>');
        $this->assertHtmlGivesMarkdown('<a href="https://example.com/a%5Fb">https://example.com/a_b</a>', '<https://example.com/a%5Fb>');
        $this->assertHtmlGivesMarkdown('<a href="https://example.com/a%5C_b">https://example.com/a_b</a>', '[https://example.com/a\\_b](https://example.com/a%5C_b)');
        $this->assertHtmlGivesMarkdown('<a href="https://example.com/%26lt;b%26gt;">https://example.com/&lt;b&gt;</a>', '[https://example.com/&lt;b&gt;](https://example.com/%26lt;b%26gt;)');
        $this->assertHtmlGivesMarkdown('<a href="https://example.com/%2Afoo%2A">https://example.com/<em>foo</em></a>', '[https://example.com/*foo*](https://example.com/%2Afoo%2A)');
        $this->assertHtmlGivesMarkdown('<a href="https://example.com/a%20%20%0Ab">https://example.com/a<br>b</a>', '[https://example.com/a  ' . "\n" . 'b](https://example.com/a%20%20%0Ab)');
        $this->assertHtmlGivesMarkdown('<a href="https://example.com/a%0Ab">https://example.com/a<br>b</a>', '[https://example.com/a' . "\n" . 'b](https://example.com/a%0Ab)', ['hard_break' => true]);
        $this->assertHtmlGivesMarkdown('<a href="https://example.com/%60">https://example.com/`</a>', '<https://example.com/%60>');
        $this->assertHtmlGivesMarkdown('<a href="https://example.com/%26%2396;">https://example.com/`</a>', '[https://example.com/&#96;](https://example.com/%26%2396;)');
        $this->assertHtmlGivesMarkdown('<a href="https://example.com/&amp;%2396;">https://example.com/&amp;#96;</a>', '<https://example.com/&%2396;>');
        $this->assertHtmlGivesMarkdown('<a href="mailto:test@example.com">test@example.com</a>', '<test@example.com>');
        $this->assertHtmlGivesMarkdown('<a href="mailto:test+foo@example.bar-baz.com">test+foo@example.bar-baz.com</a>', '<test+foo@example.bar-baz.com>');

        // Autolinking can be toggled off
        $this->assertHtmlGivesMarkdown('<a href="https://www.google.com">https://www.google.com</a>', '[https://www.google.com](https://www.google.com)', ['use_autolinks' => false]);
        $this->assertHtmlGivesMarkdown('<a href="https://www.google.com">Google</a>', '[Google](https://www.google.com)', ['use_autolinks' => false]);
        $this->assertHtmlGivesMarkdown('<a href="google.com">google.com</a>', '[google.com](google.com)', ['use_autolinks' => false]);
        $this->assertHtmlGivesMarkdown('<a href="mailto:test@example.com">test@example.com</a>', '[test@example.com](mailto:test@example.com)', ['use_autolinks' => false]);
    }

    public function testZeroLinkDestination(): void
    {
        $this->assertHtmlGivesMarkdown('<a href="0">Test</a>', '[Test](0)');
        $this->assertHtmlGivesMarkdown('<a href="0" title="Title">Test</a>', '[Test](0 "Title")');
        $this->assertHtmlGivesMarkdown('<a href="0">Test</a>', '[Test](0)', ['strip_placeholder_links' => true]);
        $this->assertHtmlGivesMarkdown('<a href="0" title="Title">Test</a>', '[Test](0 "Title")', ['strip_placeholder_links' => true]);
    }

    /**
     * @dataProvider provideAutolinksWhereMarkdownMightNotBeParsed
     *
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideAutolinksWhereMarkdownMightNotBeParsed')]
    public function testNoAutolinksWhereMarkdownMightNotBeParsed(string $html, string $expected, array $options = [], bool $hasTableConverter = false): void
    {
        $url   = 'https://example.com/a';
        $email = 'me@example.com';

        $converters = $hasTableConverter ? [new TableConverter()] : [];
        $this->assertHtmlGivesMarkdown(\str_replace('%', '<a href="' . $url . '">' . $url . '</a>', $html), \str_replace('%', '[' . $url . '](' . $url . ')', $expected), $options, $converters);
        $this->assertHtmlGivesMarkdown(\str_replace('%', '<a href="mailto:' . $email . '">' . $email . '</a>', $html), \str_replace('%', '[' . $email . '](mailto:' . $email . ')', $expected), $options, $converters);
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2?: array<string, mixed>, 3?: bool}>
     */
    public static function provideAutolinksWhereMarkdownMightNotBeParsed(): iterable
    {
        yield 'div' => ['<div>%</div>', '<div>%</div>'];
        yield 'section' => ['<section>%</section>', '<section>%</section>'];
        yield 'inline tag in a div' => ['<div><span>%</span></div>', '<div><span>%</span></div>'];
        yield 'first paragraph in a div' => ['<div><p>%</p></div>', "<div>%\n\n</div>"];
        yield 'atx heading in a div' => ['<div><h3>%</h3></div>', "<div>### %\n\n</div>"];
        yield 'div in a list item' => ['<ul><li><div>%</div></li></ul>', '- <div>%</div>'];
        yield 'div in a blockquote' => ['<blockquote><div>%</div></blockquote>', '> <div>%</div>'];
        yield 'after a div' => ['<div>a</div>%', '<div>a</div>%'];
        yield 'paragraph after a div' => ['<div>a</div><p>%</p>', '<div>a</div>%'];
        yield 'inline tag alone on its line' => ['<span><br>%</span>', "<span>  \n%</span>"];
        yield 'after a comment' => ['<!-- c -->%', '<!-- c -->%', ['preserve_comments' => true]];
        yield 'past the nesting limit' => [\str_repeat('<blockquote>', 33) . '<div>%</div>' . \str_repeat('</blockquote>', 33), \str_repeat('> ', 32) . '<div>%</div>'];
        yield 'table without a converter' => ['<table><tr><td>%</td></tr></table>', '<table><tr><td>%</td></tr></table>'];
        yield 'table with a converter, containing a div' => ['<table><tr><td><div>%</div></td></tr></table>', "| <div>%</div> |\n|---|", [], true];
    }

    /**
     * @dataProvider provideAutolinksWhereMarkdownIsParsed
     *
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideAutolinksWhereMarkdownIsParsed')]
    public function testAutolinksWhereMarkdownIsParsed(string $html, string $expected, array $options = [], bool $hasTableConverter = false): void
    {
        $link = '<a href="https://example.com/a">https://example.com/a</a>';
        $this->assertHtmlGivesMarkdown(\str_replace('%', $link, $html), \str_replace('%', '<https://example.com/a>', $expected), $options, $hasTableConverter ? [new TableConverter()] : []);
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2?: array<string, mixed>, 3?: bool}>
     */
    public static function provideAutolinksWhereMarkdownIsParsed(): iterable
    {
        yield 'inline tag' => ['<p>a <span>%</span></p>', 'a <span>%</span>'];
        yield 'after a blank line in a div' => ['<div><p>a</p><p>%</p></div>', "<div>a\n\n%\n\n</div>"];
        yield 'list in a div' => ['<div><ul><li>%</li></ul></div>', "<div>\n\n- %\n\n</div>"];
        yield 'second paragraph after a div' => ['<div>a</div><p>b</p><p>%</p>', "<div>a</div>b\n\n%"];
        yield 'stripped div' => ['<div>%</div>', '%', ['strip_tags' => true]];
        yield 'table with a converter' => ['<table><tr><td>%</td></tr></table>', "| % |\n|---|", [], true];
    }

    /**
     * @dataProvider provideUrlsWhichCouldBeTakenForAttributes
     */
    #[DataProvider('provideUrlsWhichCouldBeTakenForAttributes')]
    public function testUrlsWhichCouldBeTakenForAttributesAreNeverAutolinked(string $url, string $text): void
    {
        $this->assertHtmlGivesMarkdown('<p><a href="' . $url . '">' . $text . '</a></p>', '[' . $text . '](' . $url . ')');
    }

    /**
     * @return iterable<array{string, string}>
     */
    public static function provideUrlsWhichCouldBeTakenForAttributes(): iterable
    {
        $urls = [
            'https://autofocus/contenteditable/onfocus=document.title=1',
            'https://example.com/ONFOCUS=1',
            'https://example.com/?a/onfocus=1',
            'https://example.com/style=color:red',
            "https://example.com/?a='b'onfocus=1",
        ];
        foreach ($urls as $url) {
            yield [$url, $url];
        }

        yield ['mailto:a/onfocus=b@example.com', 'a/onfocus=b@example.com'];
    }

    public function testQueryStringsAreStillAutolinked(): void
    {
        $this->assertHtmlGivesMarkdown('<p><a href="https://example.com/a/?b=c/d#e=f">https://example.com/a/?b=c/d#e=f</a></p>', '<https://example.com/a/?b=c/d#e=f>');
        $this->assertHtmlGivesMarkdown("<p><a href=\"https://example.com/it's\">https://example.com/it's</a></p>", "<https://example.com/it's>");
    }

    public function testNoAutolinksInHtmlConvertedByAConverterForRawHtml(): void
    {
        $converter = new HtmlConverter();
        $converter->getEnvironment()->addConverter(new class ($converter) implements ConverterInterface {
            /** @var HtmlConverter */
            private $converter;

            public function __construct(HtmlConverter $converter)
            {
                $this->converter = $converter;
            }

            public function convert(ElementInterface $element): string
            {
                return $this->converter->convert('<a href="https://example.com/">https://example.com/</a>');
            }

            /**
             * @return string[]
             */
            public function getSupportedTags(): array
            {
                return ['custom'];
            }
        });

        $this->assertSame('<div>[https://example.com/](https://example.com/)</div>', $converter->convert('<div><custom>x</custom></div>'));
        $this->assertSame('<https://example.com/>', $converter->convert('<custom>x</custom>'));
    }

    public function testHorizontalRule(): void
    {
        $this->assertHtmlGivesMarkdown('<hr>', '---');
        $this->assertHtmlGivesMarkdown('<hr/>', '---');
        $this->assertHtmlGivesMarkdown('<hr />', '---');
        $this->assertHtmlGivesMarkdown('<hr  />', '---');
        $this->assertHtmlGivesMarkdown('<p>Test</p><hr>', "Test\n\n---");
    }

    public function testLists(): void
    {
        $this->assertHtmlGivesMarkdown('<ul><li>Item A</li><li>Item B</li><li>Item C</li></ul>', "- Item A\n- Item B\n- Item C");
        $this->assertHtmlGivesMarkdown('<ul><li>   Item A</li><li>   Item B</li></ul>', "- Item A\n- Item B");
        $this->assertHtmlGivesMarkdown('<ul><li>  <h3> Item A</h3><p>Description</p></li><li>   Item B</li></ul>', "- ###  Item A\n    \n    Description\n- Item B");
        $this->assertHtmlGivesMarkdown('<ul><li>First</li><li>Second</li></ul>', "* First\n* Second", ['list_item_style' => '*']);
        $this->assertHtmlGivesMarkdown('<ol><li>Item A</li><li>Item B</li></ol>', "1. Item A\n2. Item B");
        $this->assertHtmlGivesMarkdown("<ol>\n    <li>Item A</li>\n    <li>Item B</li>\n</ol>", "1. Item A\n2. Item B");
        $this->assertHtmlGivesMarkdown('<ol><li>   Item A</li><li>   Item B</li></ol>', "1. Item A\n2. Item B");
        $this->assertHtmlGivesMarkdown('<ol><li>  <h3> Item A</h3><p>Description</p></li><li>   Item B</li></ol>', "1. ###  Item A\n    \n    Description\n2. Item B");
        $this->assertHtmlGivesMarkdown('<ol start="120"><li>Item A</li><li>Item B</li></ol>', "120. Item A\n121. Item B");
        $this->assertHtmlGivesMarkdown('<ol start="0"><li>Item A</li><li>Item B</li></ol>', "0. Item A\n1. Item B");
        $this->assertHtmlGivesMarkdown('<ul><li>first item of first list</li><li>second item of first list</li></ul><ul><li>first item of second list</li></ul>', "- first item of first list\n- second item of first list\n\n* first item of second list", ['list_item_style_alternate' => '*']);
    }

    public function testNestedLists(): void
    {
        $this->assertHtmlGivesMarkdown('<ul><li>Item A</li><li>Item B<ul><li>Nested A</li><li>Nested B</li></ul></li><li>Item C</li></ul>', "- Item A\n- Item B\n    - Nested A\n    - Nested B\n- Item C");
        $this->assertHtmlGivesMarkdown('<ul><li>   Item A<ol><li>Nested A</li></ol></li><li>   Item B</li></ul>', "- Item A\n    1. Nested A\n- Item B");
        $this->assertHtmlGivesMarkdown('<ol><li>Item A<ul><li>Nested A</li></ul></li><li>Item B</li></ol>', "1. Item A\n    - Nested A\n2. Item B");
    }

    public function testComplexNestedLists(): void
    {
        $this->assertHtmlGivesMarkdown("<ul>\n<li>Item A</li>\n<li>Item B\n<ul>\n<li>Nested A</li>\n<li>Nested B\n<ul>\n<li>Subnested A</li>\n<li>Subnested B</li>\n</ul>\n</li>\n</ul>\n</li>\n<li>Item C</li>\n</ul>", "- Item A\n- Item B \n    - Nested A\n    - Nested B \n        - Subnested A\n        - Subnested B\n- Item C");
        $this->assertHtmlGivesMarkdown("<ul>\n<li>Item A</li>\n<li><h2>Item B</h2>\n<p>Paragraph Item B</p>\n<ul>\n<li>Nested A</li>\n<li>Nested B\n<ul>\n<li>Subnested A</li>\n<li>Subnested B</li>\n</ul>\n</li>\n</ul>\n</li>\n<li>Item C</li>\n</ul>", "* Item A\n* ## Item B\n    \n    Paragraph Item B\n    \n    * Nested A\n    * Nested B \n        * Subnested A\n        * Subnested B\n* Item C", ['list_item_style' => '*', 'header_style' => 'atx']);
        $this->assertHtmlGivesMarkdown("<ul>\n<li>Item A</li>\n<li><h2>Item B</h2>\n<p>Paragraph Item B</p>\n<ul>\n<li>Nested A</li>\n<li><h2>Nested B</h2>\n<p>Paragraph Nested B</p>\n<ul>\n<li>Subnested A</li>\n<li>Subnested B\n<ul>\n<li>Subsubnested A</li>\n<li><h2>Subsubnested B</h2>\n<p>Paragraph Subsubnested B</p>\n<ul>\n<li>Subsubsubnested A</li>\n<li>Subsubsubnested B</li>\n</ul>\n</li>\n</ul>\n</li>\n</ul>\n</li>\n</ul>\n</li>\n<li>Item C</li>\n</ul>", "* Item A\n* ## Item B\n    \n    Paragraph Item B\n    \n    * Nested A\n    * ## Nested B\n        \n        Paragraph Nested B\n        \n        * Subnested A\n        * Subnested B \n            * Subsubnested A\n            * ## Subsubnested B\n                \n                Paragraph Subsubnested B\n                \n                * Subsubsubnested A\n                * Subsubsubnested B\n* Item C", ['list_item_style' => '*', 'header_style' => 'atx']);
        $this->assertHtmlGivesMarkdown("<ul>\n<li>Item A</li>\n<li>Item B\n<ul>\n<li>Nested A</li>\n<li>Nested B\n<ul>\n<li>Subnested A</li>\n<li>Subnested B\n<ul>\n<li>Subsubnested A</li>\n<li>Subsubnested B                                            \n<ul>\n<li>Subsubsubnested A</li>\n<li>Subsubsubnested B</li>\n</ul>\n</li>\n</ul>\n</li>\n</ul>\n</li>\n</ul>\n</li>\n<li>Item C</li>\n</ul>", "* Item A\n* Item B \n    * Nested A\n    * Nested B \n        * Subnested A\n        * Subnested B \n            * Subsubnested A\n            * Subsubnested B \n                * Subsubsubnested A\n                * Subsubsubnested B\n* Item C", ['list_item_style' => '*', 'header_style' => 'atx']);
    }

    public function testNestedListAfterParagraphHasOneBlankLineBeforeIt(): void
    {
        $this->assertHtmlGivesMarkdown('<ul><li><p>Item A</p><ul><li>Nested A</li></ul></li></ul>', "- Item A\n    \n    - Nested A");
        $this->assertHtmlGivesMarkdown("<ol>\n<li>\n<p>Item A</p>\n\n<ol>\n<li>\n<p>Nested A</p>\n\n<ol>\n<li><p>Subnested A</p></li>\n</ol>\n</li>\n<li><p>Nested B</p></li>\n</ol>\n</li>\n<li><p>Item B</p></li>\n</ol>", "1. Item A\n    \n    1. Nested A\n        \n        1. Subnested A\n    2. Nested B\n2. Item B");
        $this->assertHtmlGivesMarkdown('<ul><li><p>Item A</p>Text<ul><li>Nested A</li></ul></li></ul>', "- Item A\n    \n    Text\n    - Nested A");
    }

    public function testListItemsAreNumberedByWhatWasOutputBeforeThem(): void
    {
        $this->assertHtmlGivesMarkdown('<ol><!-- c --><li>A</li><span></span><li>B</li>text<li>C</li></ol>', "1. A\n<span></span>\n\n3. B\ntext\n\n5. C");
        $this->assertHtmlGivesMarkdown('<ol><li>A</li><em>x</em><li>B</li><em>y</em><li>C</li></ol>', "1. A\n*x*\n\n3. B\n*y*\n\n5. C");
        $this->assertHtmlGivesMarkdown('<ol><li>A</li><em>x</em><li>B</li><em>y</em><li>C</li></ol>', "1. A\n2. B\n3. C", ['remove_nodes' => 'em']);
        $this->assertHtmlGivesMarkdown("<ol>\n<li>A</li>\n\n<li>B<ol><li>N1</li> <li>N2</li></ol></li>\n<li>C</li></ol>", "1. A\n2. B\n    1. N1\n    2. N2\n3. C");
        $this->assertHtmlGivesMarkdown('<ul><li>A<ul><li>N1</li><li>N2</li></ul></li><li>B</li></ul><ul><li>C</li><li>D</li></ul>', "- A\n    * N1\n    * N2\n- B\n\n* C\n* D", ['list_item_style_alternate' => '*']);
    }

    /**
     * @dataProvider provideManySiblings
     */
    #[DataProvider('provideManySiblings')]
    public function testManySiblingsDoNotTakeDisproportionatelyLong(int $count, string $before, string $repeated, string $after, string $expectedEnd): void
    {
        $html = $before . \str_repeat($repeated, $count) . $after;

        $start    = \microtime(true);
        $markdown = (new HtmlConverter())->convert($html);
        $elapsed  = \microtime(true) - $start;

        $this->assertStringEndsWith($expectedEnd, $markdown);

        // Each of these took several times longer than this when the time taken grew with the square of the count
        $this->assertLessThan(10, $elapsed);
    }

    /**
     * @return iterable<string, array{int, string, string, string, string}>
     */
    public static function provideManySiblings(): iterable
    {
        yield 'ordered list items' => [10000, '<ol>', '<li>x</li>', '</ol>', "\n10000. x"];
        yield 'nested list items' => [10000, '<ul><li><ul>', '<li>x</li>', '</ul></li></ul>', "\n    - x"];
        yield 'preformatted blocks' => [10000, '', '<pre><code>x</code></pre>', '', "\n\n```\nx\n```"];
        yield 'preserved tags' => [30000, '<p>', '<span>x</span> ', '</p>', ' <span>x</span>'];
        yield 'code spans' => [30000, '<p>', '<code>x</code> ', '</p>', ' `x`'];
        yield 'non-breaking spaces' => [30000, '<p>a', '<em>&nbsp;</em>', 'b</p>', "\u{00A0}b"];
        yield 'a run of non-breaking spaces' => [100000, '<p><em>a', '&nbsp;', 'b</em> c&nbsp;</p>', "\u{00A0}b* c"];
        yield 'long emphasis' => [1000000, '<p><em>&nbsp;', 'a', '&nbsp;</em> b</p>', "a*\u{00A0} b"];
    }

    public function testListLikeThingsWhichArentLists(): void
    {
        $this->assertHtmlGivesMarkdown('<p>120.<p>', '120\.');
        $this->assertHtmlGivesMarkdown('<p>120. <p>', '120\.');
        $this->assertHtmlGivesMarkdown('<p>120.00<p>', '120.00');
        $this->assertHtmlGivesMarkdown('<p>120.00 USD<p>', '120.00 USD');
    }

    public function testZeroTableCaptionAtTop(): void
    {
        $this->assertHtmlGivesMarkdown(
            '<table><caption>0</caption><tr><th>A</th></tr></table><table><tr><th>B</th></tr></table>',
            "0\n\n| A |\n|---|\n\n| B |\n|---|",
            ['table_caption_side' => 'top'],
            [new TableConverter()]
        );
    }

    public function testZeroTableCaptionAtBottom(): void
    {
        $this->assertHtmlGivesMarkdown(
            '<table><caption>0</caption><tr><th>A</th></tr></table><table><tr><th>B</th></tr></table>',
            "| A |\n|---|\n\n0\n\n| B |\n|---|",
            ['table_caption_side' => 'bottom'],
            [new TableConverter()]
        );
    }

    public function testTables(): void
    {
        $opt  = [];
        $conv = [new TableConverter()];
        $this->assertHtmlGivesMarkdown('<table><tr><th>A</th></tr></table>', "| A |\n|---|", $opt, $conv);
        $this->assertHtmlGivesMarkdown('<table><tr><td>A</td></tr></table>', "| A |\n|---|", $opt, $conv);
        $this->assertHtmlGivesMarkdown('<table><tr><th>A</th><th>B</th></tr><tr><td>a</td><td>b</td></tr><tr><td>c</td><td>d</td></tr></table>', "| A | B |\n|---|---|\n| a | b |\n| c | d |", $opt, $conv);
        $this->assertHtmlGivesMarkdown('<table><tr><th>A</th><th>B</th></tr><tr><td>a</td><td><code>foo</code></td></tr></table>', "| A | B |\n|---|---|\n| a | `foo` |", $opt, $conv);
        $this->assertHtmlGivesMarkdown('<table><tr><th>A</th><th>B</th></tr><tr><td>a</td><td><em>foo</em>bar</td></tr></table>', "| A | B |\n|---|---|\n| a | *foo*bar |", $opt, $conv);
        $this->assertHtmlGivesMarkdown('<table><tr><th>A</th><th>B</th></tr><tr><td>a</td><td><p>foo</p>bar</td></tr></table>', "| A | B |\n|---|---|\n| a | foo  bar |", $opt, $conv);
        $this->assertHtmlGivesMarkdown('<table><tr><td><a href="http://example.com">link</a></td></tr></table>', "| [link](http://example.com) |\n|---|", $opt, $conv);
        $this->assertHtmlGivesMarkdown('<table><tr><th>A</th></tr><tr><td>a | b</td></tr></table>', "| A |\n|---|\n| a \\| b |", $opt, $conv);
        $this->assertHtmlGivesMarkdown('<table><tr><th>A</th></tr><tr><td>a | b</td></tr></table>', "| A |\n|---|\n| a ][ b |", ['table_pipe_escape' => ']['], $conv);
        $this->assertHtmlGivesMarkdown('<table><tr><th>A</th></tr><tr><td><a href="https://example.com/a|b">https://example.com/a|b</a></td></tr></table>', "| A |\n|---|\n| [https://example.com/a&#124;b](https://example.com/a&#124;b) |", ['table_pipe_escape' => '&#124;'], $conv);
        $this->assertHtmlGivesMarkdown('<table><caption>Cap</caption><tr><th>A</th></tr></table>', "Cap\n\n| A |\n|---|", ['table_caption_side' => 'top'], $conv);
        $this->assertHtmlGivesMarkdown('<table><caption>Cap</caption><tr><th>A</th></tr></table>', "| A |\n|---|\n\nCap", ['table_caption_side' => 'bottom'], $conv);
        $this->assertHtmlGivesMarkdown('<table><caption>Cap</caption><tr><th>A</th></tr></table>', "| A |\n|---|", ['table_caption_side' => null], $conv);
        $this->assertHtmlGivesMarkdown('<table><tr><th align="left">A</th></tr></table>', "| A |\n|:--|", $opt, $conv);
        $this->assertHtmlGivesMarkdown('<table><tr><th align="right">A</th></tr></table>', "| A |\n|--:|", $opt, $conv);
        $this->assertHtmlGivesMarkdown('<table><tr><th align="center">A</th></tr></table>', "| A |\n|:-:|", $opt, $conv);
        $this->assertHtmlGivesMarkdown('<table><tr><th align="wrong">A</th></tr></table>', "| A |\n|---|", $opt, $conv);
        $html = <<<'EOT'
<table>
    <colgroup>
        <col>
        <col span="2" class="batman">
        <col span="2" class="flash">
    </colgroup>
    <thead>
        <tr>
            <td> </td>
            <th scope="col">Batman</th>
            <th scope="col">Robin</th>
            <th scope="col">The Flash</th>
            <th scope="col">Kid Flash</th>
        </tr>
    </thead>
    <tr>
        <th scope="row">Skill</th>
        <td>Smarts</td>
        <td>Dex, acrobat</td>
        <td>Super speed</td>
        <td>Super speed</td>
    </tr>
</table>
EOT;
        $this->assertHtmlGivesMarkdown($html, "|  | Batman | Robin | The Flash | Kid Flash |\n|---|---|---|---|---|\n| Skill | Smarts | Dex, acrobat | Super speed | Super speed |", $opt, $conv);
    }

    public function testCodeSamples(): void
    {
        $this->assertHtmlGivesMarkdown('<code>&lt;p&gt;Some sample HTML&lt;/p&gt;</code>', '`<p>Some sample HTML</p>`');
        $this->assertHtmlGivesMarkdown("<code>\n&lt;p&gt;Some sample HTML&lt;/p&gt;\n&lt;p&gt;And another line&lt;/p&gt;\n</code>", '`<p>Some sample HTML</p><p>And another line</p>`');
        $this->assertHtmlGivesMarkdown('<code>`</code>', '`` ` ``');
        $this->assertHtmlGivesMarkdown('<code>test</code>', '`test`');
        $this->assertHtmlGivesMarkdown('<code>test `` test</code>', '`test `` test`');
        $this->assertHtmlGivesMarkdown('<code>test` `test</code>', '``test` `test``');
        $this->assertHtmlGivesMarkdown("<p><code>\n&lt;p&gt;Some sample HTML&lt;/p&gt;\n&lt;p&gt;And another line&lt;/p&gt;\n</code></p><p>Paragraph after code.</p>", "`<p>Some sample HTML</p><p>And another line</p>`\n\nParagraph after code.");
        $this->assertHtmlGivesMarkdown("<p><code>\n#sidebar h1 {\n    font-size: 1.5em;\n    font-weight: bold;\n}\n</code></p>", '`#sidebar h1 {    font-size: 1.5em;    font-weight: bold;}`');
        $this->assertHtmlGivesMarkdown("<p><code>#sidebar h1 {\n    font-size: 1.5em;\n    font-weight: bold;\n}\n</code></p>", '`#sidebar h1 {    font-size: 1.5em;    font-weight: bold;}`');
        $this->assertHtmlGivesMarkdown('<pre><code>&lt;p&gt;Some sample HTML&lt;/p&gt;</code></pre>', "```\n<p>Some sample HTML</p>\n```");
        $this->assertHtmlGivesMarkdown('<pre><code class="language-php">&lt;?php //Some php code ?&gt;</code></pre>', "```php\n<?php //Some php code ?>\n```");
        $this->assertHtmlGivesMarkdown("<pre><code class=\"language-php\">&lt;?php //Some multiline php code\n\$myVar = 2; ?&gt;</code></pre>", "```php\n<?php //Some multiline php code\n\$myVar = 2; ?>\n```");
        $this->assertHtmlGivesMarkdown("<pre><code>&lt;p&gt;Multiline HTML&lt;/p&gt;\n&lt;p&gt;Here's the second line&lt;/p&gt;</code></pre>", "```\n<p>Multiline HTML</p>\n<p>Here's the second line</p>\n```");
        $this->assertHtmlGivesMarkdown("<pre><code>&lt;p&gt;Multiline HTML&lt;/p&gt;\n&lt;p&gt;Here's the second line&lt;/p&gt;</code></pre>\n<p>line</p>", "```\n<p>Multiline HTML</p>\n<p>Here's the second line</p>\n```\n\nline");
        $this->assertHtmlGivesMarkdown("<pre><code>a\nb\n</code></pre>", "```\na\nb\n```");
        $this->assertHtmlGivesMarkdown("<pre><code class=\"language-php\">a\r\n</code></pre>", "```php\na\n```");
        $this->assertHtmlGivesMarkdown("<pre><code>a\n\n</code></pre>", "```\na\n\n```");
        $this->assertHtmlGivesMarkdown('<pre><code></code></pre>', "```\n```");
        $this->assertHtmlGivesMarkdown("<ul><li><pre><code>a\n</code></pre></li></ul>", "- ```\n    a\n    ```");
        $this->assertHtmlGivesMarkdown("<blockquote><pre><code>a\n</code></pre></blockquote>", "> ```\n> a\n> ```");
    }

    public function testCodeBlockLanguageClassPrefix(): void
    {
        $this->assertHtmlGivesMarkdown('<pre><code class="no-language-detection language-php">a</code></pre>', "```php\na\n```");
        $this->assertHtmlGivesMarkdown('<pre><code class="language-example-language-name">a</code></pre>', "```example-language-name\na\n```");
    }

    public function testPreformat(): void
    {
        $this->assertHtmlGivesMarkdown("<pre>test\ntest\r\ntest</pre>", "```\ntest\ntest\ntest\n```");
        $this->assertHtmlGivesMarkdown("<pre>test\ntest\r\ntest\n</pre>", "```\ntest\ntest\ntest\n```");
        $this->assertHtmlGivesMarkdown("<pre>test\n\ttab\r\n</pre>", "```\ntest\n\ttab\n```");
        $this->assertHtmlGivesMarkdown('<pre>  one line with spaces  </pre>', "```\n  one line with spaces  \n```");
        $this->assertHtmlGivesMarkdown('<pre></pre>', "```\n```");
        $this->assertHtmlGivesMarkdown('<pre></pre><pre></pre>', "```\n```\n\n```\n```");
        $this->assertHtmlGivesMarkdown("<pre>\n</pre>", "```\n```");
        $this->assertHtmlGivesMarkdown("<pre>foo\n</pre>", "```\nfoo\n```");
        $this->assertHtmlGivesMarkdown("<pre>\nfoo</pre>", "```\nfoo\n```");
        $this->assertHtmlGivesMarkdown("<pre>\nfoo\n</pre>", "```\nfoo\n```");
        $this->assertHtmlGivesMarkdown("<pre>\r\nfoo</pre>", "```\nfoo\n```");
        $this->assertHtmlGivesMarkdown("<pre>\n\nfoo</pre>", "```\n\nfoo\n```");
        $this->assertHtmlGivesMarkdown("<pre>\n\n</pre>", "```\n\n```");
        $this->assertHtmlGivesMarkdown("<pre>\n\n\n</pre>", "```\n\n\n```");
        $this->assertHtmlGivesMarkdown("<pre>\n</pre><pre>\n</pre>", "```\n```\n\n```\n```");
        $this->assertHtmlGivesMarkdown("<pre>one\ntwo\r\nthree</pre>\n<p>line</p>", "```\none\ntwo\nthree\n```\n\nline");
        $this->assertHtmlGivesMarkdown("<pre class='some-class'>test with attributes</pre>", "```\ntest with attributes\n```");
    }

    public function testCodeContainingTextWhichLooksLikeItsOwnTags(): void
    {
        $this->assertHtmlGivesMarkdown('<pre>a &lt;/pre&gt; b</pre>', "```\na </pre> b\n```");
        $this->assertHtmlGivesMarkdown('<pre>x &lt;pre foo y</pre>', "```\nx <pre foo y\n```");
        $this->assertHtmlGivesMarkdown('<pre><code>a &lt;/code&gt; b</code></pre>', "```\na </code> b\n```");
        $this->assertHtmlGivesMarkdown('<pre><code>a &lt;/pre&gt; b</code></pre>', "```\na </pre> b\n```");
        $this->assertHtmlGivesMarkdown('<p><code>a &lt;code x&gt; b</code></p>', '`a <code x> b`');
        $this->assertHtmlGivesMarkdown('<div><code>a &lt;/code&gt; b</code></div>', '<div><code>a &#60;&#47;code&#62; b</code></div>');
        $this->assertHtmlGivesMarkdown('<pre class="a>b">x</pre>', "```\nx\n```");
        $this->assertHtmlGivesMarkdown('<p><code class="a>b">x</code></p>', '`x`');
    }

    /**
     * @see https://github.com/thephpleague/html-to-markdown/issues/254
     */
    public function testCodeContainingTextWhichLooksLikeDocumentTags(): void
    {
        $this->assertHtmlGivesMarkdown('<pre><code>&lt;/body&gt;</code></pre>', "```\n</body>\n```");
        $this->assertHtmlGivesMarkdown('<pre><code>&lt;/html&gt;</code></pre>', "```\n</html>\n```");
        $this->assertHtmlGivesMarkdown('<pre><code>&lt;/head&gt;&lt;/body&gt;&lt;/html&gt;</code></pre>', "```\n</head></body></html>\n```");
        $this->assertHtmlGivesMarkdown('<pre><code>&lt;html&gt;&lt;body&gt;</code></pre>', "```\n<html><body>\n```");
        $this->assertHtmlGivesMarkdown('<p>a <code>&lt;/body&gt;&lt;/html&gt;</code></p>', 'a `</body></html>`');
        $this->assertHtmlGivesMarkdown('<pre><code>&lt;!DOCTYPE html&gt;</code></pre>', "```\n<!DOCTYPE html>\n```");
        $this->assertHtmlGivesMarkdown('<!DOCTYPE html><pre><code>&lt;!DOCTYPE html&gt;&lt;/html&gt;</code></pre>', "```\n<!DOCTYPE html></html>\n```");
        $this->assertHtmlGivesMarkdown('<p>Use <code>&lt;!DOCTYPE html</code> first.</p><p>a &gt; b</p>', "Use `<!DOCTYPE html` first.\n\na &gt; b");
        $this->assertHtmlGivesMarkdown('<p>x</p><!-- </body> -->', "x\n\n<!-- </body> -->", ['preserve_comments' => true]);
    }

    public function testNestedCode(): void
    {
        $this->assertHtmlGivesMarkdown('<pre><pre>a</pre></pre>', "```\na\n```");
        $this->assertHtmlGivesMarkdown('<pre><pre></pre></pre>', "```\n```");
        $this->assertHtmlGivesMarkdown('<pre>a<pre class="x">b</pre>c</pre>', "```\nabc\n```");
        $this->assertHtmlGivesMarkdown('<pre><code><pre>a</pre></code></pre>', "```\na\n```");
        $this->assertHtmlGivesMarkdown('<pre><code>a<code>b</code></code></pre>', "```\na`b`\n```");
        $this->assertHtmlGivesMarkdown('<code><code>a</code></code>', '`` `a` ``');
        $this->assertHtmlGivesMarkdown('<p><code>a<li><code>b</code></li></code></p>', '`a<li>b</li>`');
        $this->assertHtmlGivesMarkdown('<div><code>a<code>b</code></code></div>', '<div><code>ab</code></div>');
        $this->assertHtmlGivesMarkdown('<div><code>a<code>&lt;b&gt;</code></code></div>', '<div><code>a&#60;b&#62;</code></div>');
    }

    public function testCodeSpanContainingBackticks(): void
    {
        $this->assertHtmlGivesMarkdown('<code>a` &lt;script&gt;alert(1)&lt;/script&gt; `b</code>', '``a` <script>alert(1)</script> `b``');
        $this->assertHtmlGivesMarkdown('<code>a` &lt;script&gt;alert(1)&lt;/script&gt; ``b</code>', '```a` <script>alert(1)</script> ``b```');
        $this->assertHtmlGivesMarkdown('<code>`a</code>', '`` `a ``');
        $this->assertHtmlGivesMarkdown('<code>a`</code>', '`` a` ``');
        $this->assertHtmlGivesMarkdown('<code>``</code>', '` `` `');
        $this->assertHtmlGivesMarkdown('<code> a </code>', '`  a  `');
        $this->assertHtmlGivesMarkdown('<code>  </code>', '`  `');
        $this->assertHtmlGivesMarkdown('<code>a<code>b</code></code>', '`` a`b` ``');
        $this->assertHtmlGivesMarkdown("<p>x <code>a` `\n```\n**b**</code> y</p>", 'x ``a` ````**b**`` y');
    }

    public function testCodeBlockContainingFences(): void
    {
        $script = '&lt;script&gt;alert(1)&lt;/script&gt;';

        $this->assertHtmlGivesMarkdown("<pre>a\n```\n" . $script . '</pre>', "````\na\n```\n<script>alert(1)</script>\n````");
        $this->assertHtmlGivesMarkdown("<pre>a\n   `````\n" . $script . '</pre>', "``````\na\n   `````\n<script>alert(1)</script>\n``````");
        $this->assertHtmlGivesMarkdown("<pre><code>a\n```\n" . $script . '</code></pre>', "````\na\n```\n<script>alert(1)</script>\n````");
        $this->assertHtmlGivesMarkdown("<pre><code class=\"language-php\">a\n```\n" . $script . '</code></pre>', "````php\na\n```\n<script>alert(1)</script>\n````");
    }

    public function testPreformatContainingBackticksIsAlwaysFenced(): void
    {
        $script = '&lt;script&gt;alert(1)&lt;/script&gt;';

        $this->assertHtmlGivesMarkdown('<pre>`a` ' . $script . ' `b`</pre>', "```\n`a` <script>alert(1)</script> `b`\n```");
        $this->assertHtmlGivesMarkdown("<pre>`a`\n\n" . $script . "\n\n`b`</pre>", "```\n`a`\n\n<script>alert(1)</script>\n\n`b`\n```");
        $this->assertHtmlGivesMarkdown("<pre>```\na\n```\n" . $script . "\n```\nb\n```</pre>", "````\n```\na\n```\n<script>alert(1)</script>\n```\nb\n```\n````");
        $this->assertHtmlGivesMarkdown('<pre><code>a</code>' . $script . '<code>b</code></pre>', "```\na<script>alert(1)</script>b\n```");
        $this->assertHtmlGivesMarkdown("<pre><code>a = 1</code>\n<code>b = 2</code></pre>", "```\na = 1\nb = 2\n```");
        $this->assertHtmlGivesMarkdown('<pre><span>1</span><code class="language-php">a</code></pre>', "```\n<span>1</span>a\n```");
        $this->assertHtmlGivesMarkdown('<pre>     <code>' . $script . '</code></pre>', "```\n<script>alert(1)</script>\n```");
    }

    public function testPreformatAlwaysStartsOnItsOwnLine(): void
    {
        $script = '&lt;script&gt;alert(1)&lt;/script&gt;';
        $fenced = "```\n<script>alert(1)</script>\n```";

        $this->assertHtmlGivesMarkdown('<span>x</span><pre>' . $script . '</pre>', "<span>x</span>\n\n" . $fenced);
        $this->assertHtmlGivesMarkdown('<span>x</span><pre>' . $script . '</pre>', "x\n\n" . $fenced, ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<span>x</span><pre><code>' . $script . '</code></pre>', "x\n\n" . $fenced, ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<ul><li>x<pre>' . $script . '</pre></li></ul>', "- x\n    \n    ```\n    <script>alert(1)</script>\n    ```");
        $this->assertHtmlGivesMarkdown('<div><pre>' . $script . '</pre></div>', "<div>\n\n" . $fenced . "\n\n</div>");
        $this->assertHtmlGivesMarkdown('<p>x</p><pre>' . $script . '</pre>', "x\n\n" . $fenced);
        $this->assertHtmlGivesMarkdown('<html><head><title>T</title></head><body><pre>' . $script . '</pre></body></html>', "T\n\n" . $fenced, ['strip_tags' => true]);
    }

    public function testBlocksAfterInlineContentStartOnTheirOwnLine(): void
    {
        $this->assertHtmlGivesMarkdown("<img src=\"a.png\" />\n<h3>A new header</h3>", "![](a.png)\n\n### A new header");
        $this->assertHtmlGivesMarkdown('<img src="a.png" /><p>Paragraph</p>', "![](a.png)\n\nParagraph");
        $this->assertHtmlGivesMarkdown('<a href="b.html"><img src="a.png" /></a><h3>A new header</h3>', "[![](a.png)](b.html)\n\n### A new header");
        $this->assertHtmlGivesMarkdown('<blockquote><img src="a.png" /><p>Paragraph</p></blockquote>', "> ![](a.png)\n> \n> Paragraph");
        $this->assertHtmlGivesMarkdown('<img src="a.png"><hr>', "![](a.png)\n\n---");
        $this->assertHtmlGivesMarkdown('<b>bold</b><p>P</p>', "**bold**\n\nP");
        $this->assertHtmlGivesMarkdown('<span>x</span><h1>H</h1>', "<span>x</span>\n\nH\n=");
        $this->assertHtmlGivesMarkdown('<img src="a.png"><!-- c --><p>P</p>', "![](a.png)\n\nP");
        $this->assertHtmlGivesMarkdown('<img src="a.png"><p></p><p>P</p>', "![](a.png)\n\nP");
        $this->assertHtmlGivesMarkdown('<ul><li>a<p>b</p></li><li>c</li></ul>', "- a\n    \n    b\n- c");
        $this->assertHtmlGivesMarkdown('<ol><li>item<h3>H</h3></li></ol>', "1. item\n    \n    ### H");
        $this->assertHtmlGivesMarkdown('<ol><li>a<hr></li></ol>', "1. a\n    \n    ---");
        $this->assertHtmlGivesMarkdown('<ul><li>a<ul><li>b</li></ul></li></ul>', "- a\n    - b");

        // Only one blank line where one was already put before the block
        $this->assertHtmlGivesMarkdown('<img src="a.png"><pre>code</pre>', "![](a.png)\n\n```\ncode\n```");
        $this->assertHtmlGivesMarkdown('<img src="a.png"><blockquote>q</blockquote>', "![](a.png)\n\n> q");
        // Bare text before the <br> would be wrapped in a <p> by libxml before 2.14 but not after
        $this->assertHtmlGivesMarkdown('<img src="a.png"><br><h1>H</h1>', "![](a.png)  \n\nH\n=");

        // Markdown isn't parsed on the same line as raw HTML, and link text can't contain blocks
        $this->assertHtmlGivesMarkdown('<div>a<p>b</p></div>', "<div>ab\n\n</div>");
        $this->assertHtmlGivesMarkdown('<a href="u">a<p>b</p></a>', '[ab](u)');
    }

    public function testBackticksOutsideOfCodeCannotDelimitIt(): void
    {
        $this->assertHtmlGivesMarkdown('<p>` <code>&lt;script&gt;alert(1)&lt;/script&gt;</code></p>', '&#96; `<script>alert(1)</script>`');
        $this->assertHtmlGivesMarkdown('<div>\` and <code>a</code></div>', '\\\\&#96; and `a`', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<code>a</code><code>b</code>', '`a` `b`');
        $this->assertHtmlGivesMarkdown('<code>a</code><span><code>b</code></span>', '`a` `b`', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<p>x<code></code> y <code>a</code></p>', 'x y `a`');
        $this->assertHtmlGivesMarkdown('<p><img src="x`" alt="`" title="`"> and <code>a</code></p>', '![&#96;](x%60 "&#96;") and `a`');
        $this->assertHtmlGivesMarkdown('<p><a href="x`" title="`">`</a> and <code>a</code></p>', '[&#96;](x%60 "&#96;") and `a`');
    }

    public function testCodeInsideOfRawHtmlStaysAsHtml(): void
    {
        $script  = '&lt;script&gt;alert(1)&lt;/script&gt;';
        $encoded = '<code>&#60;script&#62;alert&#40;1&#41;&#60;&#47;script&#62;</code>';

        $this->assertHtmlGivesMarkdown('<div><code>' . $script . '</code></div>', '<div>' . $encoded . '</div>');
        $this->assertHtmlGivesMarkdown('<div><p>Use <code>foo()</code> here</p></div>', "<div>Use <code>foo&#40;&#41;</code> here\n\n</div>");
        $this->assertHtmlGivesMarkdown('<table><tr><td><code>' . $script . '</code></td></tr></table>', '<table><tr><td>' . $encoded . '</td></tr></table>');
        $this->assertHtmlGivesMarkdown('<address>x</address><code>' . $script . '</code>', '<address>x</address>' . $encoded);
        $this->assertHtmlGivesMarkdown('<a id="x"><br><code>' . $script . '</code></a>', "<a id=\"x\">  \n" . $encoded . '</a>', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<!-- ` --><p><code>' . $script . '</code></p>', '<!-- ` -->' . $encoded, ['preserve_comments' => true]);

        $this->assertHtmlGivesMarkdown('<body class="home"><p>Use <code>' . $script . '</code></p></body>', '<body class="home">Use ' . $encoded);
        $this->assertHtmlGivesMarkdown('<html lang="en"><body><p>Use <code>' . $script . '</code></p></body></html>', '<html lang="en"><body>Use ' . $encoded);
        // <source> isn't used here since only libxml 2.14+ knows it's a void element
        $this->assertHtmlGivesMarkdown('<p>a</p><p><param name="x"><code>' . $script . '</code></p>', "a\n\n<param name=\"x\"></param>" . $encoded);
        $this->assertHtmlGivesMarkdown('<p>a</p><section><code>' . $script . '</code></section>', "a\n\n<section>" . $encoded . '</section>');

        // These blocks aren't ended by a blank line
        $this->assertHtmlGivesMarkdown("<p>a</p><style>b{}\n\nc{}</style><code>" . $script . '</code>', "a\n\n<style>b{}\n\nc{}</style>" . $encoded);
        $this->assertHtmlGivesMarkdown("<!-- a\n\nb --><p><code>" . $script . '</code></p>', '<!-- a b -->' . $encoded, ['preserve_comments' => true]);

        // Markdown is parsed again after a blank line
        $this->assertHtmlGivesMarkdown('<div><p>a</p><p>Use <code>foo()</code></p></div>', "<div>a\n\nUse `foo()`\n\n</div>");
        $this->assertHtmlGivesMarkdown('<div><p>a</p><div>Use <code>foo()</code></div></div>', "<div>a\n\n<div>Use <code>foo&#40;&#41;</code></div></div>");

        // Markdown is still parsed here
        $this->assertHtmlGivesMarkdown('<div><code>' . $script . '</code></div>', '`<script>alert(1)</script>`', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<p><span>x</span> y <code>' . $script . '</code></p>', '<span>x</span> y `<script>alert(1)</script>`');
        $this->assertHtmlGivesMarkdown('<div><pre>' . $script . '</pre></div>', "<div>\n\n```\n<script>alert(1)</script>\n```\n\n</div>");
    }

    public function testTextInsideOfDivWhenOptionsChangeBetweenConversions(): void
    {
        $converter = new HtmlConverter();
        $this->assertSame('<div>&#91;x&#93;(y)</div>', $converter->convert('<div>[x](y)</div>'));

        $converter->getConfig()->setOption('strip_tags', true);
        $this->assertSame('\\[x\\](y)', $converter->convert('<div>[x](y)</div>'));

        $converter->getConfig()->setOption('strip_tags', false);
        $this->assertSame('<div>&#91;x&#93;(y)</div>', $converter->convert('<div>[x](y)</div>'));
    }

    public function testAttributesOfRawHtmlStayEncoded(): void
    {
        $this->assertHtmlGivesMarkdown('<span title="&quot; onmouseover=&quot;alert(1)">x</span>', '<span title="&quot; onmouseover=&quot;alert(1)">x</span>');
        $this->assertHtmlGivesMarkdown('<a title="&quot; onmouseover=&quot;alert(1)">x</a>', '<a title="&quot; onmouseover=&quot;alert(1)">x</a>');
        $this->assertHtmlGivesMarkdown('<div title="&quot;`"><em>x</em> &amp; &lt;y&gt;</div>', '<div title="&quot;&#96;">*x* &amp; &lt;y&gt;</div>');
    }

    public function testLinkAndImageAttributesStayInsideOfTheirSyntax(): void
    {
        $this->assertHtmlGivesMarkdown('<a href="u" title="t&quot;) &lt;b&gt; [l](v) \">x</a>', '[x](u "t&quot;) &lt;b&gt; &#91;l&#93;(v) &#92;")');
        $this->assertHtmlGivesMarkdown('<a href="u" title="AT&amp;T &amp;lt; **b** _c_">x</a>', '[x](u "AT&amp;T &amp;lt; &#42;&#42;b&#42;&#42; &#95;c&#95;")');
        $this->assertHtmlGivesMarkdown('<a href="u) &lt;b&gt;">x</a>', '[x](u%29%20%3Cb%3E)');
        $this->assertHtmlGivesMarkdown('<a href="u)&quot;[l](v)\**b**">x</a>', '[x](u%29%22%5Bl%5D%28v%29%5C%2A%2Ab%2A%2A)');
        $this->assertHtmlGivesMarkdown('<a href="u v" title="t">x</a>', '[x](u%20v "t")');
        $this->assertHtmlGivesMarkdown('<a href="https://example.com/a_(b)?c=d&amp;e=f#g">x</a>', '[x](https://example.com/a_(b)?c=d&e=f#g)');
        $this->assertHtmlGivesMarkdown('<a href="((((a))))">x</a>', '[x](%28%28%28%28a%29%29%29%29)');
        $this->assertHtmlGivesMarkdown('<a href="http://[::1]/">http://[::1]/</a>', '<http://%5B::1%5D/>');
        $this->assertHtmlGivesMarkdown('<a href="mailto:!--@example.com">!--@example.com</a>', '[!--@example.com](mailto:!--@example.com)');
        $this->assertHtmlGivesMarkdown('<img src="u v)" alt="a](v) &lt;b&gt;" title="&quot;">', '![a&#93;(v) &lt;b&gt;](u%20v%29 "&quot;")');
        $this->assertHtmlGivesMarkdown('<img src="a_(b).png" alt="[a]">', '![&#91;a&#93;](a_(b).png)');
        $this->assertHtmlGivesMarkdown('<img alt="a" title="b c">', '![a](<> "b c")');
    }

    public function testExclamationMarkBeforeALinkDoesNotMakeItAnImage(): void
    {
        $this->assertHtmlGivesMarkdown('<p>Hello!<a href="u">x</a></p>', 'Hello\\![x](u)');
        $this->assertHtmlGivesMarkdown('<p>a\\!<a href="u">x</a></p>', 'a\\\\\\![x](u)');
        $this->assertHtmlGivesMarkdown('<p>Hello! <a href="u">x</a> !</p>', 'Hello! [x](u) !');
        $this->assertHtmlGivesMarkdown('<p>Hello!<!-- c --><a href="u">x</a></p>', 'Hello\\![x](u)');
        $this->assertHtmlGivesMarkdown('<p>Hello!<em></em><a href="u">x</a></p>', 'Hello\\![x](u)');
        $this->assertHtmlGivesMarkdown('<p>Hello!<span><a href="u">x</a></span></p>', 'Hello\\![x](u)', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<p>Hello!<span></span><span><span><a href="u">x</a></span></span></p>', 'Hello\\![x](u)', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<p><span>Hello!</span><a href="u">x</a></p>', 'Hello\\![x](u)', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<p><span>Hello!<a href="u">x</a></span></p>', '<span>Hello\\![x](u)</span>');
        $this->assertHtmlGivesMarkdown('<address>Hello!<a href="u">x</a></address>', 'Hello\\![x](u)', ['strip_tags' => true]);

        $this->assertHtmlGivesMarkdown('<p>Hello!<b>removed</b><a href="u">x</a></p>', 'Hello\\![x](u)', ['remove_nodes' => 'b']);

        $this->assertHtmlGivesMarkdown('<table><tr><th>Hi!<a href="u">x</a></th></tr></table>', "| Hi\\![x](u) |\n|---|", [], [new TableConverter()]);

        $this->assertHtmlGivesMarkdown('<p>Hello!<a name="n"><span><a href="u">x</a></span></a></p>', 'Hello\\![x](u)', ['strip_tags' => true, 'strip_placeholder_links' => true]);

        // Something output in between already keeps them apart
        $this->assertHtmlGivesMarkdown('<p><em>Hello!</em><a href="u">x</a></p>', '*Hello!*[x](u)');
        $this->assertHtmlGivesMarkdown('<p>Hello!<!-- c --><a href="u">x</a></p>', 'Hello!<!-- c -->[x](u)', ['preserve_comments' => true]);
        $this->assertHtmlGivesMarkdown('<p>Hello!<span><a href="u">x</a></span></p>', 'Hello!<span>[x](u)</span>');
        $this->assertHtmlGivesMarkdown('<p><a href="https://example.com/!">https://example.com/!</a><a href="u">x</a></p>', '<https://example.com/!>[x](u)');
        $this->assertHtmlGivesMarkdown('<p>a<b>!</b><a href="u">x</a></p>', 'a<b>!</b>[x](u)');

        // Emphasis is told apart from text the same way whether or not the `!` next to it is escaped
        $this->assertHtmlGivesMarkdown('<p><b>Note:</b>!<a href="u">x</a></p>', '**Note:**\\![x](u)');
        $this->assertHtmlGivesMarkdown('<p>a<b>!<a href="u">x</a>:</b>b</p>', 'a<b>\\![x](u):</b>b');
        $this->assertHtmlGivesMarkdown('<p>a<b>!</b><a href="u">x</a></p>', 'a\\![x](u)', ['bold_style' => '']);

        // A backslash in the text before it is escaped itself, so it doesn't escape the `!`
        $this->assertHtmlGivesMarkdown('<div>\\<span>!</span><a href="u">x</a></div>', '\\\\\\![x](u)', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<div>\\\\<span>!</span><a href="u">x</a></div>', '\\\\\\\\\\![x](u)', ['strip_tags' => true]);

        // Nor does one before an element which the `!` is at the start of, with nothing output for its tag
        $this->assertHtmlGivesMarkdown('<div>\\<span>!<a href="u">x</a></span></div>', '\\\\\\![x](u)', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<div>\\<span>!<span><a href="u">x</a></span></span></div>', '\\\\\\![x](u)', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<div>!\\<font><!-- c -->!<a href="u">x</a></font></div>', '!\\\\\\![x](u)', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<div>\\<div>!<a href="u">x</a></div></div>', '\\\\\\![x](u)', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<div>\\<span>\\<span>!<a href="u">x</a></span></span></div>', '\\\\\\\\\\![x](u)', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<div>\\\\<span><span>!<a href="u">x</a></span></span></div>', '\\\\\\\\\\![x](u)', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<div>\\<a>!<span><a href="u">x</a></span></a></div>', '\\\\\\![x](u)', ['strip_tags' => true, 'strip_placeholder_links' => true]);
        $this->assertHtmlGivesMarkdown('<li><div>\\<p>!<a href="u">x</a></p></div></li>', '1. \\\\\\![x](u)', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<strong><div>Note\\<p>!<a href="u">x</a></p></div></strong>', '**Note\\\\\\![x](u)**', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<div>\\<div>\\!<a href="u">x</a></div></div>', '\\\\\\\\\\![x](u)', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<div>\\<a><div><div></div>!<a href="u">x</a></div></a></div>', '\\\\\\![x](u)', ['strip_tags' => true, 'strip_placeholder_links' => true]);
        $this->assertHtmlGivesMarkdown('<div>\\<a><span><br>!<a href="u">x</a></span></a></div>', '\\\\\\![x](u)', ['strip_tags' => true, 'strip_placeholder_links' => true, 'hard_break' => true]);

        // The same goes for any others in the element
        $this->assertHtmlGivesMarkdown('<div>\\<span>!<a href="u">x</a><p>\\!<a href="v">y</a></p></span></div>', "\\\\\\![x](u)\n\n\\\\\\![y](v)", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<div>\\<span>!<a href="u">x</a><span> \\!<a href="v">y</a></span></span></div>', '\\\\\\![x](u) \\\\\\![y](v)', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<div>\\<div>\\![<span> !<a href="u">x</a></span></div></div>', '\\\\\\\\!\\[ \\![x](u)', ['strip_tags' => true]);

        // And where something is output for the tag
        $this->assertHtmlGivesMarkdown('<div>\\<em>!<a href="u">x</a></em></div>', '\\\\*\\![x](u)*', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<div>\\<p>!<a href="u">x</a></p></div>', "\\\\\n\n\\![x](u)", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<div><p>a</p>\\<span>!<a href="u">x</a></span></div>', "<div>a\n\n&#92;<span>\\![x](u)</span></div>");

        // One which a line break adds does already escape it
        $this->assertHtmlGivesMarkdown('<ul><li>a<br><i>- x</i>!<a href="u">x</a></li></ul>', "- a  \n    \\![x](u)", ['remove_nodes' => 'i']);
        $this->assertHtmlGivesMarkdown('<ul><li>a<br><i>- x</i><span>!<a href="u">x</a></span></li></ul>', "- a  \n    \\![x](u)", ['remove_nodes' => 'i', 'strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<ul><li>a<br><i>- x</i><span>\\!<a href="u">x</a></span></li></ul>', "- a  \n    \\\\\\![x](u)", ['remove_nodes' => 'i', 'strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<ul><li>a<br><i>- x</i><u>!<a href="u">x</a>!</u></li></ul>', "- a  \n    \\![x](u)!", ['remove_nodes' => 'i', 'strip_tags' => true, 'strip_placeholder_links' => true]);
        $this->assertHtmlGivesMarkdown('<ul><li>a<br><i>- x</i><a><p>!<a href="u">x</a></p></a></li></ul>', "- a  \n    \\![x](u)", ['remove_nodes' => 'i', 'strip_tags' => true, 'strip_placeholder_links' => true]);
        $this->assertHtmlGivesMarkdown('<ul><li>a<br><i>- x</i><div>\\<u>!<a href="u">x</a></u>!</div></li></ul>', "- a  \n    \\\\\\![x](u)!", ['remove_nodes' => 'i', 'strip_tags' => true, 'strip_placeholder_links' => true]);

        // A `[` which doesn't start a link is escaped on its own, so the `!` doesn't have to be
        $this->assertHtmlGivesMarkdown('<div>!<!-- c -->[x](u)</div>', '!\\[x\\](u)', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<div>!<a><div>[x](u)</div></a></div>', '!\\[x\\](u)', ['strip_tags' => true, 'strip_placeholder_links' => true]);

        // A heading escapes what starts its lines as well
        $this->assertHtmlGivesMarkdown('<h2>- !<a href="u">x</a></h2>', "\\- \\![x](u)\n-----------");
        $this->assertHtmlGivesMarkdown('<h2>1. a!<a href="u">x</a></h2>', "1\\. a\\![x](u)\n-------------");
        $this->assertHtmlGivesMarkdown('<h1>!<a href="u">x</a></h1>', "\\![x](u)\n========");

        // Markdown isn't parsed inside of a block kept as HTML, where a backslash would show
        $this->assertHtmlGivesMarkdown('<address>Hello!<a href="u">x</a></address>', '<address>Hello&#33;[x](u)</address>');
        $this->assertHtmlGivesMarkdown('<div><span>Hello!<a href="u">x</a></span></div>', '<div><span>Hello&#33;[x](u)</span></div>');

        // Nor might it be in some places where it turns out to be parsed after all
        $this->assertHtmlGivesMarkdown('<p>a <span><br>Hi!<a href="https://example.com/">https://example.com/</a></span></p>', "a <span>  \nHi&#33;[https://example.com/](https://example.com/)</span>");
        $this->assertHtmlGivesMarkdown('<table><caption>Hi!<a href="u">x</a></caption><tr><td>a</td></tr></table>', "Hi&#33;[x](u)\n\n| a |\n|---|", [], [new TableConverter()]);

        // Unless a blank line has ended the block
        $this->assertHtmlGivesMarkdown('<div><p>Intro</p>Hello!<a href="u">x</a></div>', "<div>Intro\n\nHello\\![x](u)</div>");

        // A link is right after the `!` once what's between them is left out, or it's moved into the body
        $this->assertHtmlGivesMarkdown('<p>Hello!<?pi x?><a href="u">x</a></p>', 'Hello\\![x](u)');
        $this->assertHtmlGivesMarkdown('<html><body>Hello!</body></html><a href="u">x</a>', 'Hello\\![x](u)');
        $this->assertHtmlGivesMarkdown('<ul><li>a</li>!<a href="u">x</a><li>b</li></ul>', "- a\n\\![x](u)\n\n- b");

        // A blockquote or list item past the nesting limit outputs nothing before its contents
        $this->assertHtmlGivesMarkdown(\str_repeat('<blockquote>', 33) . '!<a href="u">x</a>' . \str_repeat('</blockquote>', 33), \str_repeat('> ', 32) . '\\![x](u)');
        $this->assertHtmlGivesMarkdown(\str_repeat('<ul><li>', 33) . 'a!<a href="u">x</a>' . \str_repeat('</li></ul>', 33), \str_repeat('- ', 32) . 'a\\![x](u)');
        $this->assertHtmlGivesMarkdown('<div><p>a</p>\\' . \str_repeat('<blockquote>', 33) . '!<a href="u">x</a>' . \str_repeat('</blockquote>', 33) . '</div>', "a\n\n\\\\\n\n" . \str_repeat('> ', 32) . '\\![x](u)', ['strip_tags' => true]);
    }

    public function testCodeDelimitersCannotBeEscaped(): void
    {
        $this->assertHtmlGivesMarkdown('<ul><li>a<br><code>- b</code></li></ul>', "- a  \n    `- b`");
        $this->assertHtmlGivesMarkdown('<ul><li>a<br>- b</li></ul>', "- a  \n    \\- b");
        $this->assertHtmlGivesMarkdown('<ul><li>a<br><span>- b</span></li></ul>', "- a  \n    \\- b", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<ul><li>a<br>* b</li></ul>', "- a  \n    \\* b");
        $this->assertHtmlGivesMarkdown('<ul><li>a<br><div>* b</div></li></ul>', "- a  \n    \\* b", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<ul><li>a<br><b>* b</b></li></ul>', "- a  \n    **\\* b**");
        $this->assertHtmlGivesMarkdown('<ul><li>a<br><span><code>- b</code></span></li></ul>', "- a  \n    `- b`", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<p>a\<br><code>b</code></p>', "a\\\\\n`b`", ['hard_break' => true]);
        $this->assertHtmlGivesMarkdown('<div>\<code>a</code> and <code>b</code></div>', '\\\\`a` and `b`', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<p>\<code>a</code></p>', '\\\\`a`');
    }

    public function testConverterCanBeReusedAfterAFailedConversion(): void
    {
        $converter = new HtmlConverter();
        $converter->getEnvironment()->addConverter(new class implements ConverterInterface {
            public function convert(ElementInterface $element): string
            {
                throw new \RuntimeException('Failed');
            }

            /**
             * @return string[]
             */
            public function getSupportedTags(): array
            {
                return ['blink'];
            }
        });

        try {
            $converter->convert('<div><blink>x</blink></div>');
            $this->fail();
        } catch (\RuntimeException $exception) {
            $this->assertSame('Failed', $exception->getMessage());
        }

        $this->assertSame('Use `foo()`', $converter->convert('<p>Use <code>foo()</code></p>'));
    }

    public function testBlocksContainingCodeStartOnTheirOwnLine(): void
    {
        $script = '&lt;script&gt;alert(1)&lt;/script&gt;';
        $fenced = "```\n> <script>alert(1)</script>\n> ```";

        $this->assertHtmlGivesMarkdown('<span>x</span><blockquote><pre>' . $script . '</pre></blockquote>', "<span>x</span>\n\n> " . $fenced);
        $this->assertHtmlGivesMarkdown('<a href="u">x</a><blockquote><pre>' . $script . '</pre></blockquote>', "[x](u)\n\n> " . $fenced, ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<address>x</address><ul><li><code>' . $script . '</code></li></ul>', "<address>x</address>\n\n- `<script>alert(1)</script>`");
        $this->assertHtmlGivesMarkdown('<div><ul><li><h2></h2><h2></h2><code>' . $script . '</code></li></ul></div>', "<div>\n\n- `<script>alert(1)</script>`\n\n</div>");
        $this->assertHtmlGivesMarkdown('<ul><li><address>x</address><ul><li><code>a</code></li></ul></li></ul>', "- <address>x</address>\n    \n    \n    - `a`");

        $this->assertHtmlGivesMarkdown('<ul><li>a<br><pre>b</pre></li></ul>', "- a  \n    \n    ```\n    b\n    ```");
        $this->assertHtmlGivesMarkdown(
            '<table><caption><div>x</div></caption><tr><th>h</th></tr><tr><td><code>' . $script . '</code></td></tr></table>',
            "<div>x</div>\n\n| h |\n|---|\n| <code>&#60;script&#62;alert&#40;1&#41;&#60;&#47;script&#62;</code> |",
            [],
            [new TableConverter()]
        );

        // Nothing changes where they already did
        $this->assertHtmlGivesMarkdown('<ol><li>a</li><ol><li>b</li></ol></ol>', "1. a\n1. b");
        $this->assertHtmlGivesMarkdown('<p>x</p><ul><li>a</li></ul><blockquote>q</blockquote><pre>p</pre>', "x\n\n- a\n\n> q\n\n```\np\n```");
        $this->assertHtmlGivesMarkdown('<ul><li>a<ul><li>b <code>c</code></li></ul></li></ul>', "- a\n    - b `c`");
    }

    public function testPreformatWhichCannotBeFencedStaysAsHtml(): void
    {
        $script  = '&lt;script&gt;alert(1)&lt;/script&gt;';
        $encoded = '<pre>&#60;script&#62;alert&#40;1&#41;&#60;&#47;script&#62;</pre>';

        $this->assertHtmlGivesMarkdown('<em><pre>' . $script . '</pre></em>', '*' . $encoded . '*');
        $this->assertHtmlGivesMarkdown('<a href="u"><pre><code class="language-php">' . $script . '</code></pre></a>', '[' . $encoded . '](u)');
        $this->assertHtmlGivesMarkdown("<h2><pre>a\nb</pre></h2>", "<pre>a&#10;b</pre>\n------------------");
        $this->assertHtmlGivesMarkdown("<b><pre>\n\nfoo</pre></b>", '**<pre>&#10;&#10;foo</pre>**');
        $this->assertHtmlGivesMarkdown('<ul><li><ul><li><pre>' . $script . '</pre></li></ul></li></ul>', '- - ' . $encoded);
        $this->assertHtmlGivesMarkdown('<ul><li><ul><li>a</li><li><pre>' . $script . '</pre></li></ul></li></ul>', "- - a\n    - " . $encoded);
        $this->assertHtmlGivesMarkdown('<ul><li><div><ul><li><pre>' . $script . '</pre></li></ul></div></li></ul>', '- - ' . $encoded, ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown(
            '<ul><li><ul><li><details>a</details></li><li><code>' . $script . '</code></li></ul></li></ul>',
            "- - <details>a</details>\n    - <code>&#60;script&#62;alert&#40;1&#41;&#60;&#47;script&#62;</code>"
        );
        $this->assertHtmlGivesMarkdown('<menu><li><pre>' . $script . '</pre></li></menu>', "<menu>\n\n1. " . $encoded . "\n\n</menu>");
        $this->assertHtmlGivesMarkdown('<ul><li>a<ul><li><pre>a</pre></li></ul></li></ul>', "- a\n    - ```\n        a\n        ```");

        $this->assertHtmlGivesMarkdown(
            "<table><tr><th>h</th></tr><tr><td><pre>a\nb</pre> and <code>c|d</code></td></tr></table>",
            "| h |\n|---|\n| <pre>a&#10;b</pre> and <code>c&#124;d</code> |",
            [],
            [new TableConverter()]
        );
    }

    public function testCodeInOrdinaryContentIsNotKeptAsHtml(): void
    {
        $this->assertHtmlGivesMarkdown('<p>Wrap it in <code>&lt;?php</code> and <code>?&gt;</code>, then call <code>echo</code>.</p>', 'Wrap it in `<?php` and `?>`, then call `echo`.');
        $this->assertHtmlGivesMarkdown('<p>a<br><code>foo()</code></p>', "a  \n`foo()`");
        $this->assertHtmlGivesMarkdown('<p><span class="label">Note:</span> run <code>cmd</code></p>', '<span class="label">Note:</span> run `cmd`');
        $this->assertHtmlGivesMarkdown('<div><p>a <code>b</code></p></div>', 'a `b`', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<table><tr><td><pre>a = 1</pre></td></tr></table>', "```\na = 1\n```", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<html><head><title>T</title></head><body>Use <code>x()</code></body></html>', 'Use `x()`', ['remove_nodes' => 'head']);
        $this->assertStringContainsString('`c`', (new HtmlConverter())->convert('<p>a <code>c</code> <?php echo 1; ?> b</p>'));
        $this->assertHtmlGivesMarkdown(
            '<p>x</p><table><tr><th>h</th></tr><tr><td><em>s</em> and <code>c</code></td></tr></table>',
            "x\n\n| h |\n|---|\n| *s* and `c` |",
            [],
            [new TableConverter()]
        );
    }

    public function testCustomCodeConverterIsOverriddenInsideOfRawHtml(): void
    {
        $converter = new class implements ConverterInterface {
            public function convert(ElementInterface $element): string
            {
                return '`' . $element->getValue() . '`';
            }

            /**
             * @return string[]
             */
            public function getSupportedTags(): array
            {
                return ['code'];
            }
        };

        $this->assertHtmlGivesMarkdown('<p><code>&lt;b&gt;</code></p>', '`<b>`', [], [$converter]);
        $this->assertHtmlGivesMarkdown('<div><code>&lt;b&gt;</code></div>', '<div><code>&#60;b&#62;</code></div>', [], [$converter]);
        $this->assertHtmlGivesMarkdown('<div>a<br><code>&lt;b&gt;</code></div>', "<div>a  \n<code>&#60;b&#62;</code></div>", [], [$converter]);
        $this->assertHtmlGivesMarkdown('<div><span>a</span> and <code>&lt;b&gt;</code></div>', '<div><span>a</span> and <code>&#60;b&#62;</code></div>', [], [$converter]);
    }

    public function testCodeSpanCannotBeSplitIntoTableCells(): void
    {
        $this->assertHtmlGivesMarkdown('<p><code>a|**b**</code><br>-|-</p>', "`a|**b**`  \n-\\|-");
        $this->assertHtmlGivesMarkdown('<div><code>a|**b**</code><br>-|-</div>', "`a|**b**`  \n-\\|-", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<p>a | b \\| c</p>', 'a \\| b \\\\\\| c');
        $this->assertHtmlGivesMarkdown(
            '<table><tr><th>a | b \\| c</th></tr><tr><td><code>d|e</code></td></tr></table>',
            "| a \\| b \\\\\\| c |\n|---|\n| `d\\|e` |",
            [],
            [new TableConverter()]
        );
    }

    public function testCodeBlockStaysInsideOfItsListItem(): void
    {
        $this->assertHtmlGivesMarkdown("<ul><li><pre><code>a\r**b**</code></pre></li></ul>", "- ```\n    a\n    **b**\n    ```");
        $this->assertHtmlGivesMarkdown('<ol start="1000000000"><li><pre>a</pre></li></ol>', "1. ```\n    a\n    ```");
        $this->assertHtmlGivesMarkdown('<ol start="999999999"><li>a</li></ol>', '999999999. a');
        $this->assertHtmlGivesMarkdown('<ol start="-5"><li>a</li></ol>', '1. a');
        $this->assertHtmlGivesMarkdown('<ol start="100"><li>a<pre>b</pre></li></ol>', "100. a\n     \n     ```\n     b\n     ```");
        $this->assertHtmlGivesMarkdown('<ol start="99"><li>a<pre>b</pre></li></ol>', "99. a\n    \n    ```\n    b\n    ```");

        // A list directly inside of another has to start on its own line
        $this->assertHtmlGivesMarkdown('<ul><li>y</li>t<ol><li><pre>a</pre></li></ol></ul>', "- y\nt\n\n1. ```\n    a\n    ```");
    }

    public function testLineBreaksInAttributesDoNotStartNewLines(): void
    {
        $this->assertHtmlGivesMarkdown('<p>a <img src="i&#10;.png" alt="b&#10;c" title="d&#13;&#10;e"></p>', 'a ![b c](i%0A.png "d e")');
        $this->assertHtmlGivesMarkdown('<p><a href="u" title="d&#10;e">t</a></p>', '[t](u "d e")');
    }

    public function testTablesAreNotAffectedByOtherDocuments(): void
    {
        $table     = '<table><tr><td>x</td></tr></table>';
        $converter = new HtmlConverter();
        $converter->getEnvironment()->addConverter(new TableConverter());

        $converter->convert('<div><caption>a</caption></div>');
        $this->assertSame("| x |\n|---|", $converter->convert($table));

        $converter->getConfig()->setOption('remove_nodes', 'table');
        $converter->convert('<table><caption>a</caption><tr><td>b</td></tr></table>');
        $converter->getConfig()->setOption('remove_nodes', '');
        $this->assertSame("| x |\n|---|", $converter->convert($table));
    }

    public function testTableIsNotAffectedByAnotherConvertedInsideOfIt(): void
    {
        $converter = new HtmlConverter();
        $converter->getEnvironment()->addConverter(new TableConverter());
        $converter->getEnvironment()->addConverter(new class ($converter) implements ConverterInterface {
            /** @var HtmlConverter */
            private $converter;

            public function __construct(HtmlConverter $converter)
            {
                $this->converter = $converter;
            }

            public function convert(ElementInterface $element): string
            {
                $this->converter->convert('<table><caption>b</caption><tr><td>c</td></tr></table>');

                return 'd';
            }

            /** @return string[] */
            public function getSupportedTags(): array
            {
                return ['span'];
            }
        });

        $html = '<table><caption>a</caption><tr><th align="right">x</th><th align="center"><span></span></th></tr></table>';
        $this->assertSame("a\n\n| x | d |\n|--:|:-:|", $converter->convert($html));
    }

    public function testCodeInATableContainingHtmlStaysAsHtml(): void
    {
        $converters = [new TableConverter()];

        $this->assertHtmlGivesMarkdown(
            '<table><tr><th>h</th></tr><tr><td><span>s</span> and <code>c</code></td></tr></table>',
            "| h |\n|---|\n| <span>s</span> and <code>c</code> |",
            [],
            $converters
        );
        $this->assertHtmlGivesMarkdown(
            '<table><tr><th>h</th></tr><tr><td><span>s</span> and <code>c</code></td></tr></table>',
            "| h |\n|---|\n| s and `c` |",
            ['strip_tags' => true],
            $converters
        );
        $this->assertHtmlGivesMarkdown(
            '<table><!-- a --><tr><th>h</th></tr><tr><td><code>c</code></td></tr></table>',
            "| h |\n|---|\n| <code>c</code> |",
            [],
            $converters
        );
        $this->assertHtmlGivesMarkdown('<blockquote><td><code>c</code></td></blockquote>', '> | <code>c</code>', [], $converters);

        // With any part of a table out of place, nothing in the document is left as Markdown
        $this->assertHtmlGivesMarkdown(
            '<p><code>a</code></p><pre>b</pre><blockquote><td>c</td></blockquote>',
            "<code>a</code>\n\n<pre>b</pre>\n\n> | c",
            [],
            [new TableConverter()]
        );
        $this->assertHtmlGivesMarkdown('<p><code>a</code></p><blockquote><td>c</td></blockquote>', "`a`\n\n> <td>c</td>");
        $this->assertHtmlGivesMarkdown(
            '<p><code>a</code></p><table><!-- x --><tr><td>c</td></tr></table>',
            "<code>a</code>\n\n<!-- x -->| c |\n|---|",
            ['preserve_comments' => true],
            [new TableConverter()]
        );
        $this->assertHtmlGivesMarkdown(
            '<blockquote>a<tr><td>b</td></tr><code>c|d</code></blockquote>',
            "> a\n> \n> | b |\n> |---|\n> \n> <code>c&#124;d</code>",
            [],
            [new TableConverter()]
        );
    }

    public function testCodeLanguageCannotEndTheInfoString(): void
    {
        $this->assertHtmlGivesMarkdown("<pre><code class=\"language-x\n```\n**b**\">a</code></pre>", "```x\na\n```");
        $this->assertHtmlGivesMarkdown("<pre><code class=\"foo\tlanguage-php\">a</code></pre>", "```php\na\n```");
        $this->assertHtmlGivesMarkdown('<pre><code class="language-a`b">a</code></pre>', "```ab\na\n```");
    }

    public function testBlockquotes(): void
    {
        $this->assertHtmlGivesMarkdown('<blockquote>Something I said?</blockquote>', '> Something I said?');
        $this->assertHtmlGivesMarkdown('<blockquote><blockquote>Something I said?</blockquote></blockquote>', '> > Something I said?');
        $this->assertHtmlGivesMarkdown('<blockquote><p>Something I said?</p><p>Why, yes it was!</p></blockquote>', "> Something I said?\n> \n> Why, yes it was!");
    }

    public function testMalformedHtml(): void
    {
        $this->assertHtmlGivesMarkdown('<code><p>Some sample HTML</p></code>', '`<p>Some sample HTML</p>`'); // Invalid HTML, but should still work
        $this->assertHtmlGivesMarkdown('<strong><em>Strong italic</strong> Regular text', '***Strong italic*** Regular text'); // Missing closing </em>
    }

    public function testLibxmlInternalErrorsIsRestoredAfterConvert(): void
    {
        $previousState = \libxml_use_internal_errors(false);

        try {
            $converter = new HtmlConverter();
            $converter->convert('<p>Hello</p>');

            $this->assertFalse(\libxml_use_internal_errors());
        } finally {
            \libxml_use_internal_errors($previousState);
        }
    }

    public function testLibxmlInternalErrorsIsKeptEnabledAfterConvert(): void
    {
        $previousState = \libxml_use_internal_errors(true);

        try {
            $converter = new HtmlConverter();
            $converter->convert('<p>Unclosed <b>tags</p>');

            $this->assertTrue(\libxml_use_internal_errors());
            $this->assertSame([], \libxml_get_errors());
        } finally {
            \libxml_use_internal_errors($previousState);
        }
    }

    public function testLibxmlInternalErrorsIsUnchangedWhenSuppressErrorsDisabled(): void
    {
        $previousState = \libxml_use_internal_errors(true);

        try {
            $converter = new HtmlConverter(['suppress_errors' => false]);
            $converter->convert('<p>Hello</p>');

            $this->assertTrue(\libxml_use_internal_errors());
        } finally {
            \libxml_use_internal_errors($previousState);
        }
    }

    public function testHtml5TagsArePreserved(): void
    {
        $this->assertHtmlGivesMarkdown('<article>Some stuff</article>', '<article>Some stuff</article>');
    }

    public function testStripUnmarkdownable(): void
    {
        $this->assertHtmlGivesMarkdown('<span>Span</span>', 'Span', ['strip_tags' => true]);
    }

    public function testStripComments(): void
    {
        $this->assertHtmlGivesMarkdown('<p>Test</p><!-- Test comment -->', 'Test');
        $this->assertHtmlGivesMarkdown('<!-- Test comment --><p>Test</p>', 'Test');
        $this->assertHtmlGivesMarkdown('<p>Test</p><!-- Test comment -->', 'Test', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<!-- Test comment --><p>Test</p>', 'Test', ['strip_tags' => true]);
    }

    public function testPreserveComments(): void
    {
        $this->assertHtmlGivesMarkdown('<p>Test</p><!-- more -->', "Test\n\n<!-- more -->", ['preserve_comments' => ['more']]);
        $this->assertHtmlGivesMarkdown('<p>Test</p><!-- Test comment --><!-- more -->', "Test\n\n<!-- more -->", ['preserve_comments' => ['more']]);
        $this->assertHtmlGivesMarkdown('<!-- Test comment --><p>Test</p><!-- Test comment -->', "<!-- Test comment -->Test\n\n<!-- Test comment -->", ['preserve_comments' => true]);
    }

    public function testCommentMatchingEncodingHintIsPreserved(): void
    {
        $this->assertHtmlGivesMarkdown('<!--?xml encoding="UTF-8"--><p>café</p>', '<!--?xml encoding="UTF-8"-->café', ['preserve_comments' => true]);
    }

    public function testCommentsWhichBrowsersWouldEndEarlyAreNotPreserved(): void
    {
        $this->assertHtmlGivesMarkdown('<p>a<!-- b <!-- c --></p>', 'a', ['preserve_comments' => true]);
        $this->assertHtmlGivesMarkdown('<p>a<!-- b <!---></p>', 'a', ['preserve_comments' => true]);
        $this->assertHtmlGivesMarkdown('<p>a<!-- b- --></p>', 'a<!-- b- -->', ['preserve_comments' => true]);
        $this->assertHtmlGivesMarkdown('<p>a<!-- b --->c</p>', 'ac', ['preserve_comments' => true]);
        $this->assertHtmlGivesMarkdown('<p>a<!-- -- b --></p>', 'a', ['preserve_comments' => true]);
        $this->assertHtmlGivesMarkdown('<div>a\\<!-- b --></div>', 'a\\\\<!-- b -->', ['preserve_comments' => true, 'strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<p><code>a</code><!-- c -->b</p>', '`a`<!-- c -->b', ['preserve_comments' => true]);

        // Before, the paragraph would have ended in the middle of it, leaving the rest as HTML of its own
        $this->assertHtmlGivesMarkdown('<p>a<!-- <img src="x"> --></p>', 'a<!-- <img src="x"> -->', ['preserve_comments' => true, 'strip_tags' => true]);
        $this->assertHtmlGivesMarkdown("<p>a<!--\n\n<img src=\"x\">\n\n--></p>", 'a<!-- <img src="x"> -->', ['preserve_comments' => true]);
        $this->assertHtmlGivesMarkdown("<h3><!--\r<img src=\"x\">\r--></h3>", '### <!-- <img src="x"> -->', ['preserve_comments' => true]);
        $this->assertHtmlGivesMarkdown("<ul><li>a<!-- b\n  c --></li></ul>", '- a<!-- b c -->', ['preserve_comments' => true]);
        $this->assertHtmlGivesMarkdown("<p>a<!-- b \t c --></p>", "a<!-- b \t c -->", ['preserve_comments' => true]);

        // Which of these older versions of libxml end the comment at as well differs
        foreach (['<!-->', '<!--->', '<!-- --!>'] as $start) {
            foreach ([['preserve_comments' => true], ['preserve_comments' => true, 'strip_tags' => true]] as $options) {
                $markdown = (new HtmlConverter($options))->convert('<p>a' . $start . '<img src="x"> --></p>');
                $this->assertStringNotContainsString($start, $markdown);
                $this->assertStringNotContainsString('--!>', $markdown);
            }
        }
    }

    public function testPreserveCommentOrder(): void
    {
        $this->assertHtmlGivesMarkdown('<!-- 1 --><!-- 2 --><p>Test</p><!-- 3 -->', "<!-- 1 --><!-- 2 -->Test\n\n<!-- 3 -->", ['preserve_comments' => true]);
    }

    public function testPreserveWhitespace(): void
    {
        $this->assertHtmlGivesMarkdown('<a href="google.com">google.com</a> <code>test</code>', '[google.com](google.com) `test`');
    }

    public function testLineFeedsSeparateInlineContent(): void
    {
        $this->assertHtmlGivesMarkdown("<p><a href='url'>hello</a>\nworld</p>", '[hello](url) world');
        $this->assertHtmlGivesMarkdown("<p><strong>one</strong>\n<strong>two</strong></p>", '**one** **two**');
        $this->assertHtmlGivesMarkdown("<p>hello<strong>\nworld</strong></p>", 'hello **world**');
        $this->assertHtmlGivesMarkdown("<p><a href='url'>hello</a><span>\nworld</span></p>", '[hello](url) world', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown("<p>hello<br><strong>\nworld</strong></p>", "hello  \n**world**");
        $this->assertHtmlGivesMarkdown("<ul><li>one</li><li><strong>\ntwo</strong></li></ul>", "- one\n- **two**");
        $this->assertHtmlGivesMarkdown("<p>hello<!-- omitted --><strong>\nworld</strong></p>", 'hello **world**');
    }

    public function testLeadingNewlineAtTheStartOfACustomTextElement(): void
    {
        $parent = $this->createStub(ElementInterface::class);
        $parent->method('getTagName')->willReturn('p');
        $text = $this->createStub(ElementInterface::class);
        $text->method('isText')->willReturn(true);
        $text->method('getTagName')->willReturn('#text');
        $text->method('getValue')->willReturn("\nworld");
        $text->method('getParent')->willReturn($parent);
        $parent->method('getChildren')->willReturn([$text]);

        $this->assertSame('world', (new TextConverter())->convert($text));
    }

    public function testDeleteBlankP(): void
    {
        $this->assertHtmlGivesMarkdown('<p></p>', '');
        $this->assertHtmlGivesMarkdown('<p></p>', '', ['strip_tags' => true]);
    }

    public function testDivs(): void
    {
        $this->assertHtmlGivesMarkdown('<div>Hello</div><div>World</div>', '<div>Hello</div><div>World</div>');
        $this->assertHtmlGivesMarkdown('<div>Hello</div><div>World</div>', "Hello\n\nWorld", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown("<div>Hello</div>\n<div>World</div>", "Hello\n\nWorld", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<p>Paragraph</p><div>Hello</div><div>World</div>', "Paragraph\n\nHello\n\nWorld", ['strip_tags' => true]);
    }

    public function testRemoveNodes(): void
    {
        $this->assertHtmlGivesMarkdown('<div>Hello</div><div>World</div>', '', ['remove_nodes' => 'div']);
        $this->assertHtmlGivesMarkdown('<p>Hello</p><span>World</span>', '', ['remove_nodes' => 'p span']);
    }

    public function testHtmlEntities(): void
    {
        $this->assertHtmlGivesMarkdown('<p>&amp;euro;</p>', '&amp;euro;');
        $this->assertHtmlGivesMarkdown('<code>&lt;p&gt;Some sample HTML&lt;/p&gt;</code>', '`<p>Some sample HTML</p>`');
    }

    public function testNonBreakingSpaces(): void
    {
        $this->assertHtmlGivesMarkdown('<p>This is a test and&nbsp;test</p>', "This is a test and\u{00A0}test");
        $this->assertHtmlGivesMarkdown("<p>12,50\u{00A0}\u{00A0}€ \n total</p>", "12,50\u{00A0}\u{00A0}€ total");
        $this->assertHtmlGivesMarkdown('<p>12&#x202F;€ and 1&#x2007;000</p>', "12\u{202F}€ and 1\u{2007}000");
        $this->assertHtmlGivesMarkdown('<p><a href="u">a&nbsp;b</a> <span>c</span>&nbsp;<span>d</span></p>', "[a\u{00A0}b](u) <span>c</span>\u{00A0}<span>d</span>");
        $this->assertHtmlGivesMarkdown('<ul><li>a&nbsp;b</li></ul>', "- a\u{00A0}b");
        $this->assertHtmlGivesMarkdown('<p>foo&nbsp;<br>bar</p>', "foo\u{00A0}  \nbar");
        $this->assertHtmlGivesMarkdown('<p>&nbsp;- not a list</p>', "\u{00A0}- not a list");
        $this->assertHtmlGivesMarkdown('<blockquote><p>&nbsp;- not a list</p></blockquote>', "> \u{00A0}- not a list");
        $this->assertHtmlGivesMarkdown('<ul><li><p>&nbsp;- not a list</p></li><li>&nbsp;- nor this</li></ul>', "- \u{00A0}- not a list\n- \u{00A0}- nor this");
        $this->assertHtmlGivesMarkdown('<table><caption>&nbsp;- not a list</caption><tr><td>a</td></tr></table>', "\u{00A0}- not a list\n\n| a |\n|---|", [], [new TableConverter()]);
        $this->assertHtmlGivesMarkdown('<p>120.&nbsp;</p><p>-&nbsp;</p><p>a<br>+&nbsp;</p>', "120\\.\n\n\\-\n\na  \n\\+");

        // Emphasis can't be delimited next to them, so they're kept outside of it
        $this->assertHtmlGivesMarkdown('<p><strong>Total:&nbsp;</strong>12,50&nbsp;€</p>', "**Total:**\u{00A0}12,50\u{00A0}€");
        $this->assertHtmlGivesMarkdown('<p>a<b>&nbsp;x</b>b</p>', "a\u{00A0}**x**b");
        $this->assertHtmlGivesMarkdown('<p>a<b>b&nbsp;</b><b>c</b>d</p>', "a**b\u{00A0}c**d");
        $this->assertHtmlGivesMarkdown('<p>a<em>&nbsp;</em>b</p>', "a\u{00A0}b");
        $this->assertHtmlGivesMarkdown('<p>a<em>&nbsp; b</em>c<em>d &nbsp;</em>e</p>', "a\u{00A0} *b*c*d* \u{00A0}e");

        // On their own, or at the end of a block, they're whitespace like any other
        $this->assertHtmlGivesMarkdown('<p>a</p><p>&nbsp;</p><p>b</p>', "a\n\nb");
        $this->assertHtmlGivesMarkdown("<p>a</p>&nbsp;<p>b</p>\n&nbsp;\n<p>c</p>", "a\n\nb\n\nc");
        $this->assertHtmlGivesMarkdown('<p>a</p>&nbsp;<pre>b</pre> <table><tr><td>c</td></tr></table>', "a\n\n```\nb\n```\n\n<table><tr><td>c</td></tr></table>");
        $this->assertHtmlGivesMarkdown('<blockquote><p>&nbsp;</p><p>q&nbsp;</p></blockquote>', '> q');
        $this->assertHtmlGivesMarkdown('<p>line&nbsp;</p><p><b>bold&nbsp;</b></p>', "line\n\n**bold**");
        $this->assertHtmlGivesMarkdown('<ul><li>&nbsp;</li><li>a&nbsp;</li></ul>', "- \n- a");
        $this->assertHtmlGivesMarkdown('<table><tr><th>&nbsp;a&nbsp;</th></tr><tr><td>&nbsp;</td></tr></table>', "| a |\n|---|\n|  |", [], [new TableConverter()]);
    }

    public function testSetOption(): void
    {
        $markdown = new HtmlConverter();
        $markdown->getConfig()->setOption('strip_tags', true);
        $result = $markdown->convert('<span>Strip</span>');

        $this->assertEquals('Strip', $result);
    }

    public function testInvoke(): void
    {
        $markdown = new HtmlConverter();
        $markdown->getConfig()->setOption('strip_tags', true);
        $result = $markdown('<span>Strip</span>');

        $this->assertEquals('Strip', $result);
    }

    public function testSanitization(): void
    {
        $html     = '<pre><code>&lt;script type = "text/javascript"&gt; function startTimer() { var tim = window.setTimeout("hideMessage()", 5000) } &lt;/head&gt; &lt;body&gt;</code></pre>';
        $markdown = '```' . "\n" . '<script type = "text/javascript"> function startTimer() { var tim = window.setTimeout("hideMessage()", 5000) } </head> <body>' . "\n```";
        $this->assertHtmlGivesMarkdown($html, $markdown);
        $this->assertHtmlGivesMarkdown('<p>&gt; &gt; Look at me! &lt; &lt;</p>', '&gt; &gt; Look at me! &lt; &lt;');
        $this->assertHtmlGivesMarkdown('<p>&gt; &gt; <b>Look</b> at me! &lt; &lt;<br />&gt; Just look at me!</p>', "&gt; &gt; **Look** at me! &lt; &lt;  \n&gt; Just look at me!");
        $this->assertHtmlGivesMarkdown('<p>Foo<br>--<br>Bar<br>Foo--</p>', "Foo  \n\\--  \nBar  \nFoo--");
        $this->assertHtmlGivesMarkdown('<p>Foo<br>=<br>Bar<br>===<br>a = b<br>= =<br>=<em>x</em></p>', "Foo  \n\\=  \nBar  \n\\===  \na = b  \n= =  \n=*x*");
        $this->assertHtmlGivesMarkdown('<p>Foo<br>   ===&nbsp;</p>', "Foo  \n \\===");
        $this->assertHtmlGivesMarkdown('<p>Foo<br>=<br>Bar</p>', "Foo\n\\=\nBar", ['hard_break' => true]);
        $this->assertHtmlGivesMarkdown('<ul><li>Foo<br>=</li><li>Bar<br>---</li></ul>', "- Foo  \n    \\=\n- Bar  \n    \\---");
        $this->assertHtmlGivesMarkdown('<blockquote>Foo<br>=<br>Bar<br>-</blockquote>', "> Foo  \n> \\=  \n> Bar  \n> \\-");
        $this->assertHtmlGivesMarkdown('<h1>Foo<br>=</h1>', "Foo  \n\\=\n========");
        $this->assertHtmlGivesMarkdown('<ul><li>Foo<br>=<pre>x</pre></li></ul>', "- Foo  \n    \\=\n    \n    ```\n    x\n    ```");
        $this->assertHtmlGivesMarkdown("<p>Foo<br>---\t</p>", "Foo  \n\\---");
        $this->assertHtmlGivesMarkdown('<div>Thanks<br>--<br>Colin</div>', "<div>Thanks  \n--  \nColin</div>");
        $this->assertHtmlGivesMarkdown('<address>Thanks<br>=<br>Colin</address>', "<address>Thanks  \n=  \nColin</address>");
        $this->assertHtmlGivesMarkdown('<p><u>Foo<br>Bar</u><br>=</p>', "<u>Foo  \nBar</u>  \n\\=");
        $this->assertHtmlGivesMarkdown('<ul><li>Foo<br>- </li></ul>', "- Foo  \n    \\-");
        $this->assertHtmlGivesMarkdown('<ul><li>Foo<br>- Bar</li></ul>', "- Foo  \n    \\- Bar");
        $this->assertHtmlGivesMarkdown('Foo<br />* Bar', "Foo  \n\\* Bar");
        $this->assertHtmlGivesMarkdown("<p>123456789) Foo and 1234567890) Bar!</p>\n<p>1. Platz in 'Das große Backen'</p>", "123456789\\) Foo and 1234567890) Bar!\n\n1\\. Platz in 'Das große Backen'");
        $this->assertHtmlGivesMarkdown("<p>\n+ Siri works well for TV and movies<br>\n- No 4K support\n</p>", "\+ Siri works well for TV and movies  \n\- No 4K support");
        $this->assertHtmlGivesMarkdown('<p>You forgot the &lt;!--more--&gt; tag!</p>', 'You forgot the &lt;!--more--&gt; tag!');
    }

    /**
     * @dataProvider provideUnescapedNodes
     */
    #[DataProvider('provideUnescapedNodes')]
    public function testTextOfOtherNodesIsNotOutputAsHtml(string $html): void
    {
        $removeNodes = 'img script style iframe xmp noembed noframes plaintext';
        foreach ([['strip_tags' => true], ['strip_tags' => true, 'preserve_comments' => true], ['remove_nodes' => $removeNodes]] as $options) {
            foreach ([[], [new TableConverter()]] as $converters) {
                $converter = new HtmlConverter($options);
                foreach ($converters as $tableConverter) {
                    $converter->getEnvironment()->addConverter($tableConverter);
                }

                // Newer versions of libxml parse processing instructions as comments, which can be preserved
                $markdown = \preg_replace('/<!--(?!-?>)(?:(?!--).)*+-->/s', '', $converter->convert($html));
                $this->assertStringNotContainsString('<img', (string) $markdown);
            }
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideUnescapedNodes(): iterable
    {
        $unclosed = '<img src=x onerror=alert(1) a=\'';
        $link     = '<a href="http://a/\'">http://a/\'</a>';
        $encoded  = '&gt;&lt;img src=x onerror=alert(1)&gt;';

        foreach (['x', 'xml', 'a', 'b', 'blockquote', 'br', 'code', 'div', 'em', 'h1', 'h3', 'hr', 'li', 'p', 'pre', 'span', 'table', 'td', 'ul'] as $target) {
            yield $target . ' instruction' => ['<p>a<?' . $target . ' ' . $unclosed . '>' . $link . '</p>'];
            yield $target . ' instruction with entities' => ['<p>a<?' . $target . ' ' . $encoded . '></p>'];
            yield $target . ' instruction before the root' => ['<?' . $target . ' ' . $encoded . '><html><body><p>a</p></body></html>'];
            yield $target . ' instruction after the root' => ['<html><body><p>a</p></body></html><?' . $target . ' ' . $encoded . '>'];
            yield $target . ' instruction in the head' => ['<html><head><?' . $target . ' ' . $encoded . '></head><body><p>a</p></body></html>'];
            yield $target . ' instruction in a table' => ['<table><?' . $target . ' ' . $encoded . '><tr><td>a</td></tr></table>'];
        }

        foreach ([$encoded, '--' . $encoded, '<img src=x onerror=alert(1)>', '<style><img src=x onerror=alert(1)></style>', '<?x ' . $encoded . '>'] as $i => $payload) {
            yield 'after the root ' . $i => ['<p>a</p></html>' . $payload];
            yield 'after several roots ' . $i => ['<html><body><p>a</p></body></html><html><head><title>b</title></head><body>' . $payload . '</body></html>' . $payload];
            yield 'after a root without a body ' . $i => ['<title>a</title></head></html>' . $payload];
            yield 'comment without a body ' . $i => ['<!-- ' . $payload . ' --><title>a</title>'];
            yield 'instruction without a body ' . $i => ['<?x ' . $payload . '><title>a</title>'];
        }

        yield 'comment ended early without a body' => ['<!--><img src=x onerror=alert(1)>--><title>a</title>'];
        yield 'comment ended early after a root without a body' => ['<title>a</title></head></html><!--><img src=x onerror=alert(1)>-->'];

        yield 'doctype with a public identifier' => ['<!DOCTYPE html PUBLIC "' . $encoded . '"><p>a</p>'];
        yield 'doctype with a system identifier' => ['<!DOCTYPE html SYSTEM "' . $encoded . '"><p>a</p>'];
        yield 'doctype with both' => ['<!DOCTYPE html PUBLIC "' . $encoded . '" "' . $encoded . '"><p>a</p>'];

        foreach (['style', 'script', 'iframe', 'xmp', 'noembed', 'noframes', 'plaintext'] as $tag) {
            yield $tag => ['<p>a</p><' . $tag . '><b title="<img src=x onerror=alert(1)>"></b></' . $tag . '>'];
        }
    }

    public function testProcessingInstructions(): void
    {
        foreach ([[], ['strip_tags' => true]] as $options) {
            $this->assertHtmlGivesMarkdown('<p>a<?php echo 1; ?>b</p>', 'ab', $options);
            $this->assertHtmlGivesMarkdown('<?x y?><p>a</p><?x y?>', 'a', $options);
            $this->assertHtmlGivesMarkdown('<p><b><?x y?>a<?x y?></b><?x y?></p><?x y?><p>b</p>', "**a**\n\nb", $options);
        }

        // This would never finish if the text was moved into the instruction
        $this->assertHtmlGivesMarkdown('<p><?b x><b>y</b></p>', '**y**');
        $this->assertHtmlGivesMarkdown('<p><?em x><i>y</i></p>', '*y*');

        // Newer versions of libxml parse these as comments
        if (\LIBXML_VERSION >= 21400) {
            return;
        }

        $this->assertStringContainsString('<?php echo 1;', (new HtmlConverter())->convert('<pre><?php echo 1; ?></pre>'));
        $this->assertStringContainsString('`<?php echo 1;', (new HtmlConverter())->convert('<p><code><?php echo 1; ?></code></p>'));
    }

    public function testContentsAfterRootElement(): void
    {
        $this->assertHtmlGivesMarkdown('<html><body><p>a</p></body></html><p>b <b>c</b></p>', "a\n\nb **c**");
        $this->assertHtmlGivesMarkdown('<html><body><p>a</p></body></html><p>b</p></html><p>c</p>', "a\n\nb\n\nc");
        $this->assertHtmlGivesMarkdown('<html><body><p>a</p></body></html><html><head><title>t</title></head><body class="x"><p>b</p></body></html>', "a\n\nt\n\nb", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<html><body><p>a</p></body></html><script>b</script>', "a\n\n<script>b</script>");
        $this->assertHtmlGivesMarkdown('<html><body><p>a</p></body></html><script>b</script>', 'a', ['remove_nodes' => 'script']);
        $this->assertHtmlGivesMarkdown('<html><body><p>a</p></body></html><!-- b --><p>c</p>', "a\n\nc");
        $this->assertHtmlGivesMarkdown('<p>a</p></body><p>b</p>', "a\n\nb");
        $this->assertHtmlGivesMarkdown('<p>a</p></body><p>b</p><body><pre>&lt;img&gt;</pre>', "a\n\nb\n\n```\n<img>\n```");
        $this->assertHtmlGivesMarkdown('<p>a</p></body><div><p>b</p><body><pre>&lt;img&gt;</pre></div>', "a\n\n<div>b\n\n<body>\n\n```\n<img>\n```\n\n</body></div>");
        $this->assertHtmlGivesMarkdown('<p>a</p></body><div><p>b</p><body><code>&lt;b&gt;</code></div>', "a\n\n<div>b\n\n<body><code>&#60;b&#62;</code></body></div>");
        $this->assertHtmlGivesMarkdown('<title>a</title></head></html><p>b</p>', "a\n\nb", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<!-- c --><title>a</title>', '<title>a</title>');
        $this->assertHtmlGivesMarkdown('<!-- c --><title>a</title>', '<!-- c --><title>a</title>', ['preserve_comments' => true]);
    }

    public function testCodeInBodyAfterOtherContent(): void
    {
        $noFrames = '<head><noframes><body></noframes></head>';
        foreach ([$noFrames . 'b', $noFrames . '<p>b</p>', $noFrames . '<p>b</p>' . \str_repeat('<p></p>', 150), '<noframes><body></html><p>b</p>'] as $before) {
            $markdown = (new HtmlConverter())->convert($before . '<body><code>&lt;img&gt;</code>');
            $this->assertStringNotContainsString('<body>`<img>`', $markdown);

            $markdown = (new HtmlConverter())->convert($before . '<body><pre>&lt;img&gt;</pre>');
            $this->assertStringNotContainsString('<body>```', $markdown);
        }

        // Newer versions of libxml parse the contents of <noframes> as text
        if (\LIBXML_VERSION < 21400) {
            $this->assertHtmlGivesMarkdown($noFrames . 'b<body><pre>&lt;img&gt;</pre>', "<noframes><body></body></noframes></head>b\n\n<body>\n\n```\n<img>\n```");
        }

        $this->assertHtmlGivesMarkdown('<html><head><title>a</title></head><body><p><code>&lt;b&gt;</code></p></body></html>', '<title>a</title></head><body><code>&#60;b&#62;</code>');
    }

    public function testContentsOfStrippedRawTextTags(): void
    {
        $options = ['strip_tags' => true];
        $this->assertHtmlGivesMarkdown('<style>p > a {}</style><p>b</p>', "p &gt; a {}\n\nb", $options);
        $this->assertHtmlGivesMarkdown('<p>a <script>b[0] < c</script></p>', 'a b\\[0\\] &lt; c', $options);
        $this->assertHtmlGivesMarkdown('<p><style>`</style><code>&lt;img&gt;</code></p>', '&#96;`<img>`', $options);
        $this->assertHtmlGivesMarkdown('<p><style>\\</style><code>&lt;img&gt;</code></p>', '\\\\`<img>`', $options);

        // Kept as HTML, where escaping would change what it means
        $this->assertHtmlGivesMarkdown('<style>p > a {}</style>', '<style>p > a {}</style>');
    }

    /**
     * @dataProvider provideTildeFences
     */
    #[DataProvider('provideTildeFences')]
    public function testTildesInTextDoNotStartCodeBlock(string $before, string $after = ''): void
    {
        foreach ([[], ['strip_tags' => true], ['hard_break' => true], ['header_style' => 'atx']] as $options) {
            foreach (['<pre>%s</pre>', '<pre><code>%s</code></pre>'] as $code) {
                $markdown = (new HtmlConverter($options))->convert($before . \sprintf($code, "~~~\n&lt;img&gt;") . $after);
                $this->assertSame(1, \substr_count($markdown, '~~~'), $markdown);
            }
        }
    }

    /**
     * @return iterable<string, string[]>
     */
    public static function provideTildeFences(): iterable
    {
        yield 'after a block' => ['<p>a</p>~~~'];
        yield 'in a div' => ['<div>~~~</div>'];
        yield 'in a span' => ['<span>~~~</span>'];
        yield 'after a break in a list item' => ['<ul><li>a<br>~~~', '</li></ul>'];
        yield 'after a break in a blockquote' => ['<blockquote>a<br>~~~', '</blockquote>'];
        yield 'with an info string' => ['<p>a</p>~~~~ php'];
        yield 'after spaces' => ['<p>a</p>&#8203;<br>   ~~~'];
        yield 'split by an element' => ['<p>a</p>~<b></b>~~'];
        yield 'split by a comment' => ['<p>a</p>~~<!-- b -->~'];
        yield 'split by many elements' => ['<p>a</p>~' . \str_repeat('<b></b>', 150) . '~~'];
        yield 'split inside of a list marker' => ['<p>a</p>- ~<b></b>~~'];
    }

    public function testTildes(): void
    {
        $this->assertHtmlGivesMarkdown('<p>~~~a~~~</p>', '&#126;&#126;&#126;a&#126;&#126;&#126;');
        $this->assertHtmlGivesMarkdown('<p>~~a~~ takes ~5 minutes</p>', '~~a~~ takes ~5 minutes');
        $this->assertHtmlGivesMarkdown('<p><a href="https://example.com/~me">https://example.com/~me</a></p>', '<https://example.com/~me>');
        $this->assertHtmlGivesMarkdown('<p><code>~~~</code></p>', '`~~~`');
    }

    public function testLongRunsOfEmptySiblings(): void
    {
        $nest = static function (int $empty, string $html): string {
            return \str_repeat(\str_repeat('<p></p>', $empty) . '<section>', 5) . $html . \str_repeat('</section>', 5);
        };

        // What comes before is found up to a limit
        $empty = \str_repeat('<span></span>', 100);
        $this->assertHtmlGivesMarkdown('<p>a' . $empty . '<code>x</code></p>', 'a`x`', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<p>a\\' . $empty . '<!--c--></p>', 'a\\\\<!--c-->', ['strip_tags' => true, 'preserve_comments' => true]);
        $this->assertHtmlGivesMarkdown('<p>a</p><div>' . $nest(20, '<p>b</p>') . '</div>', "a\n\nb", ['strip_tags' => true]);

        // Past it, code and comments are kept apart from a backslash which could be there
        $empty .= '<span></span>';
        $this->assertHtmlGivesMarkdown('<p>a' . $empty . '<code>x</code></p>', 'a `x`', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<p>a\\' . $empty . '<!--c--></p>', 'a\\\\ <!--c-->', ['strip_tags' => true, 'preserve_comments' => true]);

        // Each comment leaves an empty sibling between the backslashes
        foreach ([50, 51, 52] as $count) {
            $run = \str_repeat('\\<!---->', $count);
            $this->assertHtmlGivesMarkdown('<p>' . $run . '<code>x</code></p>', \str_repeat('\\\\', $count) . ($count > 50 ? ' ' : '') . '`x`');
        }

        // The limit is for every level taken together
        $this->assertHtmlGivesMarkdown('<p>a</p><div>' . $nest(30, '<p>b</p>') . '</div>', "a\n\n\n\nb", ['strip_tags' => true]);

        $list = '<ul><li><pre>&lt;b&gt;</pre></li></ul>';
        $this->assertHtmlGivesMarkdown($nest(30, $list), "- ```\n    <b>\n    ```", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<ul><li>a' . $nest(10, $list) . '</li></ul>', "- a\n    \n    \n    - ```\n        <b>\n        ```", ['strip_tags' => true]);

        // Code in a list which might share its line with the item around it can't rely on a fence
        $this->assertHtmlGivesMarkdown('<ul><li>a<section>' . \str_repeat('<p></p>', 101) . $list . '</section></li></ul>', "- a\n    \n    \n    - <pre>&#60;b&#62;</pre>", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<ul><li>a' . $nest(30, $list) . '</li></ul>', "- a\n    \n    \n    - <pre>&#60;b&#62;</pre>", ['strip_tags' => true]);
    }

    public function testListItemsAfterOtherContentInTheList(): void
    {
        $pre  = '<li><pre>&lt;b&gt;</pre></li></ul>';
        $code = '<li><code>&lt;b&gt;</code></li></ul>';

        // The item would otherwise be in the same paragraph or HTML block, where its code might not be parsed as code
        $this->assertHtmlGivesMarkdown('<ul><li>a</li>b' . $pre, "- a\nb\n\n- ```\n    <b>\n    ```");
        $this->assertHtmlGivesMarkdown('<ul><li>a</li>b<i></i> <!----> <i></i>' . $code, "- a\nb  \n\n- `<b>`");
        $this->assertHtmlGivesMarkdown('<ul><div>a</div>' . $code, "<div>a</div>\n\n- `<b>`");
        $this->assertHtmlGivesMarkdown('<ul><div>a</div><li>b</li>' . $code, "<div>a</div>\n\n- b\n- `<b>`");
        $this->assertHtmlGivesMarkdown('<ul><div>a</div><br>' . $code, "<div>a</div>  \n\n- `<b>`");
        $this->assertHtmlGivesMarkdown('<ol>a<br><li><pre>&lt;b&gt;</pre></li></ol>', "a  \n\n2. ```\n    <b>\n    ```");
        $this->assertHtmlGivesMarkdown('<ol>a<li>b</li><li><pre>&lt;b&gt;</pre></li></ol>', "a\n\n2. b\n3. ```\n    <b>\n    ```");
        $this->assertHtmlGivesMarkdown('<ul><b>a</b><li>b<p>c</p></li><li>d<blockquote>e</blockquote></li></ul>', "**a**\n\n- b\n    \n    c\n- d\n    \n    > e");

        // There's already one after some of it
        $this->assertHtmlGivesMarkdown('<ul><div>a</div><p>b</p>' . $code, "<div>a</div>b\n\n- `<b>`");
        $this->assertHtmlGivesMarkdown('<ul>a<ul><li>b</li></ul>' . $code, "a\n\n- b\n\n- `<b>`");

        // It's still found after a long run of siblings without any output
        foreach ([99, 100, 101, 102] as $count) {
            $empty = \str_repeat('<!---->', $count);
            $this->assertHtmlGivesMarkdown('<ul><li>a</li>b' . $empty . $pre, "- a\nb\n\n- ```\n    <b>\n    ```");
            $this->assertHtmlGivesMarkdown('<ul><div>a</div>' . $empty . $code, "<div>a</div>\n\n- `<b>`");
        }

        // Nothing can be put before an item where everything has to stay on one line
        $this->assertHtmlGivesMarkdown('<p><a href="u"><ul>a<li><pre>&lt;b&gt;</pre></li></ul></a></p>', '[a- <pre>&#60;b&#62;</pre>](u)');

        // A comment only affects what's on the same line
        $this->assertHtmlGivesMarkdown('<ul><li>a</li><!--b--><li><pre>&lt;b&gt;</pre></li>' . $pre, "- a\n<!--b-->- <pre>&#60;b&#62;</pre>\n- ```\n    <b>\n    ```", ['preserve_comments' => true]);
    }

    public function testNestedOrderedListWhichCannotInterruptAParagraph(): void
    {
        $pre = '<li><pre>&lt;b&gt;</pre></li></ol></li></ul>';

        $this->assertHtmlGivesMarkdown('<ul><li>a<ol>' . $pre, "- a\n    1. ```\n        <b>\n        ```");
        $this->assertHtmlGivesMarkdown('<ul><li>a<ol start="2">' . $pre, "- a\n    \n    2. ```\n        <b>\n        ```");
        $this->assertHtmlGivesMarkdown('<ul><li>a<ol start="0">' . $pre, "- a\n    \n    0. ```\n        <b>\n        ```");
        $this->assertHtmlGivesMarkdown('<ul><li>a<ol><li></li>' . $pre, "- a\n    \n    1. \n    2. ```\n        <b>\n        ```");
        $this->assertHtmlGivesMarkdown('<ul><li><p>a</p><ol start="2">' . $pre, "- a\n    \n    2. ```\n        <b>\n        ```");
    }

    public function testDeeplyNestedBlockquotes(): void
    {
        $nest = static function (int $levels, string $html): string {
            return \str_repeat('<blockquote>', $levels) . $html . \str_repeat('</blockquote>', $levels);
        };

        foreach ([31 => 31, 32 => 32, 33 => 32, 34 => 32, 200 => 32] as $levels => $expected) {
            $this->assertHtmlGivesMarkdown($nest($levels, 'a'), \str_repeat('> ', $expected) . 'a');
        }

        // Only those which contain each other are counted
        $this->assertHtmlGivesMarkdown(\str_repeat('<blockquote>a</blockquote>', 40), \rtrim(\str_repeat("> a\n\n", 40)));

        // Whatever is past the limit is still kept apart from what's around it
        $prefix   = \str_repeat('> ', 32);
        $expected = $prefix . \implode("\n" . $prefix . "\n" . $prefix, ['a', 'b', 'c', 'd']);
        $markdown = (new HtmlConverter())->convert($nest(32, 'a<blockquote>b</blockquote><blockquote>c</blockquote>d'));
        $this->assertEquals($expected, \preg_replace('/(?:\n(?:> )+(?=\n)){2,}/', "\n" . $prefix, $markdown));

        $this->assertHtmlGivesMarkdown($nest(31, '<li>a<blockquote><span>---</span></blockquote></li>'), \str_repeat('> ', 31) . '1. a> ---', ['strip_tags' => true]);

        // Only its first line gets a prefix where that's what keeps it from starting a line
        $this->assertHtmlGivesMarkdown($nest(32, '<b>a<blockquote>b<br>c</blockquote></b>'), $prefix . "**a> b  \n" . $prefix . 'c**');
    }

    /**
     * @dataProvider provideInlineContentsPastTheNestingLimit
     */
    #[DataProvider('provideInlineContentsPastTheNestingLimit')]
    public function testInlineContentsPastTheNestingLimitAreNotSplitUp(string $html, string $expected): void
    {
        foreach ([1, 32, 100] as $levels) {
            $html2    = \str_repeat('<blockquote>', $levels) . $html . \str_repeat('</blockquote>', $levels);
            $markdown = (new HtmlConverter(['strip_tags' => true]))->convert($html2);
            $this->assertSame($expected, \preg_replace('/^(?:> ){1,32}/m', '', $markdown));
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideInlineContentsPastTheNestingLimit(): iterable
    {
        yield 'link' => ['a<a href="u"><blockquote>b</blockquote></a>', 'a[> b](u)'];
        yield 'list in a link' => ['a<a href="u"><ol><li>b</li><li>c</li></ol></a>', "a[1. b\n2. c](u)"];
        yield 'list in bold text' => ['a<b><ol><li>b</li><li><span>10. c</span></li></ol></b>', "a**1. b\n2. 10. c**"];
        yield 'heading' => ['<h3>a<blockquote><span>1. b</span></blockquote></h3>', '### a> 1. b'];
        yield 'empty blockquote in bold text' => ['a<b><blockquote></blockquote></b>- b', 'a**>** - b'];
    }

    public function testCodeInTablesPastTheNestingLimit(): void
    {
        $open  = \str_repeat('<blockquote>', 32);
        $close = \str_repeat('</blockquote>', 32);
        $code  = '<pre>&lt;b&gt;</pre>';

        foreach (['<blockquote>' . $code . '</blockquote>', '<ul><li>' . $code . '</li></ul>'] as $element) {
            foreach (['<tr><td>%s</td></tr>', '<tr><th>%s</th></tr>', '<caption>%s</caption>'] as $part) {
                $html = $open . '<table>' . \sprintf($part, $element) . '</table>' . $close;

                foreach ([false, true] as $stripTags) {
                    // The whole code block has to be at the same level, as it would otherwise end early
                    $converter = new HtmlConverter(['strip_tags' => $stripTags]);
                    $prefix    = "\n" . \str_repeat('> ', 32);
                    $this->assertStringContainsString($prefix . '```' . $prefix . '<b>' . $prefix . '```', "\n" . $converter->convert($html));

                    $converter->getEnvironment()->addConverter(new TableConverter());
                    $this->assertStringNotContainsString('<b>', $converter->convert($html));
                }
            }
        }
    }

    public function testDeeplyNestedLists(): void
    {
        $nest = static function (int $levels, string $tag, string $html): string {
            return \str_repeat('<' . $tag . '><li>', $levels) . $html . \str_repeat('</li></' . $tag . '>', $levels);
        };

        foreach ([31 => 31, 32 => 32, 33 => 32, 100 => 32] as $levels => $expected) {
            $this->assertHtmlGivesMarkdown($nest($levels, 'ul', 'a'), \str_repeat('- ', $expected) . 'a');
            $this->assertHtmlGivesMarkdown($nest($levels, 'ol', 'a'), \str_repeat('1. ', $expected) . 'a');
        }

        // Blockquotes and list items are counted together
        $html = \str_repeat('<blockquote><ul><li>', 20) . 'a' . \str_repeat('</li></ul></blockquote>', 20);
        $this->assertHtmlGivesMarkdown($html, \str_repeat('> - ', 16) . 'a');

        // Each item past the limit is a block of its own
        $prefix = \str_repeat('> ', 31);
        $lines  = ['- a', '    ', '    b', '    ', '    c'];
        $html   = \str_repeat('<blockquote>', 31) . '<ul><li>a<ul><li>b</li><li>c</li></ul></li></ul>' . \str_repeat('</blockquote>', 31);
        $this->assertHtmlGivesMarkdown($html, $prefix . \implode("\n" . $prefix, $lines));
    }

    /**
     * @dataProvider provideContentsPastTheNestingLimit
     */
    #[DataProvider('provideContentsPastTheNestingLimit')]
    public function testContentsPastTheNestingLimitAreStillEscaped(string $html, string $expected): void
    {
        foreach (['<blockquote>%s</blockquote>', '<ul><li>%s</li></ul>', 'x<ol start="5"><li>%s</li></ol>'] as $element) {
            foreach ([false, true] as $stripTags) {
                $html32   = \str_repeat('<blockquote>', 32) . \sprintf($element, $html) . \str_repeat('</blockquote>', 32);
                $markdown = (new HtmlConverter(['strip_tags' => $stripTags]))->convert($html32);
                $contents = \preg_replace('/^(?:> ){32}/m', '', $markdown);
                $this->assertIsString($contents);
                $contents = \preg_replace('/^x\n\n+/', '', $contents);
                $this->assertSame($expected, $contents);
            }
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideContentsPastTheNestingLimit(): iterable
    {
        yield 'bullet' => ['- a', '\- a'];
        yield 'number' => ['1. a', '1\. a'];
        yield 'quote' => ['&gt; a', '&gt; a'];
        yield 'heading' => ['# a', '\# a'];
        yield 'fence' => ['~~~', '&#126;&#126;&#126;'];
        yield 'HTML' => ['&lt;b&gt;', '&lt;b&gt;'];
        yield 'code' => ['<code>&lt;b&gt;</code>', '`<b>`'];
        yield 'code block' => ['<pre>&lt;b&gt;' . "\n\n" . '- a</pre>', "```\n<b>\n\n- a\n```"];
    }

    public function testLongRunsOfWhitespaceAtTheEndAreTrimmed(): void
    {
        // Each of these takes up a different number of bytes
        foreach (["\u{A0}", "\u{2007}", "\u{A0}\u{2007} \u{3000}\n"] as $whitespace) {
            foreach ([1, 50, 85, 86, 127, 128, 129, 1000] as $count) {
                $spaces = \str_repeat($whitespace, $count);
                foreach (['a', "\u{E9}", "\u{1F600}"] as $text) {
                    $this->assertHtmlGivesMarkdown('<blockquote>' . $text . $spaces . '</blockquote>', '> ' . $text);
                    $this->assertHtmlGivesMarkdown('<ul><li>' . $text . $spaces . '</li></ul>', '- ' . $text);
                }
            }
        }
    }

    public function testCommentsBetweenListItems(): void
    {
        $html = "<ul>\n  <li>a</li>\n  <!-- b -->\n  <li>c</li>\n  <!-- d -->\n  <!-- e -->\n  <li><pre>f</pre></li>\n</ul>";
        $this->assertHtmlGivesMarkdown($html, "- a\n- c\n- ```\n    f\n    ```");

        $this->assertHtmlGivesMarkdown("<ul>\n  <!-- a -->\n  <li>b</li>\n</ul>", '- b');

        // Spaces between anything else still keep it apart
        $this->assertHtmlGivesMarkdown('<ul><b>a</b> <i>b</i></ul>', '**a** *b*');
        $this->assertHtmlGivesMarkdown('<ul><li>a<ul><b></b> <i>b</i></ul></li></ul>', '- a *b*');
    }

    public function testInstatiationWithEnvironment(): void
    {
        $markdown = new HtmlConverter(new Environment([]));

        $htmlH3 = '<h3>Test</h3>';
        $result = $markdown->convert($htmlH3);
        $this->assertEquals($htmlH3, $result);

        $htmlH4 = '<h4>Test</h4>';
        $result = $markdown->convert($htmlH4);
        $this->assertEquals($htmlH4, $result);
    }
}
