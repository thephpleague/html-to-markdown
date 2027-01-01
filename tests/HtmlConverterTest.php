<?php

declare(strict_types=1);

namespace League\HTMLToMarkdown\Test;

use League\HTMLToMarkdown\Configuration;
use League\HTMLToMarkdown\Converter\BlockquoteConverter;
use League\HTMLToMarkdown\Converter\CodeConverter;
use League\HTMLToMarkdown\Converter\ConverterInterface;
use League\HTMLToMarkdown\Converter\DefaultConverter;
use League\HTMLToMarkdown\Converter\DivConverter;
use League\HTMLToMarkdown\Converter\EmphasisConverter;
use League\HTMLToMarkdown\Converter\HardBreakConverter;
use League\HTMLToMarkdown\Converter\HeaderConverter;
use League\HTMLToMarkdown\Converter\LinkConverter;
use League\HTMLToMarkdown\Converter\ListBlockConverter;
use League\HTMLToMarkdown\Converter\ListItemConverter;
use League\HTMLToMarkdown\Converter\ParagraphConverter;
use League\HTMLToMarkdown\Converter\PreformattedConverter;
use League\HTMLToMarkdown\Converter\StrikethroughConverter;
use League\HTMLToMarkdown\Converter\TableConverter;
use League\HTMLToMarkdown\Converter\TextConverter;
use League\HTMLToMarkdown\ElementInterface;
use League\HTMLToMarkdown\Environment;
use League\HTMLToMarkdown\HtmlConverter;
use League\HTMLToMarkdown\PreConverterInterface;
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
        $this->assertHtmlGivesMarkdown('<a href="u"><div>x](y)</div></a>', '[x&#93;(y)](u)', ['strip_tags' => true]);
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

    public function testLineBreaksInHeaders(): void
    {
        // An ATX heading is a single line
        $this->assertHtmlGivesMarkdown('<h3>Foo<br>Bar</h3>', '### Foo<br>Bar');
        $this->assertHtmlGivesMarkdown('<h3>Foo<br>Bar</h3>', '### Foo<br>Bar', ['hard_break' => true]);
        $this->assertHtmlGivesMarkdown('<h1>Foo<br>Bar</h1>', '# Foo<br>Bar', ['header_style' => 'atx']);
        $this->assertHtmlGivesMarkdown('<blockquote><h2>Foo<br>Bar</h2></blockquote>', '> ## Foo<br>Bar');
        $this->assertHtmlGivesMarkdown('<h3><b>Foo<br>Bar</b></h3>', '### **Foo<br>Bar**');
        $this->assertHtmlGivesMarkdown('<h3><br>Foo</h3>', '### <br>Foo');

        // A blank line would end a setext heading
        $this->assertHtmlGivesMarkdown('<h2>Foo<br>Bar</h2>', "Foo  \nBar\n---------");
        $this->assertHtmlGivesMarkdown('<h2>Foo<br><br>Bar</h2>', "Foo<br><br>Bar\n--------------");
        $this->assertHtmlGivesMarkdown('<h2>Foo<br><br>Bar</h2>', "Foo<br><br>Bar\n--------------", ['hard_break' => true]);

        // One at the end would put a blank line before the underline, making a paragraph and a horizontal rule
        $this->assertHtmlGivesMarkdown('<h2>Foo<br></h2>', "Foo  \n-----");
        $this->assertHtmlGivesMarkdown('<h2>Foo<br></h2>', "Foo\n---", ['hard_break' => true]);
        $this->assertHtmlGivesMarkdown('<h2><b>Foo<br></b><br></h2><p>Bar</p>', "**Foo**   \n----------\n\nBar");
        $this->assertHtmlGivesMarkdown('<h2><br></h2><p>Bar</p>', 'Bar');

        // Emphasis with only breaks in it
        $this->assertHtmlGivesMarkdown('<h3>Foo<b><br></b>Bar</h3>', '### Foo<br>Bar');
        $this->assertHtmlGivesMarkdown('<h2>Foo<b><br></b>Bar</h2>', "Foo  \nBar\n---------");
        $this->assertHtmlGivesMarkdown('<h2>Foo<b><br></b><i><br></i>Bar</h2>', "Foo  \n<br>Bar\n-------------");
        $this->assertHtmlGivesMarkdown('<h2>Foo<b><br><br></b>Bar</h2>', "Foo<br><br>Bar\n--------------");
        $this->assertHtmlGivesMarkdown('<h2>Foo<br><b><br></b></h2>', "Foo    \n-------");

        // A comment at the start of a line would start an HTML block
        $this->assertHtmlGivesMarkdown('<h2>Foo<br><!--x-->Bar</h2>', "Foo<br><!--x-->Bar\n------------------", ['preserve_comments' => true]);
        $this->assertHtmlGivesMarkdown('<h2>Foo<br><!--x-->Bar</h2>', "Foo  \nBar\n---------");

        // Nothing is output for what's after these
        $this->assertHtmlGivesMarkdown('<h2>Foo<br><!--x--></h2>', "Foo  \n-----");
        $this->assertHtmlGivesMarkdown('<h2>Foo<br><b><!--x--></b></h2>', "Foo  \n-----");
        $this->assertHtmlGivesMarkdown('<h2>Foo<br><span></span></h2>', "Foo  \n-----", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<h2>Foo<br><code></code></h2>', "Foo  \n-----");
        $this->assertHtmlGivesMarkdown('<h2>Foo<br><a></a></h2>', "Foo  \n-----", ['strip_placeholder_links' => true]);
        $this->assertHtmlGivesMarkdown('<h2>Foo<br><a name="x"><br></a><br></h2>', "Foo      \n---------", ['strip_placeholder_links' => true]);
        $this->assertHtmlGivesMarkdown('<h2>Foo<br><a name="x">Bar</a></h2>', "Foo  \nBar\n---------", ['strip_placeholder_links' => true]);
        $this->assertHtmlGivesMarkdown('<h2>Foo<br><code>x</code></h2>', "Foo  \n`x`\n---------");
        $this->assertHtmlGivesMarkdown('<h2>Foo<br>&nbsp;</h2>', "Foo  \n-----");
        $this->assertHtmlGivesMarkdown('<h2>Foo<br><b>&nbsp;</b></h2>', "Foo  \n-----");
        $this->assertHtmlGivesMarkdown('<h3>Foo<br>&nbsp;</h3>', '### Foo  ');
        $this->assertHtmlGivesMarkdown('<h3>Foo<br>&nbsp;Bar</h3>', "### Foo<br>\u{A0}Bar");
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
     * @dataProvider provideLoneBreaksInEmphasis
     *
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideLoneBreaksInEmphasis')]
    public function testLoneBreaksInEmphasis(string $html, array $options = []): void
    {
        $markdown = (new HtmlConverter($options))->convert(\str_replace('CODE', '<ul><li><code>&lt;b&gt;</code></li></ul>', $html));

        // It would start an HTML block, where the code isn't parsed as such
        $this->assertStringContainsString('- `<b>`', $markdown);
        $this->assertSame(0, \preg_match('~^(?:[^<\n]*[\s>\x{FEFF}])?<br>[\s\x{FEFF}]*$~mu', $markdown));
    }

    /**
     * @dataProvider provideLoneBreaksNextToOutputOfOtherConverters
     */
    #[DataProvider('provideLoneBreaksNextToOutputOfOtherConverters')]
    public function testLoneBreaksNextToOutputOfOtherConverters(string $html, string $output): void
    {
        $converter = new class ($output) implements ConverterInterface {
            /** @var string */
            private $output;

            public function __construct(string $output)
            {
                $this->output = $output;
            }

            public function convert(ElementInterface $element): string
            {
                return $this->output;
            }

            /**
             * @return string[]
             */
            public function getSupportedTags(): array
            {
                return ['u'];
            }
        };

        $htmlConverter = new HtmlConverter(['strip_placeholder_links' => true]);
        $htmlConverter->getEnvironment()->addConverter($converter);

        $this->assertStringNotContainsString('<br>', $htmlConverter->convert($html));
    }

    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function provideLoneBreaksNextToOutputOfOtherConverters(): iterable
    {
        // Whatever JavaScript or Python take as whitespace, or could be left out of the output
        foreach (["\x01", "\v", "\f", "\x1B", "\x1F", "\u{85}", "\u{A0}", "\u{1680}", "\u{2000}", "\u{2028}", "\u{2029}", "\u{202F}", "\u{205F}", "\u{3000}", "\u{FEFF}"] as $space) {
            yield 'before ' . \bin2hex($space) => ['<b>A<hr><br><u></u><br>B</b>', $space];
        }

        yield 'after a carriage return' => ['<b>A<u></u><a><br><br></a><hr>B</b>', "\r---\r"];
        yield 'after a byte order mark' => ['<b>A<hr><u></u><a><br><br></a><hr>B</b>', "\u{FEFF}"];
        yield 'after a blockquote marker without a space' => ['<b>A<hr><u></u><a><br><br></a><hr>B</b>', "\n>"];
        yield 'after a control character' => ['<b>A<hr><u></u><a><br><br></a><hr>B</b>', "\x01"];
    }

    public function testBreaksInEmphasisWithInvalidOutputOfOtherConverters(): void
    {
        $converter = $this->createStub(ConverterInterface::class);
        $converter->method('getSupportedTags')->willReturn(['u']);
        $converter->method('convert')->willReturn("\xC3");

        $environment = Environment::createDefaultEnvironment(['strip_tags' => true]);
        $environment->addConverter($converter);

        $this->assertStringNotContainsString('<br>', (new HtmlConverter($environment))->convert('<b>A<br><br><u></u>B</b>'));
    }

    public function testLoneBreaksInStrikethrough(): void
    {
        $converter = $this->createStub(ConverterInterface::class);
        $converter->method('getSupportedTags')->willReturn(['u']);
        $converter->method('convert')->willReturn("\n");

        $this->assertHtmlGivesMarkdown('<del>A<u></u><br><u></u><br>B</del>', "~~A\n\n<br>B~~", [], [$converter, new StrikethroughConverter()]);

        // Only once the outermost one is converted is it known whether there's anything else on the line
        $this->assertHtmlGivesMarkdown('<del>A<u></u><s><br></s>B</del>', "~~A\n<br>B~~", [], [$converter, new StrikethroughConverter()]);
    }

    public function testConsecutiveBreaksInsideOfAnExtendedEmphasisConverter(): void
    {
        $converter = new class extends EmphasisConverter {
            protected function getNormTag(?ElementInterface $element): string
            {
                return $element !== null && $element->getTagName() === 'mark' ? 'strong' : parent::getNormTag($element);
            }

            /**
             * @return string[]
             */
            public function getSupportedTags(): array
            {
                return ['em', 'i', 'strong', 'b', 'mark'];
            }
        };

        $html = '<p>c.<mark> b<em><br><br></em>c.</mark> b</p>';
        $this->assertHtmlGivesMarkdown($html, 'c. **b<br><br>c.** b', [], [$converter]);
        $this->assertHtmlGivesMarkdown($html, 'c. **b<br><br>c.** b', [], [$converter, new StrikethroughConverter()]);
    }

    public function testLoneBreaksInEmphasisWithOtherConverters(): void
    {
        $html = '<ul><li><b><ul><li>A</li></ul><br><i></i><ul><li><code>&lt;b&gt;</code></li></ul></b></li></ul>';

        $converter = new class implements ConverterInterface {
            public function convert(ElementInterface $element): string
            {
                return '__' . $element->getValue() . '__';
            }

            /**
             * @return string[]
             */
            public function getSupportedTags(): array
            {
                return ['b'];
            }
        };
        $this->assertHtmlGivesMarkdown($html, "- __\n    - A\n    \n    \n    - `<b>`\n    \n    __", [], [$converter]);

        $environment = new Environment(['strip_tags' => true]);
        foreach ([new CodeConverter(), new HardBreakConverter(), new ListBlockConverter(), new ListItemConverter(), new TextConverter()] as $converter) {
            $environment->addConverter($converter);
        }

        $this->assertSame("-   - A\n    \n    \n    - <code>&#60;b&#62;</code>", (new HtmlConverter($environment))->convert($html));
    }

    /**
     * @return iterable<string, array{0: string, 1?: array<string, mixed>}>
     */
    public static function provideLoneBreaksInEmphasis(): iterable
    {
        yield 'between lists' => ['<ul><li><b><ul><li>A</li></ul><br><i></i>CODE</b></li></ul>'];
        yield 'after a thematic break' => ['<ul><li><b><hr>---<br><i></i><br><i></i>CODE</b></li></ul>'];
        yield 'after an empty list item' => ['<ul><li><b><hr>-<br><i></i><br><i></i>CODE</b></li></ul>'];
        yield 'after an empty heading' => ['<ul><li><b><h3>A</h3>---<h4></h4><br><i></i>CODE</b></li></ul>', ['hard_break' => true]];
        yield 'at the end of a link' => ['<b><a href="/x"><ul><li>A</li></ul><br><br></a>CODE</b>'];
        yield 'after a definition list marker' => ['<b><a href="/x">Term<h4></h4>: <br><br></a>CODE</b>'];
        yield 'after a numbered list marker' => ['<b><a href="/x">Term<h4></h4>1) <br><br></a>CODE</b>'];
        yield 'before a no-break space' => ['<ul><li><b><hr><br>&nbsp;<br>ACODE</b></li></ul>'];
        yield 'before a narrow no-break space' => ['<ul><li><b><hr><br>&#8239;<br>ACODE</b></li></ul>'];
        yield 'before a byte order mark' => ['<ul><li><b><hr><br>&#65279;<br>ACODE</b></li></ul>'];
        yield 'in a stripped link' => ['<b><hr><a><br><br></a>CODE</b>', ['strip_placeholder_links' => true]];
        yield 'after a list marker' => ['<b><ul><li>A</li></ul>- <a><br><br></a>CODE</b>', ['strip_placeholder_links' => true]];
        yield 'at the start of a heading' => ['<h2><br><br>CODE</h2>'];
        yield 'between lists in a heading' => ['<ul><li><h2><ul><li>A</li></ul><br><i></i>CODE</h2></li></ul>'];
        yield 'after a thematic break in a heading' => ['<ul><li><h3><hr><br><i></i>CODE</h3></li></ul>'];
        yield 'in emphasis in a heading' => ['<ul><li><h2><hr><b><br></b><i><br></i><font></font>CODE</h2></li></ul>', ['strip_tags' => true]];
        yield 'at the end of a link in a heading' => ['<h2><a href="/x"><ul><li>A</li></ul><br><br></a>CODE</h2>'];
        yield 'before a no-break space in a heading' => ['<ul><li><h2><hr><br>&nbsp;<br>ACODE</h2></li></ul>'];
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
        $this->assertHtmlGivesMarkdown('<p><code><b>a</b><b>b</b></code></p>', '`ab`');
    }

    /**
     * @dataProvider provideEmphasisInsideOfTheSameKind
     *
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideEmphasisInsideOfTheSameKind')]
    public function testEmphasisInsideOfTheSameKind(string $html, string $expected, array $options = []): void
    {
        $this->assertHtmlGivesMarkdown($html, $expected, $options);
    }

    /**
     * @return iterable<string, array<mixed>>
     */
    public static function provideEmphasisInsideOfTheSameKind(): iterable
    {
        yield 'bold in bold' => ['<p><b><strong>foo</strong></b></p>', '**foo**'];
        yield 'italics in italics' => ['<p><i><em>foo</em></i></p>', '*foo*'];
        yield 'around part of the text' => ['<p><strong>foo <b>bar</b> baz</strong></p>', '**foo bar baz**'];
        yield 'at the end' => ['<p><strong>foo<strong>bar</strong></strong></p>', '**foobar**'];
        yield 'whitespace' => ['<p><b>foo<b> bar </b>baz</b></p>', '**foo bar baz**'];
        yield 'with the other kind in between' => ['<p><b><i><b>foo</b></i></b></p>', '***foo***'];
        yield 'next to the other kind' => ['<p><b>a<i>b</i><b><i>c</i>d</b></b></p>', '**a*bc*d**'];
        yield 'in code' => ['<p><b>a<b><code><b>b</b></code></b></b></p>', '**a`b`**'];
        yield 'in a block' => ['<b>a<p><b>b</b></p></b>', "**a**\n\n**b**"];
        yield 'with one of them removed' => ['<p><b>a<strong>b</strong><b>c</b></b></p>', '**ac**', ['remove_nodes' => 'strong']];
        yield 'with a link in between' => ['<p><b><a href="u"><b>foo</b></a></b></p>', '**[foo](u)**'];
        yield 'other kind only' => ['<p><b><i>foo</i></b></p>', '***foo***'];
        yield 'line breaks' => ['<p><b>foo<br><br><b>bar</b></b></p>', '**foo<br><br>bar**'];
        yield 'list marker after a line break' => ['<p><em>foo<br><em>1. bar</em></em></p>', "*foo  \n1\\. bar*"];
        yield 'heading underline after a line break' => ['<p><b>foo<br><b><strong>===</strong></b><br>bar</b></p>', "**foo  \n\\===  \nbar**"];
        yield 'heading underline in the other kind' => ['<p><b>foo<br><i>===</i><br>bar</b></p>', "**foo  \n*===*  \nbar**"];
        yield 'heading underline in several parts' => ['<p><b>foo<br><b>=</b>==<br>bar</b></p>', "**foo  \n\\===  \nbar**"];
        yield 'heading underline ending in nested emphasis' => ['<p><b>foo<br>=<b>==</b><br>bar</b></p>', "**foo  \n\\===  \nbar**"];
        yield 'heading underline split across a run' => ['<p><b>foo<br>=</b><b>==<br>bar</b></p>', "**foo  \n\\===  \nbar**"];
        yield 'heading underline after a line break and whitespace' => ['<p><b>foo<br>' . "\n" . '<b>===</b><br>bar</b></p>', "**foo  \n\\===  \nbar**"];
        yield 'list marker after a line break in a list item' => ['<ul><li><b>q<br><b>+</b> x</b></li></ul>', "- **q  \n    \\+ x**"];
        yield 'equals signs on the first line' => ['<p>a</p><p><b><b>===</b></b></p>', "a\n\n**===**"];
        yield 'punctuation before text' => ['<p><b>foo<b>bar:</b></b>baz</p>', '<b>foobar:</b>baz'];
        yield 'punctuation next to it' => ['<p><b><i><b>foo:</b></i>bar</b></p>', '**<i>foo:</i>bar**'];
        yield 'underscores' => ['<p><i>foo <i>bar</i> <b>a<b>b</b></b></i></p>', '_foo bar __ab___', ['italic_style' => '_', 'bold_style' => '__']];
        yield 'different delimiters' => ['<p><b><i><b>foo</b></i></b></p>', '**_foo_**', ['italic_style' => '_']];
        yield 'strip_tags' => ['<p><b><span><b>foo</b></span></b></p>', '**foo**', ['strip_tags' => true]];
    }

    public function testEmphasisInsideOfATableInsideOfTheSameKind(): void
    {
        $this->assertHtmlGivesMarkdown('<b>a<table><tr><th>b</th></tr><tr><td><b>c</b> d</td></tr></table></b>', "**a| b |\n|---|\n| **c** d |** ", [], [new TableConverter()]);
    }

    public function testNestedEmphasisWithCustomConverters(): void
    {
        $extended = new class extends EmphasisConverter {
            public function convert(ElementInterface $element): string
            {
                return $element->getAttribute('style') === '' ? parent::convert($element) : $element->getValue();
            }
        };
        $this->assertHtmlGivesMarkdown('<p><b style="font-weight:normal">a <b>b</b></b></p>', 'a **b**', [], [$extended]);

        $other = new class implements ConverterInterface {
            public function convert(ElementInterface $element): string
            {
                return '==' . $element->getValue() . '==';
            }

            /**
             * @return string[]
             */
            public function getSupportedTags(): array
            {
                return ['strong'];
            }
        };
        $this->assertHtmlGivesMarkdown('<p><b>a <b>b</b> <strong>c</strong></b></p>', '**a b ==c==**', [], [$other]);
    }

    public function testConverterExtendingTheOneForEmphasisLeavesWhatFollowsAlone(): void
    {
        $mark = new class extends EmphasisConverter {
            /**
             * @return string[]
             */
            public function getSupportedTags(): array
            {
                return ['mark'];
            }
        };

        $this->assertHtmlGivesMarkdown('<p><i>x</i><mark>a</mark> b <u>c</u> d</p>', '*x***a** b <u>c</u> d', [], [$mark]);
        $this->assertHtmlGivesMarkdown('<p><i>x</i><mark>a</mark><style><b></style></p>', '*x***a**', [], [$mark]);
        $this->assertHtmlGivesMarkdown("<mark><pre>a</pre></mark><pre>\n\n&lt;b&gt;</pre>", "**<pre>a</pre>**\n\n```\n\n<b>\n```", [], [$mark]);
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
        yield 'code with empty highlighting before text' => ['<p><b>Note:</b><code><i></i></code>text</p>', '<b>Note:</b>text'];
        yield 'code with removed text before text' => ['<p><b>Note:</b><code><i>x</i></code>text</p>', '<b>Note:</b>text', ['remove_nodes' => 'i']];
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
        yield 'highlighted code after' => ['<p><b>Note:</b><code><i>x</i></code>text</p>', '**Note:**`x`text'];
        yield 'code with only a break after' => ['<p><b>Note:</b><code><br></code>text</p>', '<b>Note:</b>text'];
        yield 'emphasis of the other kind after' => ['<p><b>Note:</b><em>text</em></p>', '**Note:**_text_', ['italic_style' => '_']];
        yield 'whitespace in emphasis of the other kind after' => ['<p><b>Note:</b><em> text</em></p>', '**Note:** _text_', ['italic_style' => '_']];
        yield 'preserved comment after' => ['<p><b>Note:</b><!-- keep -->text</p>', '**Note:**<!-- keep -->text', ['preserve_comments' => ['keep']]];
        yield 'placeholder link after' => ['<p><b>Note:</b><a>text</a></p>', '**Note:**<a>text</a>'];
        yield 'inside of a placeholder link' => ['<p>foo<a><em>(bar)</em></a></p>', 'foo<a>*(bar)*</a>'];

        // Only so many levels are looked through, past which the delimiters are used as before
        $nested = static function (int $levels, string $content): string {
            return \str_repeat('<my_tag>', $levels) . $content . \str_repeat('</my_tag>', $levels);
        };

        yield 'nested in many levels' => ['<p>x' . $nested(9, '<b>.a.</b>') . '</p>', 'x<b>.a.</b>'];
        yield 'nested in too many levels' => ['<p>x' . $nested(10, '<b>.a.</b>') . '</p>', 'x**.a.**'];
    }

    /**
     * @dataProvider provideStrikethrough
     *
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideStrikethrough')]
    public function testStrikethrough(string $html, string $expected, array $options = []): void
    {
        $this->assertHtmlGivesMarkdown($html, $expected, $options, [new StrikethroughConverter()]);
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2?: array<string, mixed>}>
     */
    public static function provideStrikethrough(): iterable
    {
        $stripTags = ['strip_tags' => true];

        yield 'del' => ['<p>Was <del>$20</del></p>', 'Was ~~$20~~'];
        yield 's' => ['<p>Was <s>$20</s></p>', 'Was ~~$20~~'];
        yield 'strike' => ['<p>Was <strike>$20</strike></p>', 'Was ~~$20~~'];
        yield 'only 0' => ['<del>0</del>', '~~0~~'];
        yield 'other formatting' => ['<del>a <b>b</b> <a href="u">c</a> <code>d</code></del>', '~~a **b** [c](u) `d`~~'];
        yield 'inside of other formatting' => ['<p><b><del>a</del> b</b></p>', '**~~a~~ b**'];
        yield 'code after a tag around it' => ['<p><span><del>a</del></span><code>b</code></p>', '<span>~~a~~</span>`b`'];
        yield 'list items' => ['<ul><li><s>a</s></li><li>b</li></ul>', "- ~~a~~\n- b"];

        // Runs
        yield 'empty one before' => ['<del></del><del>Text</del>', '~~Text~~'];
        yield 'empty one after' => ['<del>Text</del><del></del>', '~~Text~~'];
        yield 'run' => ['<del>foo</del><s>bar</s><strike> baz</strike>', '~~foobar baz~~'];
        yield 'removed one after' => ['<del>foo</del><s>bar</s>', '~~foo~~', ['remove_nodes' => 's']];
        yield 'removed one between' => ['<del>foo</del><s>x</s><del>bar</del>', '~~foobar~~', ['remove_nodes' => 's']];
        yield 'run with a dropped comment in it' => ['<del>foo</del><!-- x --><del>bar</del>', '~~foo~~<del>bar</del>'];
        yield 'separated by a space' => ['<del>foo</del> <del>bar</del>', '~~foo~~ ~~bar~~'];

        // Whitespace
        yield 'spaces at the edges' => ['a<del> b </del>c', 'a ~~b~~ c'];
        yield 'no-break space at the end' => ['<del>a&nbsp;</del>b', "~~a~~\u{A0}b"];
        yield 'only a space' => ['a<del> </del>b', 'a b'];
        yield 'nothing' => ['a<del></del>b', 'ab'];

        // Next to text
        yield 'punctuation next to text' => ['<p><del>Old:</del>new</p>', '<del>Old:</del>new'];
        yield 'punctuation next to a space' => ['<p><del>Old:</del> new</p>', '~~Old:~~ new'];
        yield 'punctuation next to text, with strip_tags' => ['<p><del>Old:</del>new</p>', '~~Old:~~new', $stripTags];
        yield 'emphasis next to an empty one' => ['<p><b>Note:</b><del></del>text</p>', '<b>Note:</b>text'];

        // Nesting
        yield 'nested' => ['<del><strike>Text</strike></del>', '~~Text~~'];
        yield 'nested in part of it' => ['<del>a <s>b</s> c</del>', '~~a b c~~'];
        yield 'nested next to emphasis' => ['<p><del><b>a:</b><s>b</s></del></p>', '~~<b>a:</b>b~~'];
        yield 'nested in other formatting' => ['<del>a <b><s>b</s></b></del>', '~~a **b**~~'];
        yield 'emphasis on both sides of the end of a nested one' => ['<del><s><b>a</b></s><b>b</b></del>', '~~**ab**~~'];
        yield 'nested removed one' => ['<del>a<s>b</s></del>', '~~a~~', ['remove_nodes' => 's']];

        // Breaks
        yield 'break' => ['<del>a<br>b</del>', "~~a  \nb~~"];
        yield 'consecutive breaks' => ['<del>a<br><br>b</del>', '~~a<br><br>b~~'];
        yield 'consecutive breaks in emphasis' => ['<del>a<b><br><br></b>b</del>', '~~a<br><br>b~~'];
        yield 'consecutive breaks in one inside of emphasis' => ['<b>a<del><br><br></del>b</b>', '**a<br><br>b**'];
        yield 'consecutive breaks, one in a nested one' => ['<p><del>x<br><s><br>y</s></del></p>', '~~x<br><br>y~~'];
        yield 'break at the end' => ['<del>a<br></del>b', '~~a~~ b'];
        yield 'list marker after a break in a list item' => ['<ul><li>a<br><del>1. ~b</del></li></ul>', "- a  \n    ~~1\. \~b~~"];
        yield 'list marker after a break and one' => ['<blockquote><del>a</del><br>- b ~2</blockquote>', "> ~~a~~  \n> \\- b \~2"];
        yield 'break in a heading' => ['<h3><del>a<br>b</del></h3>', '### ~~a<br>b~~'];
        yield 'break at the end of a heading' => ['<h3>a<br><del><br></del></h3>', '### a    '];

        // Blocks
        yield 'paragraphs' => ['<del><p>A</p><p>B</p></del>', "<del>A\n\nB\n\n</del>"];
        yield 'paragraphs, with strip_tags' => ['<del><p>A</p><p>B</p></del>', "A\n\nB", $stripTags];
        yield 'stripped block before text' => ['<del><section>a</section></del>b', "a\n\nb", $stripTags];
        yield 'stripped block between text' => ['<p>x<del><section>a</section></del>b</p>', 'x a b', $stripTags];
        yield 'stripped block before text, inside of a link' => ['<a href="u"><del><section>a</section></del>b</a>', '[a b](u)', $stripTags];
        yield 'stripped block before text, inside of emphasis' => ['<b><del><section>a</section></del></b>c', '**a** c', $stripTags];
        yield 'stripped block in emphasis before one' => ['<b><section>a</section></b><del>b</del>', '**a** ~~b~~', $stripTags];
        yield 'paragraphs after another one' => ['<p>A</p><del><p>B</p></del><p>C</p>', "A\n\nB\n\nC", $stripTags];
        yield 'block at any depth' => ['<del><span><p>A</p></span></del>', "<del><span>A\n\n</span></del>"];
        yield 'block kept as HTML after a break' => ['<del>x<br><details>a</details>b</del>', "<del>x  \n<details>a</details>\nb</del>"];
        yield 'code block which can\'t be fenced' => ["<p><del><pre>```\na</pre><b>b</b></del></p>", "<pre>&#96;&#96;&#96;&#10;a</pre>\n**b**", $stripTags];
        yield 'inside of a block kept as HTML' => ['<div>a <del><code>b</code></del></div><del>c</del>', "<div>a ~~<code>b</code>~~</div>\n\n~~c~~"];
        yield 'tag at the start of one, with code' => ['<strike><label>a</label></strike> <code>b</code>', '~~<wbr><label>a</label>~~ <code>b</code>'];
        yield 'strike kept as HTML' => ['<p><strike>(a)</strike>b <code>c</code></p>', '<s>(a)</s>b `c`'];
        yield 'in a paragraph inside of a link' => ['<a href="u"><p>a</p><p><del>b</del></p></a>', "[a  \n~~b~~](u)"];
        yield 'block inside of code' => ['<del>a <code>b<div>c</div></code></del>', '~~a `b c`~~'];
        yield 'inside of code' => ['<del>a <code><del>b</del>c</code></del>', '~~a `bc`~~'];
        yield 'inside of a code block' => ["<pre><del>- a</del>\n<ins>+ b</ins></pre>", "```\n- a\n+ b\n```"];
        yield 'text which looks like a list marker after a stripped block' => ['<div>a</div><del>- b</del>', "a\n\n~~- b~~", $stripTags];
        yield 'text which looks like a list marker inside of one around a block' => ['<div>a</div><del>- b<p>c</p></del>', "a\n\n\\- b\n\nc", $stripTags];
        yield 'one inside of a paragraph inside of one' => ['<del><p>A <s>B</s></p></del>', "<del>A ~~B~~\n\n</del>"];
        yield 'one next to one around a block' => ['<del>A</del><del cite="u"><p>B</p></del>', "~~A~~<del cite=\"u\">B\n\n</del>"];
        yield 'one directly inside of one around a block' => ['<del>A <s>B</s><p>C</p></del>', "A ~~B~~\n\nC", $stripTags];
        yield 'run after one around a block' => ['<del><p>A</p></del><del>B</del><s>C</s>', "<del>A\n\n</del>~~BC~~"];
        yield 'run after one around a block, with strip_tags' => ['<del><p>A</p></del><del>B</del><s>C</s>', "A\n\n~~BC~~", $stripTags];
        yield 'runs on both sides of one around a block' => ['<del>A</del><s>B</s><del><p>C</p></del><del>D</del><s>E</s>', "~~AB~~\n\nC\n\n~~DE~~", $stripTags];
        yield 'removed one around a block in a run' => ['<del>A</del><s><section>x</section></s><del>B</del>', '~~AB~~', ['remove_nodes' => 's']];
        yield 'consecutive breaks before a block' => ['<del>a<br><br>b<p>c</p></del>', "<del>a  \n  \nbc\n\n</del>"];
        yield 'consecutive breaks before a block, with strip_tags' => ['<del>a<br><br>b<p>c</p></del>', "a  \n  \nb\n\nc", $stripTags];
        yield 'consecutive breaks after a block' => ['<del><p>a</p>b<br><br>c</del>', "a\n\nb  \n  \nc", $stripTags];
        yield 'only breaks in emphasis in one around a block' => ['<del><section>a<b><br><br></b>b</section></del>', "a  \n  \nb", $stripTags];
        yield 'consecutive breaks in one inside of one around a block' => ['<del><p>A</p><s>b<br><br>c</s></del>', "A\n\n~~b<br><br>c~~", $stripTags];
        yield 'emphasis next to one around an empty block' => ['<p><b>Note:</b><del><section></section></del>text</p>', '**Note:**<del><section></section></del>text'];
        yield 'break after a removed block in one' => ['<p><b>x<br><del><section></section><br>y</del></b></p>', "**x  \n<del>  \ny</del>**", ['remove_nodes' => 'section']];
        yield 'removed one around a block' => ['<p>A</p><del><p>B</p></del>', 'A', ['remove_nodes' => 'del']];

        // Tildes in text
        yield 'tilde next to the delimiters' => ['<del>~2</del>', '~~\~2~~'];
        yield 'tilde before the closing delimiter' => ['<del>2~</del>', '~~2&#126;~~'];
        yield 'tildes in text' => ['<p>~~not struck~~ or ~this~</p>', '\~\~not struck\~\~ or \~this\~'];
        yield 'tildes split across nodes' => ['<p>~<!-- x -->~a~~</p>', '\~\~a\~\~'];
        yield 'fence' => ['<p>~~~</p>', '\~\~\~'];
        yield 'backslash and tilde at the end' => ['<del>\\~</del>', '~~\\\\&#126;~~'];
        yield 'backslash at the end' => ['<del>a\\</del>', '~~a\\\\~~'];
        yield 'tilde in a URL' => ['<p>https://example.com/~user</p>', 'https://example.com/~user'];
        yield 'tilde in a URL with others around it' => ['<p>~a (www.example.com/~user/~b/) ~c</p>', '\~a (www.example.com/~user/~b/) \~c'];
        yield 'tilde after something which is not a URL' => ['<p>http://~user www./~user ~5</p>', 'http://\~user www./\~user \~5'];
        yield 'tilde in a path' => ['<p>/~user ~5</p>', '/\~user \~5'];
        yield 'tildes in the text of a link' => ['<a href="/a">https://example.com/~user ~5</a>', '[https://example.com/\~user \~5](/a)'];
        yield 'punctuation in emphasis before one' => ['<p><b>a:</b><del>b</del> <i>c</i><del>d</del></p>', '<b>a:</b>~~b~~ *c*~~d~~'];
        yield 'punctuation in emphasis before one after a space' => ['<p><b>a:</b> <del>b</del></p>', '**a:** ~~b~~'];
        yield 'tilde in an autolink' => ['<a href="https://example.com/~user">https://example.com/~user</a>', '<https://example.com/~user>'];
        yield 'tildes directly inside of a div' => ['<div>~~a~~</div>', '<div>&#126;&#126;a&#126;&#126;</div>'];
        yield 'tildes directly inside of a stripped div' => ['<div>~~a~~</div>', '\~\~a\~\~', $stripTags];
        yield 'tildes in the contents of a stripped tag' => ['<style>~~a~~</style>', '\~\~a\~\~', $stripTags];
        yield 'tildes in the alternative text of an image' => ['<img src="u" alt="~~a~~ *b*">', '![&#126;&#126;a&#126;&#126; &#42;b&#42;](u)'];
        yield 'tildes in titles' => ['<a href="u" title="~~a~~">b</a> <img src="u" alt="c" title="~d">', '[b](u "&#126;&#126;a&#126;&#126;") ![c](u "&#126;d")'];

        // Code next to the delimiters
        yield 'code after one' => ['<del>a</del><code>b</code>', '~~a~~<code>b</code>'];
        yield 'code after one and a space' => ['<del>a</del> <code>b</code>', '~~a~~ `b`'];
        yield 'code after one, inside of another tag' => ['<del>a</del><u><code>b</code></u>', '~~a~~<u><code>b</code></u>'];
        yield 'code after one, inside of a stripped tag' => ['<del>a</del><u><code>b</code></u>', '~~a~~<code>b</code>', $stripTags];
        yield 'code after one and many empty tags' => ['<del>a</del>' . \str_repeat('<u></u>', 101) . '<code>b</code>', '~~a~~ <code>b</code>', $stripTags];
        yield 'code at the start' => ['<del><code>a</code> b</del>', '~~<code>a</code> b~~'];
        yield 'code after spaces at the start' => ['<del> &nbsp;<br><code>a</code></del>', " \u{A0} ~~<code>a</code>~~"];
        yield 'code after breaks at the start' => ['<del><br><br><code>a</code></del>', ' ~~<code>a</code>~~'];
        yield 'code at the start of a nested tag' => ['<del><b><code>a</code></b></del>', '~~**<code>a</code>**~~'];
        yield 'code at the start of one next to another' => ['<del>a</del><u></u><del><code>b</code></del>', '~~a~~~~<code>b</code>~~', $stripTags];
        yield 'code at the start of one with a removed block after it' => ['<del><code>a</code>b</del><s><pre>c</pre></s>', '~~<code>a</code>b~~', ['remove_nodes' => 's']];
        yield 'code after a link with one in it' => ['<a href="https://example.com"><del>a</del> b</a><code>c</code>', '[~~a~~ b](https://example.com)<code>c</code>'];
        yield 'code further inside' => ['<del>a <code>b</code></del>', '~~a `b`~~'];
        yield 'code inside of one around a block' => ['<del><code>a</code><p>b</p></del>', '`a`' . "\n\nb", $stripTags];
        yield 'tilde in code' => ['<del>a <code>~b</code></del> <code>c~</code>', '~~a <code>&#126;b</code>~~ <code>c&#126;</code>'];
        yield 'tilde in code before one' => ['<p><code>~a</code> <del>b</del></p><p><code>~c</code></p>', "`~a` ~~b~~\n\n`~c`"];

        // Tildes in what's around the text
        yield 'tildes in the destination of a link' => ['<del><a href="/~a/~~b">c</a></del>', '~~[c](/~a/%7E%7Eb)~~'];
        yield 'tildes in the source of an image' => ['<del><img src="/~a/~~b"></del>', '~~![](/~a/%7E%7Eb)~~'];
        yield 'tildes in an attribute' => ['<del><u title="~a ~~">b</u></del>', '~~<u title="~a &#126;&#126;">b</u>~~'];
        yield 'tildes in an attribute of a div' => ['<div title="~~"><del>a</del></div>', '<div title="&#126;&#126;">~~a~~</div>'];
        yield 'tildes in an attribute of a link' => ['<del><a title="~~">a</a></del>', '~~<a title="&#126;&#126;">a</a>~~'];
        yield 'tildes in a comment' => ['<del>a<!-- ~~ ~b --></del>', '~~a<!-- &#126;&#126; ~b -->~~', ['preserve_comments' => true]];

        // In raw HTML, both are output the same way as `*` and bold text
        yield 'tilde in an HTML block' => ['<section>*a* ~2</section>', '<section>\*a\* \~2</section>'];
        yield 'inside of an HTML block' => ['<section><b>a</b> <del>b</del></section>', '<section>**a** ~~b~~</section>'];

        // Links to their own text
        yield 'autolink' => ['<a href="https://example.com/~u">https://example.com/~u</a>', '<https://example.com/~u>'];
        yield 'link with two tildes' => ['<a href="https://example.com/~~a~~">https://example.com/~~a~~</a>', '[https://example.com/\~\~a\~\~](https://example.com/%7E%7Ea%7E%7E)'];
        yield 'link matching its own delimiters' => ['<a href="https://example.com/~~a~~">https://example.com/<del>a</del></a>', '[https://example.com/~~a~~](https://example.com/%7E%7Ea%7E%7E)'];
        yield 'link matching its own delimiters after a backslash' => ['<a href="https://example.com/%5C~~a~~">https://example.com/\\<del>a</del></a>', '[https://example.com/\\\\~~a~~](https://example.com/%5C%7E%7Ea%7E%7E)'];
        yield 'email address matching its own delimiters' => ['<a href="mailto:~~a~~@example.com"><del>a</del>@example.com</a>', '[~~a~~@example.com](mailto:%7E%7Ea%7E%7E@example.com)'];
    }

    public function testCodeStaysApartFromStrikethroughWhenACustomConverterTrimsIt(): void
    {
        $converter = new class implements ConverterInterface {
            public function convert(ElementInterface $element): string
            {
                return \trim($element->getValue());
            }

            /**
             * @return string[]
             */
            public function getSupportedTags(): array
            {
                return ['u'];
            }
        };

        $this->assertHtmlGivesMarkdown('<del>a</del><u> <code>b</code></u>', '~~a~~ `b`', [], [$converter, new StrikethroughConverter()]);
    }

    /**
     * @dataProvider provideStrikethroughWithAnotherConverter
     */
    #[DataProvider('provideStrikethroughWithAnotherConverter')]
    public function testStrikethroughWithAnotherConverterForSomeTags(string $tag, string $html, string $expected): void
    {
        $converter = $this->createStub(ConverterInterface::class);
        $converter->method('getSupportedTags')->willReturn([$tag]);
        $converter->method('convert')->willReturnCallback(static function (ElementInterface $element): string {
            return '{' . $element->getValue() . '}';
        });

        $this->assertHtmlGivesMarkdown($html, $expected, [], [new StrikethroughConverter(), $converter]);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function provideStrikethroughWithAnotherConverter(): iterable
    {
        yield 'inside of it' => ['s', '<s><del>A</del> B</s>', '{~~A~~ B}'];
        yield 'around it' => ['s', '<del>a <s>b</s> <strike>c</strike></del>', '~~a {b} c~~'];
        yield 'before it' => ['s', '<del>A</del><s>B</s>', '~~A~~{B}'];
        yield 'run after it' => ['s', '<s>A</s><del>B</del><strike>C</strike>', '{A}~~BC~~'];
        yield 'code at the start of it' => ['s', '<s><code>a</code> <code>~</code></s>', '{`a` `~`}'];
        yield 'consecutive breaks in it' => ['s', '<s>a<br><br>b</s>', "{a  \n  \nb}"];

        // The tags without one still need everything else to be escaped
        yield 'tildes in text' => ['del', '<s>a~~b</s>', '~~a\~\~b~~'];
        yield 'tildes in a URL' => ['del', '<strike><a href="/~~a">b</a></strike>', '~~[b](/%7E%7Ea)~~'];
        yield 'code at the start' => ['del', '<s><code>a</code></s>', '~~<code>a</code>~~'];
    }

    public function testStrikethroughWithAnExtendedConverterForSomeTags(): void
    {
        $converter = new class extends StrikethroughConverter {
            public function convert(ElementInterface $element): string
            {
                return '{' . $element->getValue() . '}';
            }

            /**
             * @return string[]
             */
            public function getSupportedTags(): array
            {
                return ['s'];
            }
        };

        $this->assertHtmlGivesMarkdown('<del>A</del><s>B</s><s>C</s>', '~~A~~{BC}', [], [new StrikethroughConverter(), $converter]);
        $this->assertHtmlGivesMarkdown('<del>A <s>B</s></del>', '~~A {B}~~', [], [new StrikethroughConverter(), $converter]);
    }

    public function testExtendedEmphasisConverterWithMethodsOfItsOwn(): void
    {
        $converter = new class extends EmphasisConverter {
            public function convert(ElementInterface $element): string
            {
                return $this->isRemoved() ? '' : $this->getStyle() . $element->getValue() . $this->getStyle();
            }

            private function isRemoved(): bool
            {
                return false;
            }

            private function getStyle(): string
            {
                return '==';
            }
        };

        $this->assertHtmlGivesMarkdown('<b>a</b>', '==a==', [], [$converter]);
    }

    public function testExtendedStrikethroughConverterForOtherTags(): void
    {
        $converter = new class extends StrikethroughConverter {
            /**
             * @return string[]
             */
            public function getSupportedTags(): array
            {
                return ['ins', 'del'];
            }
        };

        $this->assertHtmlGivesMarkdown('a<ins><code>&lt;b&gt;</code></ins> <del>c</del>', 'a`<b>` ~~c~~', ['strip_tags' => true], [$converter]);
    }

    /**
     * @dataProvider provideNestedStrikethroughWithAnExtendedConverter
     *
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideNestedStrikethroughWithAnExtendedConverter')]
    public function testNestedStrikethroughWithAnExtendedConverter(string $html, string $expected, array $options = []): void
    {
        $extended        = new class extends StrikethroughConverter {
        };
        $extendedForSome = new class extends StrikethroughConverter {
            /**
             * @return string[]
             */
            public function getSupportedTags(): array
            {
                return ['s'];
            }
        };

        $this->assertHtmlGivesMarkdown($html, $expected, $options, [$extended]);
        $this->assertHtmlGivesMarkdown($html, $expected, $options, [new StrikethroughConverter(), $extendedForSome]);
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2?: array<string, mixed>}>
     */
    public static function provideNestedStrikethroughWithAnExtendedConverter(): iterable
    {
        foreach ([[], ['strip_tags' => true]] as $options) {
            $suffix = $options === [] ? '' : ', with strip_tags';

            yield 'all of it' . $suffix => ['<del><s>a</s></del>', '~~a~~', $options];
            yield 'the other way around' . $suffix => ['<s><del>a</del></s>', '~~a~~', $options];
            yield 'part of it' . $suffix => ['<del>a <s>b</s> c</del>', '~~a b c~~', $options];
            yield 'before a code block' . $suffix => ["<del><s>a</s></del><pre>x\n~~~~\ny\n</pre>", "~~a~~\n\n```\nx\n~~~~\ny\n```", $options];
            yield 'code at the start' . $suffix => ['<del><s><code>a</code></s></del>', '~~<code>a</code>~~', $options];
            yield 'emphasis at the end' . $suffix => ['<p><del><s><b>a:</b></s>b</del></p>', $options === [] ? '~~<b>a:</b>b~~' : '~~**a:**b~~', $options];
        }
    }

    /**
     * @dataProvider provideStrikethroughNextToOtherTildes
     *
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideStrikethroughNextToOtherTildes')]
    public function testStrikethroughDoesNotStartACodeBlock(string $html, string $expected, array $options = []): void
    {
        $converter = $this->createStub(ConverterInterface::class);
        $converter->method('getSupportedTags')->willReturn(['sub']);
        $converter->method('convert')->willReturnCallback(static function (ElementInterface $element): string {
            return '~' . $element->getValue() . '~';
        });

        $this->assertHtmlGivesMarkdown($html, $expected, $options, [$converter, new StrikethroughConverter()]);
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2?: array<string, mixed>}>
     */
    public static function provideStrikethroughNextToOtherTildes(): iterable
    {
        $stripTags = ['strip_tags' => true];

        yield 'inside of it' => ['<del><sub>2</sub></del>', '<del>~2~</del>'];
        yield 'inside of it, with strip_tags' => ['<del><sub>2</sub></del>', '~2~', $stripTags];
        yield 'on the last line, with strip_tags' => ['<del>a<br><sub></sub></del>', "a  \n~~", $stripTags];
        yield 'around it' => ['<sub><del>a</del></sub>', '&#126;~~a~~~'];
        yield 'before it' => ['<sub></sub><del>a</del>', '~~<del>a</del>'];
        yield 'before it, with strip_tags' => ['<sub></sub><del>a</del>', '~~a', $stripTags];
        yield 'before it on another line, with strip_tags' => ['b<br><span><sub></sub></span><del>a</del>', "b  \n~~a", $stripTags];
        yield 'after other text, with strip_tags' => ['<p>H<sub>2</sub><del>a</del></p>', 'H~2~~~a~~', $stripTags];
    }

    public function testStrikethroughNextToCodeWithoutAConverterForIt(): void
    {
        $environment = new Environment();
        $environment->addConverter(new TextConverter());
        $environment->addConverter(new StrikethroughConverter());

        $converter = new HtmlConverter($environment);
        $this->assertSame('~~<code title="&#126;&#126;">a</code>~~', $converter->convert('<del><code title="~~">a</code></del>'));
        $this->assertSame('<pre title="&#126;&#126;"><code title="&#126;&#126;">a</code></pre>', $converter->convert('<pre title="~~"><code title="~~">a</code></pre>'));
    }

    public function testStrikethroughWithAVeryLongUrl(): void
    {
        // Well past the default limit of PCRE, with or without its JIT
        $url = 'http://example.com' . \str_repeat('/~a', 1500000);

        $converter = new HtmlConverter();
        $converter->getEnvironment()->addConverter(new StrikethroughConverter());

        $markdown = $converter->convert('<p>' . $url . ' ~</p>');
        $this->assertSame($url . ' ~', \str_replace('\\~', '~', $markdown));
    }

    public function testStrikethroughIsNotConvertedByDefault(): void
    {
        $this->assertHtmlGivesMarkdown('<del>a</del><code>b</code> <u title="~~">c</u>', '<del>a</del>`b` <u title="~~">c</u>');
        $this->assertHtmlGivesMarkdown('<del><a href="/~~a">b</a></del>', '<del>[b](/~~a)</del>');
        $this->assertHtmlGivesMarkdown('<del>a<!-- ~~ --></del>', '<del>a<!-- ~~ --></del>', ['preserve_comments' => true]);
        $this->assertHtmlGivesMarkdown('<p>a<b>!</b>c</p>', 'a~~!~~c', ['bold_style' => '~~']);
        $this->assertHtmlGivesMarkdown('<del><a href="https://example.com">a~b</a></del><code>c</code>', '<del>[a~b](https://example.com)</del><code>c</code>');
        $this->assertHtmlGivesMarkdown('<p><del>a</del> <s>b</s> ~~c~~</p>', '<del>a</del> <s>b</s> ~~c~~');
        $this->assertHtmlGivesMarkdown('<p><del>a</del> <s>b</s> ~~c~~</p>', 'a b ~~c~~', ['strip_tags' => true]);
    }

    public function testStrikethroughInsideOfATable(): void
    {
        $this->assertHtmlGivesMarkdown(
            '<table><tr><th><del>a</del></th><th><code>b</code></th></tr></table>',
            "| ~~a~~ | `b` |\n|---|---|",
            [],
            [new TableConverter(), new StrikethroughConverter()]
        );

        // One around a block is kept as HTML there, so code in the same table has to stay as HTML too
        $this->assertHtmlGivesMarkdown(
            '<table><tr><th><code>a</code></th><th><del><p>b</p></del></th></tr></table>',
            "| <code>a</code> | <del>b  </del> |\n|---|---|",
            [],
            [new TableConverter(), new StrikethroughConverter()]
        );
        $this->assertHtmlGivesMarkdown(
            '<table><tr><td><del>a</del><table><tr><td><s>b</s></td></tr></table></td></tr></table>',
            "| ~~a~~\\| ~~b~~ \\| |\n|---|",
            [],
            [new TableConverter(), new StrikethroughConverter()]
        );
    }

    public function testStrikethroughLeavesCodeBlocksOfCustomConvertersAlone(): void
    {
        $plain = new class implements ConverterInterface {
            public function convert(ElementInterface $element): string
            {
                return $element->getValue();
            }

            /**
             * @return string[]
             */
            public function getSupportedTags(): array
            {
                return ['code'];
            }
        };

        $extended = new class extends CodeConverter {
        };

        $html = "<pre><code>~~~\nfoo\n~~~</code></pre>";
        $this->assertHtmlGivesMarkdown($html, "```\n~~~\nfoo\n~~~\n```", [], [$plain, new StrikethroughConverter()]);
        $this->assertHtmlGivesMarkdown($html, "```\n~~~\nfoo\n~~~\n```", [], [$extended, new StrikethroughConverter()]);
        $this->assertHtmlGivesMarkdown('<b>' . $html . '</b>', '**<pre>&#126;&#126;&#126;&#10;foo&#10;&#126;&#126;&#126;</pre>**', [], [$extended, new StrikethroughConverter()]);
    }

    public function testSubclassCanConvertDeletionsAroundBlocks(): void
    {
        $converter = new class extends HtmlConverter {
            /** @var string */
            public $nested = '';

            protected function convertToMarkdown(ElementInterface $element): string
            {
                if ($element->getTagName() !== 'del') {
                    return parent::convertToMarkdown($element);
                }

                // Neither of these deletions may affect which converter the outer one gets
                if ($element->getAttribute('title') !== '') {
                    $this->nested = $this->convert('<del><p>x</p></del><del>y</del>');
                }

                // It could also pass on another object for the same element
                return '(' . parent::convertToMarkdown(clone $element) . ')';
            }
        };
        $converter->getEnvironment()->addConverter(new StrikethroughConverter());

        $this->assertSame('(~~A~~)', $converter->convert('<del>A</del>'));
        $this->assertSame("(<del>A\n\n</del>)", $converter->convert('<del><p>A</p></del>'));
        $this->assertSame("(<del title=\"a\">A\n\n</del>)", $converter->convert('<del title="a"><p>A</p></del>'));
        $this->assertSame("(<del>x\n\n</del>)(~~y~~)", $converter->nested);
        $this->assertSame("(<del>A (~~B~~)\n\n</del>)", $converter->convert('<del><p>A <del>B</del></p></del>'));

        $converter->getConfig()->setOption('remove_nodes', 'del');
        $this->assertSame('()', $converter->convert('<del><p>A</p></del>'));
    }

    public function testDeletionsAroundBlocksAreNotMarkedForCustomConverters(): void
    {
        $converter = new class implements ConverterInterface {
            public function convert(ElementInterface $element): string
            {
                $parent = $element->getParent();
                if ($parent === null) {
                    return '';
                }

                $converter = new DefaultConverter();
                $converter->setConfig(new Configuration());

                return $converter->convert($parent) . ($parent->getParent() ?? $parent)->getChildrenAsString();
            }

            /**
             * @return string[]
             */
            public function getSupportedTags(): array
            {
                return ['p'];
            }
        };

        $html = '<div><del cite="u"><p>aroundBlock=""</p></del></div>';
        $this->assertHtmlGivesMarkdown($html, '<div><del cite="u"><del cite="u">aroundBlock=""</del>' . $html . '</del></div>', [], [$converter, new StrikethroughConverter()]);
    }

    public function testCodeAfterADeletionAroundABlockStaysAsHtml(): void
    {
        $html = '<del><p>A</p></del><code>&lt;b&gt;</code>';

        $this->assertHtmlGivesMarkdown($html, "<del>A\n\n</del><code>&#60;b&#62;</code>");
        $this->assertHtmlGivesMarkdown($html, "<del>A\n\n</del><code>&#60;b&#62;</code>", [], [new StrikethroughConverter()]);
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

    public function testTextAfterStrippedLinksWithBlocks(): void
    {
        $options = ['strip_placeholder_links' => true];
        $this->assertHtmlGivesMarkdown('<a><p>Hello</p></a>World', "Hello\n\nWorld", $options);
        $this->assertHtmlGivesMarkdown('<a><h1>Hello</h1></a>World', "Hello\n=====\n\nWorld", $options);
        $this->assertHtmlGivesMarkdown('<a><h3>Hello</h3></a>World', "### Hello\n\nWorld", $options);
        $this->assertHtmlGivesMarkdown('<a><ul><li>Hello</li></ul></a>World', "- Hello\n\nWorld", $options);
        $this->assertHtmlGivesMarkdown('<a><blockquote>Hello</blockquote></a>World', "> Hello\n\nWorld", $options);
        $this->assertHtmlGivesMarkdown('<a><section>Hello</section></a>World', '<section>Hello</section>World', $options);
        $this->assertHtmlGivesMarkdown('<a><p></p></a>World', 'World', $options);
        $this->assertHtmlGivesMarkdown('<a>Hello</a>World', 'HelloWorld', $options);

        $this->assertHtmlGivesMarkdown('<a><p>Hello</p></a><br>World', "Hello  \nWorld", $options);

        // A blank line would end these
        $this->assertHtmlGivesMarkdown('<h1><a><p>Hello</p></a>World</h1>', "Hello World\n===========", $options);
        $this->assertHtmlGivesMarkdown('<h1><a><p>Hello</p></a></h1>', "Hello\n=====", $options);
        $this->assertHtmlGivesMarkdown('<b><a><p>Hello</p></a> World</b>', '**Hello World**', $options);
        $this->assertHtmlGivesMarkdown('<b><a><p>Hello</p></a></b>World', '**Hello** World', $options);

        $options['strip_tags'] = true;
        $this->assertHtmlGivesMarkdown('<a><section>Hello</section></a>World', 'Hello World', $options);
        $this->assertHtmlGivesMarkdown('<a><section>Hello</section></a> World', 'Hello World', $options);
        $this->assertHtmlGivesMarkdown('<a><div>Hello</div></a>World', "Hello\n\nWorld", $options);
        $this->assertHtmlGivesMarkdown('<a><p>Hello</p></a>- World', "Hello\n\n\\- World", $options);
        $this->assertHtmlGivesMarkdown('<a><section>Hello</section></a><a><section>World</section></a>', 'Hello World', $options);
        $this->assertHtmlGivesMarkdown('<a><section>Hello</section></a>World', '<a>Hello</a>World', ['strip_tags' => true]);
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
        yield 'after a div' => ['<div>a</div>%', "<div>a</div>\n\n%"];
        yield 'paragraph after a div' => ['<div>a</div><p>%</p>', "<div>a</div>\n\n%"];
        yield 'after a comment' => ['<!-- c -->%', "<!-- c -->\n\n%", ['preserve_comments' => true]];
        yield 'after a div in a div' => ['<div><div>a</div>%</div>', '<div><div>a</div>%</div>'];
        yield 'inline tag alone on its line' => ['<span><br>%</span>', "<span>  \n%</span>"];
        yield 'after text and a comment on a new line' => ['<p>a<br><!-- c -->%</p>', "a  \n<!-- c -->%", ['preserve_comments' => true]];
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
        yield 'second paragraph after a div' => ['<div>a</div><p>b</p><p>%</p>', "<div>a</div>\n\nb\n\n%"];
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
        $this->assertSame('<div>[https://example.com/](https://example.com/)</div>', $converter->convert('<div><custom><p>x</p></custom></div>'));
        $this->assertSame('<https://example.com/>', $converter->convert('<custom>x</custom>'));
    }

    public function testTextAfterACodeBlockFromACustomConverterIsKept(): void
    {
        $converter = new class extends PreformattedConverter {
            public function convert(ElementInterface $element): string
            {
                return '<pre>a</pre><small>caption</small>';
            }
        };

        $this->assertHtmlGivesMarkdown('<div><pre><code class="language-php">a</code></pre></div>', "<div>\n\n<pre>a</pre><small>caption</small>\n\n</div>", [], [$converter]);
    }

    public function testRawHtmlContinuesAfterAConverterWhichTrimsItsContents(): void
    {
        $converter = new HtmlConverter();
        $converter->getEnvironment()->addConverter(new class implements ConverterInterface {
            public function convert(ElementInterface $element): string
            {
                return \trim($element->getValue());
            }

            /**
             * @return string[]
             */
            public function getSupportedTags(): array
            {
                return ['figure'];
            }
        });

        $this->assertSame('<div>a[https://example.com/](https://example.com/)</div>', $converter->convert('<div><figure><p>a</p></figure><a href="https://example.com/">https://example.com/</a></div>'));
        $this->assertSame('<div>a<code>&#60;b&#62;</code></div>', $converter->convert('<div><figure><p>a</p></figure><code>&lt;b&gt;</code></div>'));
        $this->assertSame('<div>ahi&#33;[x](u)</div>', $converter->convert('<div><figure><p>a</p></figure>hi!<a href="u">x</a></div>'));

        // Which can take out the blank line that a list inside of it started with
        $this->assertSame('<div>a- <code>&#60;b&#62;</code>[https://example.com/](https://example.com/)</div>', $converter->convert('<div>a<figure><ul><li><code>&lt;b&gt;</code><a href="https://example.com/">https://example.com/</a></li></ul></figure></div>'));
        $this->assertSame('- `<b>`<https://example.com/>', $converter->convert('<figure><ul><li><code>&lt;b&gt;</code><a href="https://example.com/">https://example.com/</a></li></ul></figure>'));

        // Or the one before a code block
        $this->assertSame('<div><pre>&#60;b&#62;</pre></div>', $converter->convert('<div><figure><pre><code>&lt;b&gt;</code></pre></figure></div>'));

        // Raw HTML inside of it can be what continues
        $this->assertSame("q\n\n<div>x</div>\n\ny`<b>`", $converter->convert('<figure><p>q</p><div>x</div><p>y</p></figure><code>&lt;b&gt;</code>'));

        // Unless a blank line is left in them
        $this->assertSame("<div>a\n\nb<https://example.com/></div>", $converter->convert('<div><figure><p>a</p><p>b</p></figure><a href="https://example.com/">https://example.com/</a></div>'));
    }

    public function testCodeInsideOfAnExtendedDivConverter(): void
    {
        $html      = '<div><pre><code class="language-php">$x;</code></pre><p>a <code>b</code></p><div><p>c</p><p><code>d</code></p></div></div>';
        $converter = new HtmlConverter();
        $expected  = $converter->convert($html);
        $converter->getEnvironment()->addConverter(new class extends DivConverter {
        });

        $this->assertStringContainsString('<pre><code class="language-php">&#36;x&#59;</code></pre>', $expected);
        $this->assertSame($expected, $converter->convert($html));
        $this->assertSame('<div><code>&#60;b&#62;</code></div>', $converter->convert('<div><code>&lt;b&gt;</code></div>'));
    }

    public function testCodeAfterABlankLineInsideOfACustomConverterForRawHtml(): void
    {
        $converter = new HtmlConverter();
        $converter->getEnvironment()->addConverter(new class implements ConverterInterface {
            public function convert(ElementInterface $element): string
            {
                return \trim($element->getValue());
            }

            /**
             * @return string[]
             */
            public function getSupportedTags(): array
            {
                return ['section'];
            }
        });

        $this->assertSame("<div>a <code>&#60;b&#62;</code>\n\n<code>&#60;b&#62;</code>\n\n<pre>&#60;b&#62;</pre></div>", $converter->convert('<div><section><p>a <code>&lt;b&gt;</code></p><p><code>&lt;b&gt;</code></p><pre><code>&lt;b&gt;</code></pre></section></div>'));

        // Something which isn't output doesn't count as being before one
        $this->assertSame('<div>- <code>&#60;b&#62;</code></div>', $converter->convert('<div><section><p> </p><p></p><ul><li><code>&lt;b&gt;</code></li></ul></section></div>'));
    }

    public function testRawHtmlContinuesAfterAConverterCatchesAnException(): void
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
                if ($element->getTagName() === 'inner') {
                    throw new \RuntimeException();
                }

                try {
                    return $this->converter->convert('<p>a</p><inner>x</inner>');
                } catch (\RuntimeException $e) {
                    return 'E';
                }
            }

            /**
             * @return string[]
             */
            public function getSupportedTags(): array
            {
                return ['custom', 'inner'];
            }
        });

        $this->assertSame('<div>E[https://example.com/](https://example.com/)</div>', $converter->convert('<div><custom>x</custom><a href="https://example.com/">https://example.com/</a></div>'));
    }

    public function testCodeStartingWithATagIsStillFenced(): void
    {
        $this->assertHtmlGivesMarkdown('<p>a</p><pre><code>&lt;div&gt;</code></pre>', "a\n\n```\n<div>\n```");
        $this->assertHtmlGivesMarkdown('<p>a</p><pre><code>&lt;td&gt;</code><b>x</b></pre>', "a\n\n```\n<td>x\n```");
        $this->assertHtmlGivesMarkdown('<div>a<pre><code>&lt;!-- x --&gt;</code></pre></div>', "<div>a\n\n<pre>&#60;&#33;&#45;&#45; x &#45;&#45;&#62;</pre>\n\n</div>");
    }

    public function testHtmlConvertedByAPreConverterForRawHtml(): void
    {
        $converter = new HtmlConverter();
        $converter->getEnvironment()->addConverter(new class ($converter) implements ConverterInterface, PreConverterInterface {
            /** @var HtmlConverter */
            private $converter;

            /** @var string */
            private $markdown = '';

            public function __construct(HtmlConverter $converter)
            {
                $this->converter = $converter;
            }

            public function preConvert(ElementInterface $element): void
            {
                if ($element->getTagName() === 'inner') {
                    throw new \RuntimeException();
                }

                try {
                    $this->markdown = $this->converter->convert($element->getAttribute('data-html'));
                } catch (\RuntimeException $e) {
                    $this->markdown = 'E';
                }
            }

            public function convert(ElementInterface $element): string
            {
                return $this->markdown;
            }

            /**
             * @return string[]
             */
            public function getSupportedTags(): array
            {
                return ['custom', 'inner'];
            }
        });

        $this->assertSame('<div><code>&#60;b&#62;</code></div>', $converter->convert('<div><custom data-html="<code>&amp;lt;b&amp;gt;</code>">x</custom></div>'));
        $this->assertSame('<div>E<code>&#60;b&#62;</code></div>', $converter->convert('<div><custom data-html="<p>a</p><inner>x</inner>">x</custom><code>&lt;b&gt;</code></div>'));
    }

    public function testCodeAndExclamationMarksInHtmlConvertedByAConverterForRawHtml(): void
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
                return $this->converter->convert('<code>&lt;b&gt;</code> hi!<a href="u">x</a>');
            }

            /**
             * @return string[]
             */
            public function getSupportedTags(): array
            {
                return ['custom'];
            }
        });

        $this->assertSame('<div><code>&#60;b&#62;</code> hi&#33;[x](u)</div>', $converter->convert('<div><custom>x</custom></div>'));
        $this->assertSame('`<b>` hi\\![x](u)', $converter->convert('<custom>x</custom>'));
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

    /**
     * @dataProvider provideNumberedLists
     */
    #[DataProvider('provideNumberedLists')]
    public function testNumberedLists(string $html, string $expected): void
    {
        $this->assertHtmlGivesMarkdown($html, $expected);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideNumberedLists(): iterable
    {
        yield 'reversed' => ['<ol reversed><li>a</li><li>b</li><li>c</li></ol>', "3. a\n2. b\n1. c"];
        yield 'reversed with a start' => ['<ol start="7" reversed><li>a</li><li>b</li></ol>', "7. a\n6. b"];
        yield 'value on the first item' => ['<ol start="3"><li value="5">a</li><li>b</li></ol>', "5. a\n6. b"];
        yield 'value on a later item' => ['<ol><li>a</li><li value="5">b</li><li>c</li></ol>', "1. a\n5. b\n6. c"];
        yield 'values in a reversed list' => ['<ol reversed start="4"><li value="9">a</li><li>b</li><li value="2">c</li><li>d</li></ol>', "9. a\n8. b\n2. c\n1. d"];
        yield 'values read as browsers do' => ['<ol><li value="5px">a</li><li value="1e3">b</li><li value=" +7.9">c</li><li value="x">d</li><li value="">e</li></ol>', "5. a\n1. b\n7. c\n8. d\n9. e"];
        yield 'value too large for browsers' => ['<ol><li>a</li><li value="99999999999999999999">b</li><li>c</li></ol>', "1. a\n2. b\n3. c"];
        yield 'value too large for a float' => ['<ol><li>a</li><li value="' . \str_repeat('9', 400) . '">b</li><li>c</li></ol>', "1. a\n2. b\n3. c"];
        yield 'value without a marker' => ['<ol start="3"><li>a</li><li value="1000000000">b</li></ol>', "3. a\n4. b"];
        yield 'negative value' => ['<ol start="3"><li>a</li><li value="-5">b</li></ol>', "3. a\n4. b"];
        yield 'reversed down to 0' => ['<ol start="1" reversed><li>a</li><li>b</li></ol>', "1. a\n0. b"];
        yield 'reversed below 0' => ['<ol start="1" reversed><li>a</li><li>b</li><li>c</li></ol>', "1. a\n2. b\n3. c"];
        yield 'nested lists' => ['<ol reversed><li>a<ol><li>x</li><li value="4">y</li></ol></li><li>b<ol reversed><li>z</li><li>z</li></ol></li></ol>', "2. a\n    1. x\n    4. y\n1. b\n    \n    2. z\n    1. z"];
        yield 'empty items' => ['<ol reversed><li></li><li>b</li><li></li></ol>', "3. \n2. b\n1. "];
        yield 'other content' => ['<ol reversed>t<li>a</li><!-- c --><p>p</p> <li>b</li></ol>', "t\n\n2. a\n\np\n\n1. b"];
        yield 'markers of different widths' => ['<ol start="100" reversed><li>a<pre>x</pre></li><li>b<p>c</p></li><li value="9"><pre>x</pre></li></ol>', "100. a\n     \n     ```\n     x\n     ```\n99. b\n    \n    c\n9.  ```\n    x\n    ```"];
        yield 'unordered list' => ['<ul reversed><li value="5">a</li></ul>', '- a'];
    }

    public function testNumberedListsWithCustomItems(): void
    {
        $converter = new class extends ListItemConverter {
            public function convert(ElementInterface $element): string
            {
                if ($element->getValue() === 'error') {
                    throw new \LogicException();
                }

                return $element->getValue() === 'html' ? $element->getChildrenAsString() . "\n" : parent::convert($element);
            }
        };

        $htmlConverter = new HtmlConverter();
        $htmlConverter->getEnvironment()->addConverter($converter);
        $html = '<ol reversed><li>html</li><li>b</li><li>c</li></ol>';
        $this->assertSame("<li>html</li>\n2. b\n1. c", $htmlConverter->convert($html));

        try {
            $htmlConverter->convert('<ol reversed><li value="8">a</li><li>error</li></ol>');
            $this->fail();
        } catch (\LogicException $e) {
            $this->assertSame("1. a\n2. b", $htmlConverter->convert('<ol><li>a</li><li>b</li></ol>'));
        }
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

    public function testBulletListAtTheStartOfABulletListItem(): void
    {
        // The other items have to start just as far in as the first one, or they'd be nested inside of it
        $this->assertHtmlGivesMarkdown('<ul><li><ul><li>a</li><li>b</li></ul></li><li>c</li></ul>', "-   - a\n    - b\n- c");
        $this->assertHtmlGivesMarkdown('<ul><li><ul><li><ul><li>a</li><li>b</li></ul></li></ul></li></ul>', "-   -   - a\n        - b");
        $this->assertHtmlGivesMarkdown('<ul><li><ul><li>a</li><li>b</li></ul></li></ul>', "*   * a\n    * b", ['list_item_style' => '*']);

        // Any further paragraphs of the first one would be a code block
        $this->assertHtmlGivesMarkdown('<ul><li><ul><li><p>a</p><p>b</p></li></ul></li></ul>', "-   - a\n        \n        b");

        // Nothing changes where they already did
        $this->assertHtmlGivesMarkdown('<ul><li><ul><li>a</li></ul></li><li>b</li></ul>', "- - a\n- b");
        $this->assertHtmlGivesMarkdown('<ul><li><ol><li>a</li><li>b</li></ol></li></ul>', "- 1. a\n    2. b");
        $this->assertHtmlGivesMarkdown('<ol><li><ul><li>a</li><li>b</li></ul></li></ol>', "1. - a\n    - b");
    }

    public function testBlocksAfterTextInAListAtTheStartOfAListItem(): void
    {
        $this->assertHtmlGivesMarkdown('<ul><li><ul><li>a<p>b</p>c</li><li>d<p>e</p></li></ul></li><li>f</li></ul>', "-   - a\n        \n        b\n        \n        c\n    - d\n        \n        e\n- f");
        $this->assertHtmlGivesMarkdown('<ul><li><ol><li>a<h3>b</h3></li></ol></li></ul>', "- 1. a\n        \n        ### b");
        $this->assertHtmlGivesMarkdown('<ol><li><ol><li>a<hr>b</li></ol></li></ol>', "1. 1. a\n        \n        ---\n        \n        b");
        $this->assertHtmlGivesMarkdown('<ol><li><ul><li>a<blockquote>b</blockquote></li></ul></li></ol>', "1. - a\n        \n        > b");
        $this->assertHtmlGivesMarkdown('<ul><li><ul><li>a<table><tr><th>b</th></tr></table></li></ul></li></ul>', "-   - a\n        \n        | b |\n        |---|", [], [new TableConverter()]);

        $this->assertHtmlGivesMarkdown('<ul><li><ol><li>a<ol start="3"><li>b</li></ol></li></ol></li></ul>', "- 1. a\n        \n        3. b");
        $this->assertHtmlGivesMarkdown('<ul><li><ol><li><p>a</p> b<ul><li></li><li>c</li></ul></li></ol></li></ul>', "-   1. a\n        \n         b\n        \n        - \n        - c");

        // Code and the HTML around it still stay on the same line
        $this->assertHtmlGivesMarkdown("<ul><li><ul><li>a<pre>b\n c</pre><b>d</b></li></ul></li></ul>", '- - a<pre>b&#10; c</pre>**d**');
        $this->assertHtmlGivesMarkdown('<ol><li><ul><li>a<details><pre>b</pre></details><b>c</b></li></ul></li></ol>', '1. - a<details><pre>b</pre></details>**c**');

        // Nothing else changes how code is output, even in a later item
        $this->assertHtmlGivesMarkdown('<ol><li><ul><li><div><ul><li></li></ul></div></li></ul></li><li><pre>- &lt;b&gt;</pre></li></ol>', "1. - <div>\n        - \n        \n        </div>\n2. <pre>&#45; &#60;b&#62;</pre>");

        // So does whatever is inside of inline Markdown
        $this->assertHtmlGivesMarkdown('<ul><li><ul><li><a href="/x">a<p>b</p></a></li></ul></li></ul>', '- - [ab](/x)');
        $converter = new class extends EmphasisConverter {
            /**
             * @return string[]
             */
            public function getSupportedTags(): array
            {
                return ['section'];
            }

            protected function getNormTag(?ElementInterface $element): string
            {
                return 'em';
            }
        };
        $this->assertHtmlGivesMarkdown('<ul><li><ul><li><section>a<p>b</p></section></li></ul></li></ul>', '- - *ab*', [], [$converter]);
    }

    public function testSpaceAtTheStartOfABlockInAListAtTheStartOfAListItem(): void
    {
        // Along with the spaces which the marker falls short of the lines after it, it would make a code block of them
        $this->assertHtmlGivesMarkdown('<ul><li><ol><li>a<p> b</p></li></ol></li></ul>', "- 1. a\n        \n        b");
        $this->assertHtmlGivesMarkdown('<ul><li><ul><li>a<h1> <b> b</b></h1></li></ul></li></ul>', "-   - a\n        \n        **b**\n        =======");
        $this->assertHtmlGivesMarkdown('<ul><li><ul><li>a<h3></h3> <b> b</b></li></ul></li></ul>', "-   - a\n          **b**");
        $this->assertHtmlGivesMarkdown('<ul><li><ul><li>a<h3></h3>b</li></ul></li></ul>', "-   - a\n        b");
        $this->assertHtmlGivesMarkdown('<ol><li><ul><li><p>a</p> b</li></ul></li></ol>', "1.  - a\n        \n         b");
        $this->assertHtmlGivesMarkdown('<ol><li><ul><li><code>a</code><p><code>b</code></p></li></ul></li></ol>', "1. - `a`\n        \n        `b`");

        // Nothing changes where there's room for them
        $this->assertHtmlGivesMarkdown('<ul><li><ol><li><p>a</p><p>b</p></li><li>c</li></ol></li></ul>', "- 1. a\n        \n        b\n    2. c");
    }

    public function testSeveralListsAtTheStartOfAListItem(): void
    {
        $this->assertHtmlGivesMarkdown('<ul><li><ol><li><ol><li>a<p>b</p></li></ol></li></ol></li></ul>', "-   1. 1. a\n            \n            b");
        $this->assertHtmlGivesMarkdown('<ol><li><ol><li><ul><li><p>a</p><p> b</p></li></ul></li></ol></li></ol>', "1.  1.  - a\n            \n             b");
        $this->assertHtmlGivesMarkdown('<ul><li><ol><li><ol><li>a</li><li>b</li></ol></li></ol></li></ul>', "-   1. 1. a\n        2. b");

        // Nothing changes without any other lines
        $this->assertHtmlGivesMarkdown('<ul><li><ol><li><ol><li>a</li></ol></li></ol></li></ul>', '- 1. 1. a');
    }

    public function testNestedListAfterParagraphHasOneBlankLineBeforeIt(): void
    {
        $this->assertHtmlGivesMarkdown('<ul><li><p>Item A</p><ul><li>Nested A</li></ul></li></ul>', "- Item A\n    \n    - Nested A");
        $this->assertHtmlGivesMarkdown("<ol>\n<li>\n<p>Item A</p>\n\n<ol>\n<li>\n<p>Nested A</p>\n\n<ol>\n<li><p>Subnested A</p></li>\n</ol>\n</li>\n<li><p>Nested B</p></li>\n</ol>\n</li>\n<li><p>Item B</p></li>\n</ol>", "1. Item A\n    \n    1. Nested A\n        \n        1. Subnested A\n    2. Nested B\n2. Item B");
        $this->assertHtmlGivesMarkdown('<ul><li><p>Item A</p>Text<ul><li>Nested A</li></ul></li></ul>', "- Item A\n    \n    Text\n    - Nested A");
    }

    public function testNestedBulletListStartingWithAnEmptyItemHasABlankLineBeforeIt(): void
    {
        // Right after the text, the first `-` would make a heading out of it
        $this->assertHtmlGivesMarkdown('<ul><li>Shopping<ul><li></li><li>Milk</li></ul></li></ul>', "- Shopping\n    \n    - \n    - Milk");
        $this->assertHtmlGivesMarkdown('<ul><li>Shopping<ul><li><br></li><li>Milk</li></ul></li></ul>', "- Shopping\n    \n    - \n    - Milk");
        $this->assertHtmlGivesMarkdown("<ol>\n<li>Shopping\n<ul>\n<li></li>\n</ul>\n</li>\n<li>Cooking</li>\n</ol>", "1. Shopping \n    \n    -\n2. Cooking");
        $this->assertHtmlGivesMarkdown('<ul><li>a<ul><li>b<ul><li></li><li>c</li></ul></li></ul></li></ul>', "- a\n    - b\n        \n        - \n        - c");

        // Other bullets would become part of the text
        $this->assertHtmlGivesMarkdown('<ul><li>Shopping<ul><li></li><li>Milk</li></ul></li></ul>', "* Shopping\n    \n    * \n    * Milk", ['list_item_style' => '*']);

        // Nothing changes where there already is one, or where only a later item is empty
        $this->assertHtmlGivesMarkdown('<ul><li><p>Shopping</p><ul><li></li><li>Milk</li></ul></li></ul>', "- Shopping\n    \n    - \n    - Milk");
        $this->assertHtmlGivesMarkdown('<ul><li>Shopping<ul><li>Milk</li><li></li></ul></li></ul>', "- Shopping\n    - Milk\n    -");
    }

    public function testNestedBulletListStartingWithAnEmptyItemDirectlyInsideOfAListKeepsItTight(): void
    {
        // The item before it has already ended
        $this->assertHtmlGivesMarkdown('<ul><li>Shopping</li><ul><li></li><li>Milk</li></ul></ul>', "- Shopping\n- \n- Milk");
        // Before 2.11, libxml ends the <ol> at the <ul>, which then gets a blank line before it
        $blankLine = \LIBXML_VERSION < 21100 ? "\n" : '';
        $this->assertHtmlGivesMarkdown('<ol><li>Shopping</li><ul><li></li><li>Milk</li></ul></ol>', "1. Shopping\n" . $blankLine . "- \n- Milk");

        // Only the outer one of these comes after the text
        $this->assertHtmlGivesMarkdown('<ul><li>Shopping<ul><ul><li></li><li>Milk</li></ul></ul></li></ul>', "- Shopping\n    \n    - \n    - Milk");
        $this->assertHtmlGivesMarkdown('<ul><li>Shopping<ol><ul><li></li><li>Milk</li></ul></ol></li></ul>', "- Shopping\n    \n    - \n    - Milk");
    }

    public function testNestedBulletListWithATabAfterItsFirstMarkerHasABlankLineBeforeIt(): void
    {
        $itemConverter = new class extends ListItemConverter {
            public function convert(ElementInterface $element): string
            {
                return \str_replace("- \n", "-\t\n", parent::convert($element));
            }
        };

        $this->assertHtmlGivesMarkdown('<ul><li>Shopping<ul><li></li><li>Milk</li></ul></li></ul>', "- Shopping\n    \n    -\t\n    - Milk", [], [$itemConverter]);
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
        $this->assertHtmlGivesMarkdown('<table><tr><td><a href="|a|b">c</a></td></tr></table>', "| [c](%7Ca%7Cb) |\n|---|", ['table_pipe_escape' => ' '], $conv);
        $this->assertHtmlGivesMarkdown('<table><tr><td><code>a`|`&lt;b&gt;</code></td></tr></table>', "| <code>a&#96;&#124;&#96;&#60;b&#62;</code> |\n|---|", ['table_pipe_escape' => ''], $conv);
        $this->assertHtmlGivesMarkdown('<table><tr><th>A</th></tr><tr><td><a href="https://example.com/a|b">https://example.com/a|b</a></td></tr></table>', "| A |\n|---|\n| [https://example.com/a&#124;b](https://example.com/a%7Cb) |", ['table_pipe_escape' => '&#124;'], $conv);
        $this->assertHtmlGivesMarkdown('<table><caption>Cap</caption><tr><th>A</th></tr></table>', "Cap\n\n| A |\n|---|", ['table_caption_side' => 'top'], $conv);
        $this->assertHtmlGivesMarkdown('<table><caption>Cap</caption><tr><th>A</th></tr></table>', "| A |\n|---|\n\nCap", ['table_caption_side' => 'bottom'], $conv);
        $this->assertHtmlGivesMarkdown('<table><caption>Cap</caption><tr><th>A</th></tr></table>', "| A |\n|---|", ['table_caption_side' => null], $conv);
        $this->assertHtmlGivesMarkdown('<table><tr><th align="left">A</th></tr></table>', "| A |\n|:--|", $opt, $conv);
        $this->assertHtmlGivesMarkdown('<table><tr><th align="right">A</th></tr></table>', "| A |\n|--:|", $opt, $conv);
        $this->assertHtmlGivesMarkdown('<table><tr><th align="center">A</th></tr></table>', "| A |\n|:-:|", $opt, $conv);
        $this->assertHtmlGivesMarkdown('<table><tr><th align="wrong">A</th></tr></table>', "| A |\n|---|", $opt, $conv);
        $this->assertHtmlGivesMarkdown('<table><tr><th>A</th><th>B</th><th>C</th></tr><tr><td>a</td><td rowspan="2">b</td><td>c</td></tr><tr><td>d</td><td>e</td></tr></table>', "| A | B | C |\n|---|---|---|\n| a | b | c |\n| d |  | e |", $opt, $conv);
        $this->assertHtmlGivesMarkdown('<table><tr><th>A</th><th>B</th></tr><tr><td>a</td><td rowspan="2">b</td></tr><tr><td>c</td></tr><tr><td>d</td></tr></table>', "| A | B |\n|---|---|\n| a | b |\n| c |  |\n| d |", $opt, $conv);
        $this->assertHtmlGivesMarkdown('<table><tr><th>A</th><th>B</th></tr><tr><td colspan="2">a</td></tr><tr><td>b</td><td>c</td></tr></table>', "| A | B |\n|---|---|\n| a |  |\n| b | c |", $opt, $conv);
        $this->assertHtmlGivesMarkdown('<table><tr><th colspan="2" align="right">A</th></tr><tr><td>a</td><td>b</td></tr></table>', "| A |  |\n|--:|--:|\n| a | b |", $opt, $conv);
        $this->assertHtmlGivesMarkdown('<table><thead><tr><th rowspan="2">A</th><th>B</th></tr><tr><th>C</th></tr></thead><tbody><tr><td>a</td><td>b</td></tr></tbody></table>', "| A | B |\n|---|---|\n|  | C |\n| a | b |", $opt, $conv);
        $this->assertHtmlGivesMarkdown('<table><tr><th align="RIGHT">A</th></tr></table>', "| A |\n|--:|", $opt, $conv);
        $this->assertHtmlGivesMarkdown('<table><tr><th style="text-align:left">A</th></tr></table>', "| A |\n|:--|", $opt, $conv);
        $this->assertHtmlGivesMarkdown('<table><tr><th style="text-align: right;">A</th></tr></table>', "| A |\n|--:|", $opt, $conv);
        $this->assertHtmlGivesMarkdown('<table><tr><th style="color: red; TEXT-ALIGN : Center !important; width: 5em">A</th></tr></table>', "| A |\n|:-:|", $opt, $conv);
        $this->assertHtmlGivesMarkdown('<table><tr><th style="text-align: left; text-align: right">A</th></tr></table>', "| A |\n|--:|", $opt, $conv);
        $this->assertHtmlGivesMarkdown('<table><tr><th align="left" style="text-align: right">A</th></tr></table>', "| A |\n|--:|", $opt, $conv);
        $this->assertHtmlGivesMarkdown('<table><tr><th align="right" style="text-align: justify">A</th></tr></table>', "| A |\n|--:|", $opt, $conv);
        $this->assertHtmlGivesMarkdown('<table><tr><th style="text-align: justify">A</th></tr></table>', "| A |\n|---|", $opt, $conv);
        $this->assertHtmlGivesMarkdown('<table><tr><th style="vertical-align: center; --text-align: right">A</th></tr></table>', "| A |\n|---|", $opt, $conv);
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

    /**
     * @dataProvider provideTablesWithSpans
     */
    #[DataProvider('provideTablesWithSpans')]
    public function testCellsStayInTheirColumnsAroundSpans(string $rows, string $expected): void
    {
        $this->assertHtmlGivesMarkdown('<table><tr><th>A</th><th>B</th><th>C</th></tr>' . $rows . '</table>', "| A | B | C |\n|---|---|---|\n" . $expected, [], [new TableConverter()]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideTablesWithSpans(): iterable
    {
        $row = '<tr><td>x</td><td>y</td><td>z</td></tr>';

        yield 'rowspan and colspan' => ['<tr><td rowspan="2" colspan="2">a</td><td>b</td></tr><tr><td>c</td></tr>' . $row, "| a |  | b |\n|  |  | c |\n| x | y | z |"];
        yield 'every column taken up' => ['<tr><td rowspan="2" colspan="3">a</td></tr><tr></tr>' . $row, "| a |  |  |\n|  |  |  |\n| x | y | z |"];
        yield 'overlapping spans' => ['<tr><td>a</td><td rowspan="3">b</td><td>c</td></tr><tr><td colspan="2" rowspan="1">d</td><td>e</td></tr><tr><td>f</td><td>g</td></tr>' . $row, "| a | b | c |\n| d |  | e |\n| f |  | g |\n| x | y | z |"];
        yield 'overlapping a longer rowspan' => ['<tr><td>a</td><td rowspan="4">b</td><td>c</td></tr><tr><td colspan="2" rowspan="2">d</td><td>e</td></tr><tr><td>f</td></tr><tr><td>g</td><td>h</td></tr>' . $row, "| a | b | c |\n| d |  | e |\n|  |  | f |\n| g |  | h |\n| x | y | z |"];
        yield 'colspan after a shorter row' => ['<tr><td>a</td></tr><tr><td colspan="9">b</td></tr>', "| a |\n| b |  |  |"];
        yield 'colspan wider than the table' => ['<tr><td colspan="100%">a</td></tr><tr><td>b</td><td colspan="1000">c</td></tr>', "| a |  |  |\n| b | c |  |"];
        yield 'rowspan past the end of the table' => ['<tr><td rowspan="99999999999999999999">a</td><td>b</td><td>c</td></tr><tr><td>d</td><td>e</td></tr>', "| a | b | c |\n|  | d | e |"];
        yield 'rowspan past the end of its row group' => ['<tbody><tr><td rowspan="9">a</td><td>b</td><td>c</td></tr></tbody><tbody>' . $row . '</tbody>', "| a | b | c |\n| x | y | z |"];
        yield 'rowspan before a row group' => ['<tr><td rowspan="9">a</td><td>b</td><td>c</td></tr><tfoot>' . $row . '</tfoot>', "| a | b | c |\n| x | y | z |"];
        yield 'rowspan after a row group' => ['<tbody><tr><td rowspan="9">a</td><td>b</td><td>c</td></tr></tbody>' . $row, "| a | b | c |\n| x | y | z |"];
        yield 'rowspan of 0' => ['<tbody><tr><td rowspan="0">a</td><td>b</td><td>c</td></tr><tr><td>d</td><td>e</td></tr><tr><td>f</td><td>g</td></tr></tbody><tfoot>' . $row . '</tfoot>', "| a | b | c |\n|  | d | e |\n|  | f | g |\n| x | y | z |"];
        yield 'colspan of 0' => ['<tr><td colspan="0">a</td><td>b</td><td>c</td></tr>', '| a | b | c |'];
        yield 'invalid spans' => ['<tr><td rowspan="-2">a</td><td rowspan="1e3">b</td><td rowspan="x">c</td></tr><tr><td colspan="-2">d</td><td colspan="x">e</td><td colspan="">f</td></tr>' . $row, "| a | b | c |\n| d | e | f |\n| x | y | z |"];
        yield 'spans in a nested table' => ['<tr><td rowspan="2">a</td><td><table><tr><td rowspan="9">b</td><td>c</td></tr><tr><td>d</td></tr></table></td><td>e</td></tr><tr><td>f</td><td>g</td></tr>', "| a | \\| b \\| c \\| \\|  \\| d \\| | e |\n|  | f | g |"];
    }

    public function testSpansInTheFirstRow(): void
    {
        $conv = [new TableConverter()];
        $this->assertHtmlGivesMarkdown('<table><caption>Cap</caption><thead><tr><th rowspan="2">A</th><th colspan="2" style="text-align: center">B</th></tr><tr><th>C</th><th>D</th></tr></thead><tr><td>a</td><td>b</td><td>c</td></tr></table>', "Cap\n\n| A | B |  |\n|---|:-:|:-:|\n|  | C | D |\n| a | b | c |", [], $conv);

        // The row after the table inside of this one starts a table of its own, with a delimiter for each column
        $this->assertHtmlGivesMarkdown('<table><tr><td rowspan="2">a</td><td>b</td></tr><table><tr><td>x</td></tr></table><tr><td align="right">c</td></tr></table>', "| a | b |\n|---|---|\n| x |\n\n|  | c |\n|---|--:|", [], $conv);
    }

    public function testSpansDoNotReachOtherTablesOrDocuments(): void
    {
        $converter = new HtmlConverter();
        $converter->getEnvironment()->addConverter(new TableConverter());

        $spans = '<table><tr><td rowspan="9">a</td><td>b</td></tr></table>';
        $table = '<table><tr><td>c</td></tr><tr><td>d</td></tr></table>';
        $this->assertSame("| a | b |\n|---|---|\n\n| c |\n|---|\n| d |", $converter->convert($spans . $table));

        $converter->convert('<div><tr><td rowspan="9">a</td></tr></div>');
        $this->assertSame("| c |\n|---|\n| d |", $converter->convert($table));
    }

    public function testSpansCannotMakeAHugeTable(): void
    {
        $converter = new HtmlConverter();
        $converter->getEnvironment()->addConverter(new TableConverter());

        // As wide as the table, but not how wide that is
        $this->assertSame("| a |\n|---|\n| b | c |", $converter->convert('<table><tr><td colspan="100%">a</td></tr><tr><td>b</td><td>c</td></tr></table>'));

        $this->assertSame('| a ' . \str_repeat('|  ', 98) . "|\n" . \str_repeat('|---', 99) . '|', $converter->convert('<table><tr><td colspan="99">a</td></tr></table>'));

        // Once there are too many, none of the rows after that have any
        $lines = \explode("\n", $converter->convert('<table><tr>' . \str_repeat('<td>a</td>', 100) . '</tr>' . \str_repeat('<tr><td colspan="90">b</td><td colspan="2">c</td></tr>', 2000) . '</table>'));
        $this->assertSame('| b ' . \str_repeat('|  ', 89) . '| c |  |', $lines[1001]);
        $this->assertSame(['| b | c |'], \array_values(\array_unique(\array_slice($lines, 1700))));

        // The limit is for the whole document, including tables inside of others
        $table = '<table><tr>' . \str_repeat('<td rowspan="0">a</td>', 250) . '</tr>' . \str_repeat('<tr></tr>', 250) . '</table>';
        foreach ([\str_repeat($table, 5), '<table><tr><td>' . \str_repeat($table, 5) . '</td></tr></table>'] as $html) {
            $this->assertLessThan(120000, \substr_count($converter->convert($html), '|  '));
        }
    }

    public function testSpansInAWideTable(): void
    {
        $converter = new HtmlConverter();
        $converter->getEnvironment()->addConverter(new TableConverter());

        $rows  = \str_repeat('<tr><th>a</th><td colspan="32">b</td><td colspan="32">c</td><td colspan="32">d</td></tr>', 50);
        $lines = \explode("\n", $converter->convert('<table><tr><th>Day</th>' . \str_repeat('<th colspan="4">h</th>', 24) . '</tr>' . $rows . '</table>'));
        $this->assertCount(52, $lines);
        $this->assertSame('| a | b ' . \str_repeat('|  ', 31) . '| c ' . \str_repeat('|  ', 31) . '| d ' . \str_repeat('|  ', 31) . '|', $lines[51]);
    }

    /**
     * @dataProvider provideTablesInsideOfTables
     *
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideTablesInsideOfTables')]
    public function testTableInsideOfATableDoesNotChangeTheOneAroundIt(string $html, string $expected, array $options = []): void
    {
        $this->assertHtmlGivesMarkdown($html, $expected, $options, [new TableConverter()]);
    }

    public function testTableBetweenRowsWithACustomConverter(): void
    {
        $converter = new class extends TableConverter {
            public function convert(ElementInterface $element): string
            {
                return $element->getAttribute('class') === 'layout' ? $element->getValue() : parent::convert($element);
            }
        };

        $html = '<table><tr><td>a</td><td>b</td></tr><table class="layout"><tr><td>x</td></tr></table><tr><td>c</td><td>d</td></tr></table>';
        $this->assertHtmlGivesMarkdown($html, "| a | b |\n|---|---|\n| x |\n| c | d |", [], [$converter]);
    }

    public function testTableInACellWhichACustomConverterUnwraps(): void
    {
        $converter = new class extends TableConverter {
            public function convert(ElementInterface $element): string
            {
                return $element->isDescendantOf('table') && ! $element->isDescendantOf('td') ? $element->getValue() : parent::convert($element);
            }
        };

        $html = '<table><tr><td><p>a</p><table><tr><th>b</th></tr><tr><td>c</td></tr></table></td></tr></table>';
        $this->assertHtmlGivesMarkdown($html, "a\n\n| b |\n|---|\n| c |", [], [$converter]);
    }

    public function testCaptionOfATableWhichACustomConverterUnwraps(): void
    {
        $converter = new class extends TableConverter {
            public function convert(ElementInterface $element): string
            {
                return $element->getAttribute('class') === 'layout' ? $element->getValue() : parent::convert($element);
            }
        };

        $html = '<table>%s<tr><td>a</td><td><table class="layout"><caption>Inner</caption><tr><td>x</td></tr></table></td></tr></table>';
        $this->assertHtmlGivesMarkdown(\sprintf($html, ''), "Inner\n\n| a | \\| x \\| \\|---\\| |\n|---|---|", [], [$converter]);
        $this->assertHtmlGivesMarkdown(\sprintf($html, '<caption>Outer</caption>'), "Outer\n\nInner\n\n| a | \\| x \\| \\|---\\| |\n|---|---|", [], [$converter]);
    }

    /**
     * @dataProvider provideLineBreaksInTableCells
     *
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideLineBreaksInTableCells')]
    public function testPreservedLineBreaksInTableCells(string $cell, string $expected, array $options = []): void
    {
        foreach ([[], ['hard_break' => true], ['strip_tags' => true]] as $others) {
            $others['table_preserve_line_breaks'] = true;
            $this->assertHtmlGivesMarkdown('<table><tr><th>' . $cell . '</th></tr><tr><td>' . $cell . '</td></tr></table>', '| ' . $expected . " |\n|---|\n| " . $expected . ' |', $options + $others, [new TableConverter()]);
        }
    }

    /**
     * @return iterable<array<int, mixed>>
     */
    public static function provideLineBreaksInTableCells(): iterable
    {
        yield ['One<br>Two', 'One<br>Two'];
        yield ['One<br><br>Two', 'One<br><br>Two'];
        yield ["One<br>\n  Two", 'One<br> Two'];
        yield ['<p>One<br>Two</p><p>Three</p>', 'One<br>Two  Three'];
        yield ['<b>One<br>Two</b>', '**One<br>Two**'];
        yield ['One<b><br></b>Two', 'One<br>Two'];
        yield ['<b>One:<br></b>Two', '**One:**<br>Two'];
        yield ['One<em><br> Two</em>', 'One<br> *Two*'];
        yield ['<b><i>One<br><br></i></b>Two', '***One***<br><br>Two'];
        yield ['<a href="u">One<br></a>Two', '[One](u)<br>Two'];
        yield ['<a href="u">One<br>Two</a>', '[One<br>Two](u)'];
        yield ['<b>One</b><br><i>Two</i>', '**One**<br>*Two*'];
        yield ['One\\<br>Two', 'One\\\\<br>Two'];
        yield ['One<br>|', 'One<br>\\|'];

        yield ['<h2>One<br>Two</h2>', 'One<br>Two ----------'];
        yield ['<blockquote>One<br>Two</blockquote>', '> One<br>Two'];
        yield ['<h3>One<br><br><blockquote>Two</blockquote></h3>', '### One<br><br>> Two'];

        // Nothing to separate at either end
        yield ['<br>One<br> <br>&nbsp;', 'One'];
        yield ['<p>One<br></p>', 'One'];
        yield ['<br>', ''];
        yield ['<h3><br></h3>One', 'One'];

        // The tag would be shown as text in code
        yield ['<code>a<br>b</code>', '`a b`'];
        yield ['&lt;br&gt;One', '&lt;br&gt;One'];
        yield ['One<br>Two', 'OneTwo', ['remove_nodes' => 'br']];
    }

    public function testLineBreaksInTableCellsByDefault(): void
    {
        $html = '<table><tr><td><br>One<br>Two<b><br><br>Three</b><br></td></tr></table>';
        foreach ([[], ['table_preserve_line_breaks' => false], ['strip_tags' => true]] as $options) {
            $this->assertHtmlGivesMarkdown($html, "| One   Two **Three** |\n|---|", $options, [new TableConverter()]);
        }

        $this->assertHtmlGivesMarkdown($html, "| One Two **Three** |\n|---|", ['hard_break' => true], [new TableConverter()]);
    }

    public function testPreservedLineBreaksAroundTableCells(): void
    {
        $options = ['table_preserve_line_breaks' => true];
        $table   = [new TableConverter()];
        $this->assertHtmlGivesMarkdown('<table><caption>a<br>b</caption><tr><td>x</td></tr></table>c<br>d', "a  \nb\n\n| x |\n|---|\n\nc  \nd", $options, $table);
        $this->assertHtmlGivesMarkdown('<table><tr><td>a<br>b</td></tr></table>', "<table><tr><td>a  \nb</td></tr></table>", $options);
        $this->assertHtmlGivesMarkdown('<table><tr><td><table><caption>a<br>b</caption><tr><td>c<br>d</td></tr></table></td></tr></table>', "| a<br>b  \\| c<br>d \\| |\n|---|", $options, $table);
        $this->assertHtmlGivesMarkdown('<table><tr><td><del>a<br></del>b</td></tr></table>', "| ~~a~~<br>b |\n|---|", $options, [new TableConverter(), new StrikethroughConverter()]);
    }

    public function testPreservedLineBreaksBetweenListItemsInTableCells(): void
    {
        $options = ['table_preserve_line_breaks' => true];
        $this->assertHtmlGivesMarkdown('<table><tr><td><ol><br><li>One<br>Two</li><br><li>Three</li></ol></td></tr></table>', "| 1. One<br>Two    2. Three |\n|---|", $options, [new TableConverter()]);
        $this->assertHtmlGivesMarkdown('<table><tr><td><ol><li>One</li><p><br></p><li>Two</li><b><br><br></b><li>Three</li></ol></td></tr></table>', "| 1. One 2. Two       3. Three |\n|---|", $options, [new TableConverter()]);
        $this->assertHtmlGivesMarkdown('<table><tr><td><menu><li>One</li><br><li>Two</li></menu></td></tr></table>', "| 1. One     2. Two |\n|---|", $options + ['strip_tags' => true], [new TableConverter()]);
    }

    public function testPreservedLineBreaksInTableCellsWithCustomConverters(): void
    {
        $options = ['table_preserve_line_breaks' => true];
        $table   = new class extends TableConverter {
        };
        $this->assertHtmlGivesMarkdown('<table><tr><td>One<br>Two<br></td></tr></table>', "| One<br>Two |\n|---|", $options, [$table]);

        $lineBreak = new class extends HardBreakConverter {
            public function convert(ElementInterface $element): string
            {
                return $element->getAttribute('class') === 'space' ? ' ' : parent::convert($element);
            }
        };
        $this->assertHtmlGivesMarkdown('<table><tr><td>a<br class="space">b<br>c</td></tr></table>', "| a b<br>c |\n|---|", $options, [new TableConverter(), $lineBreak]);
    }

    public function testTableInACellWithoutAConverter(): void
    {
        $converter = new class extends TableConverter {
            /**
             * @return string[]
             */
            public function getSupportedTags(): array
            {
                return \array_diff(parent::getSupportedTags(), ['th']);
            }
        };

        $html = '<table><tr><th><p>a</p><table><tr><td>x</td></tr><tr><td>y</td></tr></table></th></tr></table>';
        $this->assertHtmlGivesMarkdown($html, "a\n\n| x |\n|---|\n| y |\n\n|\n||", ['strip_tags' => true], [$converter]);
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2?: array<string, mixed>}>
     */
    public static function provideTablesInsideOfTables(): iterable
    {
        $table = '<table><tr><td>x</td></tr></table>';

        yield 'in a row' => ['<table><tr><th>A</th><th>B</th></tr><tr><td>a</td><td>' . $table . '</td></tr><tr><td>c</td><td>d</td></tr></table>', "| A | B |\n|---|---|\n| a | \\| x \\| |\n| c | d |"];
        yield 'in the header' => ['<table><tr><th>A</th><th>' . $table . '</th><th align="right">C</th></tr><tr><td>a</td><td>b</td><td>c</td></tr></table>', "| A | \\| x \\| | C |\n|---|---|--:|\n| a | b | c |"];
        yield 'two levels deep' => ['<table><tr><th>A</th></tr><tr><td><table><tr><td>' . $table . '</td></tr></table></td></tr><tr><td>b</td></tr></table>', "| A |\n|---|\n| \\| \\| x \\| \\| |\n| b |"];
        yield 'below a caption' => ['<table><caption>Cap</caption><tr><td>' . $table . '</td></tr></table>', "Cap\n\n| \\| x \\| |\n|---|", ['table_caption_side' => 'top']];
        yield 'both with a caption' => ['<table><caption>Outer</caption><tr><td>a</td><td><table><caption>Inner</caption><tr><td>x</td></tr></table></td></tr></table>', "Outer\n\n| a | Inner  \\| x \\| |\n|---|---|"];
        yield 'both with a caption at the bottom' => ['<table><caption>Outer</caption><tr><td><table><caption>Inner</caption><tr><td>x</td></tr></table></td></tr></table>', "| \\| x \\|  Inner |\n|---|\n\nOuter", ['table_caption_side' => 'bottom']];
        yield 'both with a caption, outside of a cell' => ['<table><caption>Outer</caption><tr><table><caption>Inner</caption><tr><td>x</td></tr></table></tr></table>', "Outer\n\nInner\n\n| x |\n|---|\n\n|\n||"];
        yield 'between rows' => ['<table><tr><td>a</td><td>b</td></tr>' . $table . '<tr><td>c</td><td>d</td></tr></table>', "| a | b |\n|---|---|\n| x |\n\n| c | d |\n|---|---|"];
        yield 'between cells' => ['<table><tr><td>a</td>' . $table . '<td>b</td></tr></table>', "| a | x |\n|---|---|\n\n| b |\n|---|"];
        yield 'several in one cell' => ['<table><tr><td>a</td><td align="right">' . $table . $table . '</td><td>b</td></tr></table>', "| a | \\| x \\|  \\| x \\| | b |\n|---|--:|---|"];
        yield 'in a caption' => ['<table><caption><p>Cap</p>' . $table . '</caption><tr><td>a</td></tr></table>', "Cap\n\n| x |\n|---|\n\n| a |\n|---|"];
        yield 'in a caption inside of a cell' => ['<table><tr><td>a<caption><p>Cap</p>' . $table . '</caption></td></tr></table>', "Cap\n\n| x |\n|---|\n\n| a |\n|---|"];
        yield 'between rows of one in a cell' => ['<table><tr><td><table><tr><td>a</td></tr>' . $table . '<tr><td>b</td></tr></table></td></tr></table>', "| \\| a \\| \\| x \\|  \\| b \\| |\n|---|"];
        yield 'after a caption outside of any table' => ['<caption>Cap</caption>' . $table, "Cap\n\n| x |\n|---|"];
    }

    public function testCodeSamples(): void
    {
        $this->assertHtmlGivesMarkdown('<code>&lt;p&gt;Some sample HTML&lt;/p&gt;</code>', '`<p>Some sample HTML</p>`');
        $this->assertHtmlGivesMarkdown("<code>\n&lt;p&gt;Some sample HTML&lt;/p&gt;\n&lt;p&gt;And another line&lt;/p&gt;\n</code>", '`<p>Some sample HTML</p> <p>And another line</p>`');
        $this->assertHtmlGivesMarkdown('<code>`</code>', '`` ` ``');
        $this->assertHtmlGivesMarkdown('<code>test</code>', '`test`');
        $this->assertHtmlGivesMarkdown('<code>test `` test</code>', '`test `` test`');
        $this->assertHtmlGivesMarkdown('<code>test` `test</code>', '``test` `test``');
        $this->assertHtmlGivesMarkdown("<p><code>\n&lt;p&gt;Some sample HTML&lt;/p&gt;\n&lt;p&gt;And another line&lt;/p&gt;\n</code></p><p>Paragraph after code.</p>", "`<p>Some sample HTML</p> <p>And another line</p>`\n\nParagraph after code.");
        $this->assertHtmlGivesMarkdown("<p><code>\n#sidebar h1 {\n    font-size: 1.5em;\n    font-weight: bold;\n}\n</code></p>", '`#sidebar h1 {    font-size: 1.5em;    font-weight: bold; }`');
        $this->assertHtmlGivesMarkdown("<p><code>#sidebar h1 {\n    font-size: 1.5em;\n    font-weight: bold;\n}\n</code></p>", '`#sidebar h1 {    font-size: 1.5em;    font-weight: bold; }`');
        $this->assertHtmlGivesMarkdown('<pre><code>&lt;p&gt;Some sample HTML&lt;/p&gt;</code></pre>', "```\n<p>Some sample HTML</p>\n```");
        $this->assertHtmlGivesMarkdown('<pre><code class="language-php">&lt;?php //Some php code ?&gt;</code></pre>', "```php\n<?php //Some php code ?>\n```");
        $this->assertHtmlGivesMarkdown("<pre><code class=\"language-php\">&lt;?php //Some multiline php code\n\$myVar = 2; ?&gt;</code></pre>", "```php\n<?php //Some multiline php code\n\$myVar = 2; ?>\n```");
        $this->assertHtmlGivesMarkdown("<pre><code>&lt;p&gt;Multiline HTML&lt;/p&gt;\n&lt;p&gt;Here's the second line&lt;/p&gt;</code></pre>", "```\n<p>Multiline HTML</p>\n<p>Here's the second line</p>\n```");
        $this->assertHtmlGivesMarkdown("<pre><code>&lt;p&gt;Multiline HTML&lt;/p&gt;\n&lt;p&gt;Here's the second line&lt;/p&gt;</code></pre>\n<p>line</p>", "```\n<p>Multiline HTML</p>\n<p>Here's the second line</p>\n```\n\nline");
        $this->assertHtmlGivesMarkdown("<pre><code>a\nb\n</code></pre>", "```\na\nb\n```");
        $this->assertHtmlGivesMarkdown("<pre><code class=\"language-php\">a\r\n</code></pre>", "```php\na\n```");
        $this->assertHtmlGivesMarkdown("<pre><code>a\n\n</code></pre>", "```\na\n\n```");
        $this->assertHtmlGivesMarkdown('<pre><code></code></pre>', "```\n```");
        $this->assertHtmlGivesMarkdown("<ul><li><pre><code>a\n</code></pre></li></ul>", "-   ```\n    a\n    ```");
        $this->assertHtmlGivesMarkdown('<ul><li><pre>&lt;b&gt;</pre></li></ul>', "*   ```\n    <b>\n    ```", ['list_item_style' => '*']);
        $this->assertHtmlGivesMarkdown('<ul><li><pre>&lt;b&gt;</pre></li></ul>', "+   ```\n    <b>\n    ```", ['list_item_style' => '+']);
        $this->assertHtmlGivesMarkdown('<ul><li><pre>&lt;b&gt;</pre></li></ul>', "> ```\n    <b>\n    ```", ['list_item_style' => '>']);
        $this->assertHtmlGivesMarkdown("<ol><li><pre><code>a\n  b\n</code></pre><p>c</p></li></ol>", "1.  ```\n    a\n      b\n    ```\n    \n    c");
        $this->assertHtmlGivesMarkdown('<ol start="10"><li><pre>a</pre></li></ol>', "10. ```\n    a\n    ```");
        $this->assertHtmlGivesMarkdown('<ol start="100"><li><pre>a</pre></li></ol>', "100. ```\n     a\n     ```");
        $this->assertHtmlGivesMarkdown("<ul><li><p>a</p><pre><code>b\n</code></pre></li></ul>", "- a\n    \n    ```\n    b\n    ```");
        $this->assertHtmlGivesMarkdown('<ul><li>a</li><li><pre>b</pre></li><li>c</li></ul>', "- a\n-   ```\n    b\n    ```\n- c");
        $this->assertHtmlGivesMarkdown('<ul><li>a<ol><li><pre>b</pre></li></ol></li></ul>', "- a\n    1.  ```\n        b\n        ```");
        $this->assertHtmlGivesMarkdown('<ul><li><pre>```a</pre></li></ul>', "-   ````\n    ```a\n    ````");
        $this->assertHtmlGivesMarkdown('<ul><li><code>` ``</code><br>b</li></ul>', "- ``` ` `` ```  \n    b");

        // The spaces left before the nested list don't indent its marker
        $this->assertHtmlGivesMarkdown("<ul>\n  <li>\n    <p>a</p>\n    <!-- b -->\n    <ul>\n      <li><pre>c</pre></li>\n    </ul>\n  </li>\n</ul>", "- a\n    \n     \n    -   ```\n        c\n        ```");
        $this->assertHtmlGivesMarkdown('<ul><li><p>a</p> <!--b--><ol><li><pre>c</pre></li></ol></li></ul>', "- a\n    \n     \n    1.  ```\n        c\n        ```");
        $this->assertHtmlGivesMarkdown('<ul><li><pre>a</pre> <!--b--> <!--c--> <ol><li><pre>d</pre></li></ol></li></ul>', "-   ```\n    a\n    ```\n    \n      \n    1.  ```\n        d\n        ```");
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

    /**
     * @see https://github.com/thephpleague/html-to-markdown/issues/245
     */
    public function testHighlightedCodeUsesTextWithOrWithoutStripTags(): void
    {
        foreach ([[], ['strip_tags' => true]] as $options) {
            $this->assertHtmlGivesMarkdown('<pre><span class="keyword">if</span> (a &gt; b)<br>  foo()</pre>', "```\nif (a > b)\n  foo()\n```", $options);
            $this->assertHtmlGivesMarkdown('<pre><code class="language-php"><span>one<br><br class="break">two</span></code></pre>', "```php\none\n\ntwo\n```", $options);
            $this->assertHtmlGivesMarkdown('<code><a href="x">a</a><br><b>b</b></code>', '`a b`', $options);
            $this->assertHtmlGivesMarkdown('<code>&lt;br&gt; &amp;lt;</code>', '`<br> &lt;`', $options);
        }
    }

    public function testBlocksInHighlightedCodeShareLineBoundaries(): void
    {
        $this->assertHtmlGivesMarkdown('<pre>top<div><b>one</b></div><div>  two</div>end</pre>', "```\ntop\none\n  two\nend\n```");
        $this->assertHtmlGivesMarkdown("<pre>top\n<div>one</div>\n\nend</pre>", "```\ntop\none\n\nend\n```");
        $this->assertHtmlGivesMarkdown('<pre><div>one<br></div><div>two</div></pre>', "```\none\ntwo\n```");
        $this->assertHtmlGivesMarkdown('<code>a<div>b</div>c</code>', '`a b c`');
        $this->assertHtmlGivesMarkdown('<pre><div>a</div><div><br></div><div>b</div></pre>', "```\na\n\nb\n```");
        $this->assertHtmlGivesMarkdown('<pre>a<hr>b</pre>', "```\na\nb\n```", ['strip_tags' => true]);
    }

    public function testNewlineInAHighlightedBlockIsALineOfItsOwn(): void
    {
        $this->assertHtmlGivesMarkdown("<pre><div>a</div><div>\n</div><div>b</div></pre>", "```\na\n\nb\n```");
        $this->assertHtmlGivesMarkdown("<pre><code><div><div>a</div></div><div><div>\n</div></div><div><div>b</div></div></code></pre>", "```\na\n\nb\n```");
        $this->assertHtmlGivesMarkdown("<pre>a<div>\nb</div></pre>", "```\na\n\nb\n```");

        // Between blocks it only separates them
        $this->assertHtmlGivesMarkdown("<pre><div>a</div><div><div></div>\n<div>b</div></div></pre>", "```\na\nb\n```");
        $this->assertHtmlGivesMarkdown("<pre><div>a</div>\n<div>b</div></pre>", "```\na\nb\n```");
        $this->assertHtmlGivesMarkdown("<pre><div>a</div><div></div>\n<div>b</div></pre>", "```\na\nb\n```");
        $this->assertHtmlGivesMarkdown("<code><div>a</div><div>\n</div><div>b</div></code>", '`a b`');
    }

    public function testBreakAfterHighlightedBlockStartsAnotherLine(): void
    {
        $this->assertHtmlGivesMarkdown('<pre><div>a</div><br>b</pre>', "```\na\n\nb\n```");
        $this->assertHtmlGivesMarkdown('<code><div>a</div><br>b</code>', '`a b`');
    }

    public function testRemovedSiblingsDoNotHideTheCodeLanguage(): void
    {
        $html = '<pre><span>1</span><code class="language-php">x</code><span>2</span></pre>';
        $this->assertHtmlGivesMarkdown($html, "```php\nx\n```", ['remove_nodes' => 'span']);
        $this->assertHtmlGivesMarkdown($html, "```\n1x2\n```");
    }

    public function testRemovedNodesAreExcludedFromCodeText(): void
    {
        $this->assertHtmlGivesMarkdown('<pre>a<span><b>omit</b></span>b</pre>', "```\nab\n```", ['remove_nodes' => 'b']);
        $this->assertHtmlGivesMarkdown('<code>a<span>omit</span>b</code>', '`ab`', ['remove_nodes' => 'span']);
    }

    public function testCodeSkipsHiddenContent(): void
    {
        $this->assertHtmlGivesMarkdown('<pre>a<script>x()</script>b</pre>', "```\nab\n```");
        $this->assertHtmlGivesMarkdown('<code>a<style>b {}</style>b</code>', '`ab`', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<pre>a<template><div>x<br>y</div></template>b</pre>', "```\nab\n```");
        $this->assertHtmlGivesMarkdown('<pre><style>x</style><code class="language-php">a</code></pre>', "```php\na\n```");
        $this->assertHtmlGivesMarkdown('<em><pre>a<template>x</template>b</pre></em>', '*<pre>ab</pre>*');
    }

    /**
     * @dataProvider provideRemovedSiblingsOfCode
     */
    #[DataProvider('provideRemovedSiblingsOfCode')]
    public function testCustomConvertersDoNotGetWhatIsRemovedNextToCode(string $sibling): void
    {
        $converter = new class implements ConverterInterface {
            public function convert(ElementInterface $element): string
            {
                $code = $element->getValue();

                return \strpos($code, '```') === 0 ? $code . "\n\n" : "~~~\n" . $code . "\n~~~\n\n";
            }

            /**
             * @return string[]
             */
            public function getSupportedTags(): array
            {
                return ['pre'];
            }
        };

        $code    = '<code class="language-php">a</code>';
        $options = ['remove_nodes' => 'button'];
        $this->assertHtmlGivesMarkdown('<pre>' . $code . $sibling . '</pre><p>b</p>', "```php\na\n```\n\nb", $options, [$converter]);
        $this->assertHtmlGivesMarkdown('<pre>' . $sibling . $code . '</pre><p>b</p>', "```php\na\n```\n\nb", $options, [$converter]);
    }

    /**
     * @return iterable<string, string[]>
     */
    public static function provideRemovedSiblingsOfCode(): iterable
    {
        yield 'removed node' => ['<button>Copy</button>'];
        yield 'script' => ['<script>x</script>'];
        yield 'style' => ['<style>x</style>'];
        yield 'template' => ['<template><b>x</b></template>'];
    }

    public function testCustomConvertersCanReadCommentsNextToCode(): void
    {
        $converter = new class extends PreformattedConverter {
            public function convert(ElementInterface $element): string
            {
                return '**' . \trim($element->getChildren()[0]->getValue()) . "**\n\n" . parent::convert($element);
            }
        };

        $this->assertHtmlGivesMarkdown('<pre><!-- a.php --><code>x</code></pre>', "**a.php**\n\n```\nx\n```", [], [$converter]);
    }

    public function testTagsInsideOfCodeDoNotCountAsBlocks(): void
    {
        $html = '<p><label><code><div>a</div></code></label>b <code>c</code></p>';
        $this->assertHtmlGivesMarkdown($html, '<wbr><label><code>a</code></label>b <code>c</code>');

        $converter = new class extends CodeConverter {
        };
        $this->assertHtmlGivesMarkdown($html, "<label><code>a</code></label>\nb <code>c</code>", [], [$converter]);
    }

    public function testRemovedSiblingsDoNotHideTheLanguageOfCodeKeptAsHtml(): void
    {
        $this->assertHtmlGivesMarkdown('<div><pre><b>x</b><code class="language-php">a</code></pre></div>', "<div>\n\n<pre><code class=\"language-php\">a</code></pre>\n\n</div>", ['remove_nodes' => 'b']);
    }

    public function testNestedPreIgnoresOnlyItsFirstLiteralNewline(): void
    {
        $this->assertHtmlGivesMarkdown("<pre><pre>\nb</pre></pre>", "```\nb\n```");
        $this->assertHtmlGivesMarkdown("<pre><pre>\n\nb</pre></pre>", "```\n\nb\n```");
        $this->assertHtmlGivesMarkdown('<pre><pre><br>b</pre></pre>', "```\n\nb\n```");
    }

    public function testBreaksInNestedCodeArePreserved(): void
    {
        $this->assertHtmlGivesMarkdown('<pre><code>outer <code>one<br>two</code></code></pre>', "```\nouter one\ntwo\n```");
        $this->assertHtmlGivesMarkdown('<pre><code><br>one</code>two</pre>', "```\n\nonetwo\n```");
        $this->assertHtmlGivesMarkdown('<pre><br>&lt;span&gt;&lt;br&gt;&lt;/span&gt;</pre>', "```\n\n<span><br></span>\n```");
        $this->assertHtmlGivesMarkdown("<pre>\n<span>\ntext</span></pre>", "```\n\ntext\n```");
        $this->assertHtmlGivesMarkdown('<em><pre><br>first</pre></em>', '*<pre>&#10;&#10;first</pre>*');
        $this->assertHtmlGivesMarkdown('<div><code>a<br>b</code></div>', '<div><code>a b</code></div>');
    }

    public function testHighlightedFenceIsTreatedLikeAnyOther(): void
    {
        // In the <pre> itself, it's taken for the fence of the code block
        $this->assertHtmlGivesMarkdown("<pre><span>```</span><b>c++</b>\nx\n<span>```</span></pre>", "```cpp\nx\n```");
        $this->assertHtmlGivesMarkdown('<pre><code>```<br>x</code><code><br>```</code></pre>', "```\nx\n```");

        // A line with nothing else on it can come from tags which are removed or converted to line breaks
        $html = '<pre><code class="language-cpp">a&#10;&#96;&#96;&#96;&#10;&#60;b&#62;&#10;</code></pre>';
        $this->assertHtmlGivesMarkdown("<pre><code class=\"language-c++\">a\n<b>`</b>`<i>`</i>\n&lt;b&gt;</code></pre>", $html);
        $this->assertHtmlGivesMarkdown('<pre><code class="language-c++">a<br>```<br>&lt;b&gt;</code></pre>', $html);
        $this->assertHtmlGivesMarkdown('<pre><code class="language-c++"><div>a</div><div><span>```</span></div><div>&lt;b&gt;</div></code></pre>', $html);
        $this->assertHtmlGivesMarkdown('<pre><code class="language-c++">a<br>``<script>x</script>`<!--x--><br>&lt;b&gt;</code></pre>', $html);

        $converter = new class extends CodeConverter {
        };
        $this->assertHtmlGivesMarkdown('<pre><code class="language-c++">a<br>```<br>&lt;b&gt;</code></pre>', $html, [], [$converter]);

        $this->assertHtmlGivesMarkdown('<pre><span>a<br>```<br></span>b</pre>', '<pre><code>a&#10;&#96;&#96;&#96;&#10;b&#10;</code></pre>');
        $this->assertHtmlGivesMarkdown('<pre><code>a<br><b>```</b>b</code></pre>', "````\na\n```b\n````");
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
        $this->assertHtmlGivesMarkdown('<p>x</p><!-- </body> -->', "x\n\n<!-- &lt;/body> -->", ['preserve_comments' => true]);
    }

    public function testNestedCode(): void
    {
        $this->assertHtmlGivesMarkdown('<pre><pre>a</pre></pre>', "```\na\n```");
        $this->assertHtmlGivesMarkdown('<pre><pre></pre></pre>', "```\n```");
        $this->assertHtmlGivesMarkdown('<pre>a<pre class="x">b</pre>c</pre>', "```\na\nb\nc\n```");
        $this->assertHtmlGivesMarkdown('<pre><code><pre>a</pre></code></pre>', "```\na\n```");
        $this->assertHtmlGivesMarkdown('<pre><code>a<code>b</code></code></pre>', "```\nab\n```");
        $this->assertHtmlGivesMarkdown('<code><code>a</code></code>', '`a`');
        $this->assertHtmlGivesMarkdown('<p><code>a<li><code>b</code></li></code></p>', '`a b`');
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
        $this->assertHtmlGivesMarkdown('<code>  </code>', '<code>  </code>');
        $this->assertHtmlGivesMarkdown('<code>a<code>`b`</code></code>', '`` a`b` ``');
        $this->assertHtmlGivesMarkdown('<code>a<code>b</code></code>', '`ab`');
        $this->assertHtmlGivesMarkdown("<p>x <code>a` `\n```\n**b**</code> y</p>", 'x ``a` ` ``` **b**`` y');
    }

    public function testLineBreaksInsideInlineCode(): void
    {
        $this->assertHtmlGivesMarkdown("<p>Run <code>git commit\n--amend</code> now</p>", 'Run `git commit --amend` now');
        $this->assertHtmlGivesMarkdown("<p><code>a\r\nb\rc</code></p>", '`a b c`');
        $this->assertHtmlGivesMarkdown("<p><code>a\n\nb</code></p>", '`a b`');
        $this->assertHtmlGivesMarkdown("<p><code>a\n`b</code></p>", '``a `b``');
        $this->assertHtmlGivesMarkdown("<h3><code>a\nb</code></h3>", '### `a b`');
        $this->assertHtmlGivesMarkdown("<p><code><span>a</span>\n<span>b\n</span>c<br>\nd</code></p>", '`a b c d`');

        // Kept as HTML
        $this->assertHtmlGivesMarkdown("<div>x <code>a\nb</code></div>", '<div>x <code>a b</code></div>');
        $this->assertHtmlGivesMarkdown("<div>x <code>\na\n</code></div>", '<div>x <code>a</code></div>');
        $withoutCodeConverter = new Environment();
        $withoutCodeConverter->addConverter(new ParagraphConverter());
        $this->assertSame('<code>a b c</code>', (new HtmlConverter($withoutCodeConverter))->convert("<p><code>a\nb&#13;c</code></p>"));

        // Browsers don't merge a line break with a no-break space
        $this->assertHtmlGivesMarkdown("<p><code>a&nbsp;\nb</code></p>", "`a\u{A0} b`");

        // There's already something to keep these apart, or nothing to keep apart
        $this->assertHtmlGivesMarkdown("<p><code>a\n    b</code></p>", '`a    b`');
        $this->assertHtmlGivesMarkdown("<p><code>a \nb</code></p>", '`a b`');
        $this->assertHtmlGivesMarkdown("<p><code>a\n \nb</code></p>", '`a b`');
        $this->assertHtmlGivesMarkdown("<p>x<code>\na\n</code>y</p>", 'x`a`y');
        $this->assertHtmlGivesMarkdown("<p>x<code>\n</code>y</p>", 'xy');
    }

    /**
     * @dataProvider provideFenceLines
     */
    #[DataProvider('provideFenceLines')]
    public function testCodeBlockWithAFenceOnALineIsKeptAsHtml(string $line): void
    {
        $encoded = \str_replace(['`', "\t"], ['&#96;', '&#9;'], $line);

        $html = '<pre><code>' . $encoded . '&#10;&#60;b&#62;&#10;</code></pre>';
        $this->assertHtmlGivesMarkdown('<pre>' . $line . "\n&lt;b&gt;</pre>", $html);
        $this->assertHtmlGivesMarkdown('<pre><code>' . $line . "\n&lt;b&gt;</code></pre>", $html);

        $html = '<pre><code class="language-php">a&#10;' . $encoded . '&#10;&#60;b&#62;&#10;</code></pre>';
        $this->assertHtmlGivesMarkdown("<pre><code class=\"language-php\">a\n" . $line . "\n&lt;b&gt;\n</code></pre>", $html);
        $this->assertHtmlGivesMarkdown("<ul><li>x<pre><code class=\"language-php\">a\n" . $line . "\n&lt;b&gt;</code></pre></li></ul>", "- x\n    \n    <wbr>" . $html);
        $this->assertHtmlGivesMarkdown("<blockquote><pre><code class=\"language-php\">a\n" . $line . "\n&lt;b&gt;</code></pre></blockquote>", '> ' . $html);
    }

    /**
     * @return iterable<string[]>
     */
    public static function provideFenceLines(): iterable
    {
        yield ['```'];
        yield ['`````'];
        yield ['   ```'];
        yield ['        ```'];
        yield ["\t```"];
        yield ["``` \t"];
    }

    /**
     * @dataProvider provideLinesWhichAreNotFences
     */
    #[DataProvider('provideLinesWhichAreNotFences')]
    public function testCodeBlockWithBackticksAndOtherTextOnALineIsFenced(string $line, string $fence): void
    {
        $this->assertHtmlGivesMarkdown("<pre><code class=\"language-php\">a\n" . $line . "\n&lt;b&gt;</code></pre>", $fence . "php\na\n" . $line . "\n<b>\n" . $fence);
    }

    /**
     * @return iterable<string[]>
     */
    public static function provideLinesWhichAreNotFences(): iterable
    {
        yield ['``', '```'];
        yield ['~~~', '```'];
        yield ['```php', '````'];
        yield ['``` x', '````'];
        yield ['x ```', '````'];
        yield ['- ```', '````'];
        yield ['``` `', '````'];
    }

    public function testCodeBlockKeptAsHtmlForAFenceInIt(): void
    {
        $this->assertHtmlGivesMarkdown("<pre>a\n```</pre><p><code>&lt;b&gt;</code></p>", "<pre><code>a&#10;&#96;&#96;&#96;&#10;</code></pre>\n\n`<b>`");
        $this->assertHtmlGivesMarkdown("x<pre>\n\n```</pre>y", "x\n\n<pre><code>&#10;&#96;&#96;&#96;&#10;</code></pre>\n\ny");
        $this->assertHtmlGivesMarkdown("<pre><code class=\"language-c++\">```\na\n```</code></pre>", '<pre><code class="language-cpp">&#96;&#96;&#96;&#10;a&#10;&#96;&#96;&#96;&#10;</code></pre>');

        $this->assertHtmlGivesMarkdown("<pre>```\na\n```\n&lt;b&gt;\n```\nb\n```</pre>", '<pre><code>&#96;&#96;&#96;&#10;a&#10;&#96;&#96;&#96;&#10;&#60;b&#62;&#10;&#96;&#96;&#96;&#10;b&#10;&#96;&#96;&#96;&#10;</code></pre>');
        $this->assertHtmlGivesMarkdown("<pre>a\n\tb\n```</pre>", '<pre><code>a&#10;&#9;b&#10;&#96;&#96;&#96;&#10;</code></pre>');

        $html = '<pre><code>&#96;&#96;&#96;&#10;</code></pre>';
        $this->assertHtmlGivesMarkdown('<ul><li><pre>```</pre></li><li><code>&lt;b&gt;</code></li></ul>', '- <wbr>' . $html . "\n- `<b>`");
        $this->assertHtmlGivesMarkdown('<ul><li>a</li><li> <pre>```</pre></li></ul>', "- a\n- <wbr>" . $html);
        $this->assertHtmlGivesMarkdown('<ul><li><blockquote><pre>```</pre></blockquote></li></ul>', '- > <wbr>' . $html);
        $this->assertHtmlGivesMarkdown('<ul><li>x<pre>```</pre></li><li>a</li></ul>', "- x\n    \n    <wbr>" . $html . "\n- a");
        $this->assertHtmlGivesMarkdown('<ul><li><blockquote><p>x</p><pre>```</pre></blockquote></li></ul>', "- > x\n    > \n    > <wbr>" . $html);

        // One written out as text is taken for the fence of the code block
        $this->assertHtmlGivesMarkdown("<pre>```php\na\n```</pre>", "```php\na\n```");
        $this->assertHtmlGivesMarkdown("<pre>````php\n```\na\n````</pre>", '<pre><code class="language-php">&#96;&#96;&#96;&#10;a&#10;</code></pre>');

        $code = new class extends CodeConverter {
            public function convert(ElementInterface $element): string
            {
                return "````php {.b}\n" . $element->getValue() . "\n````";
            }
        };
        $pre  = new class extends PreformattedConverter {
        };
        $this->assertHtmlGivesMarkdown("<pre><code>a\n```\nb</code></pre>", '<pre><code class="language-php">a&#10;&#96;&#96;&#96;&#10;b&#10;</code></pre>', [], [$code, $pre]);
    }

    public function testCodeAfterACodeBlockKeptAsHtmlWhenItsBlankLineIsTrimmed(): void
    {
        $trim = new class implements ConverterInterface {
            public function convert(ElementInterface $element): string
            {
                return \trim($element->getValue());
            }

            /**
             * @return string[]
             */
            public function getSupportedTags(): array
            {
                return ['details'];
            }
        };

        $html = "q\n\n<pre><code>&#96;&#96;&#96;&#10;</code></pre>";
        $this->assertHtmlGivesMarkdown('<details>q<pre>```</pre></details><code>&lt;b&gt;</code>', $html . '<code>&#60;b&#62;</code>', [], [$trim]);
    }

    public function testPreformatContainingBackticksIsAlwaysFenced(): void
    {
        $script = '&lt;script&gt;alert(1)&lt;/script&gt;';

        $this->assertHtmlGivesMarkdown('<pre>`a` ' . $script . ' `b`</pre>', "```\n`a` <script>alert(1)</script> `b`\n```");
        $this->assertHtmlGivesMarkdown("<pre>`a`\n\n" . $script . "\n\n`b`</pre>", "```\n`a`\n\n<script>alert(1)</script>\n\n`b`\n```");
        $this->assertHtmlGivesMarkdown('<pre><code>a</code>' . $script . '<code>b</code></pre>', "```\na<script>alert(1)</script>b\n```");
        $this->assertHtmlGivesMarkdown("<pre><code>a = 1</code>\n<code>b = 2</code></pre>", "```\na = 1\nb = 2\n```");
        $this->assertHtmlGivesMarkdown('<pre><span>1</span><code class="language-php">a</code></pre>', "```\n1a\n```");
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
        $this->assertHtmlGivesMarkdown('<div><pre>' . $script . '</pre></div>', "<div>\n\n<pre>&#60;script&#62;alert&#40;1&#41;&#60;&#47;script&#62;</pre>\n\n</div>");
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
        $this->assertHtmlGivesMarkdown('<address>x</address><code>' . $script . '</code>', "<address>x</address>\n\n" . $encoded);
        $this->assertHtmlGivesMarkdown('<a id="x"><br><code>' . $script . '</code></a>', "<a id=\"x\">  \n" . $encoded . '</a>', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<!-- ` --><p><code>' . $script . '</code></p>', "<!-- &#96; -->\n\n" . $encoded, ['preserve_comments' => true]);

        $this->assertHtmlGivesMarkdown('<body class="home"><p>Use <code>' . $script . '</code></p></body>', '<wbr><body class="home">Use ' . $encoded);
        $this->assertHtmlGivesMarkdown('<html lang="en"><body><p>Use <code>' . $script . '</code></p></body></html>', '<wbr><html lang="en"><body>Use ' . $encoded);
        // <source> isn't used here since only libxml 2.14+ knows it's a void element
        $this->assertHtmlGivesMarkdown('<p>a</p><p><param name="x"><code>' . $script . '</code></p>', "a\n\n<param name=\"x\"></param>" . $encoded);
        $this->assertHtmlGivesMarkdown('<p>a</p><section><code>' . $script . '</code></section>', "a\n\n<section>" . $encoded . '</section>');

        // These blocks aren't ended by a blank line
        $this->assertHtmlGivesMarkdown("<p>a</p><style>b{}\n\nc{}</style><code>" . $script . '</code>', "a\n\n<style>b{}\n\nc{}</style>\n\n" . $encoded);
        $this->assertHtmlGivesMarkdown("<!-- a\n\nb --><p><code>" . $script . '</code></p>', "<!-- a b -->\n\n" . $encoded, ['preserve_comments' => true]);

        // Some parsers don't parse Markdown again after a blank line
        $this->assertHtmlGivesMarkdown('<div><p>a</p><p>Use <code>foo()</code></p></div>', "<div>a\n\nUse <code>foo&#40;&#41;</code>\n\n</div>");
        $this->assertHtmlGivesMarkdown('<div><p>a</p><div>Use <code>foo()</code></div></div>', "<div>a\n\n<div>Use <code>foo&#40;&#41;</code></div>\n</div>");

        // Markdown is still parsed here
        $this->assertHtmlGivesMarkdown('<div><code>' . $script . '</code></div>', '`<script>alert(1)</script>`', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<p><span>x</span> y <code>' . $script . '</code></p>', '<span>x</span> y `<script>alert(1)</script>`');
    }

    /**
     * @dataProvider provideCodeInsideOfKeptBlocks
     */
    #[DataProvider('provideCodeInsideOfKeptBlocks')]
    public function testCodeInsideOfKeptBlocksStaysAsHtml(string $html, string $expected): void
    {
        $this->assertHtmlGivesMarkdown($html, $expected);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideCodeInsideOfKeptBlocks(): iterable
    {
        yield 'later paragraph' => ['<div><p>a</p><p><code>&lt;b&gt;</code> <a href="https://a.b">https://a.b</a></p></div>', "<div>a\n\n<code>&#60;b&#62;</code> <https://a.b>\n\n</div>"];
        yield 'code block' => ['<details><p>a</p><pre>&lt;b&gt;</pre><p><b>c</b></p></details>', "<details>a\n\n<pre>&#60;b&#62;</pre>\n\n**c**\n\n</details>"];
        yield 'language of a code block' => ['<div><pre><code class="a language-c++">&lt;b&gt;</code></pre></div>', "<div>\n\n<pre><code class=\"language-c++\">&#60;b&#62;</code></pre>\n\n</div>"];
        yield 'language of a code block on lines of its own' => ["<div><pre>\n<code class=\"language-php\">a</code>\n</pre></div>", "<div>\n\n<pre><code class=\"language-php\">a&#10;</code></pre>\n\n</div>"];
        yield 'custom element with blocks in it' => ['<x-y><p>a</p><p><code>&lt;b&gt;</code></p></x-y>', "<x-y>a\n\n<code>&#60;b&#62;</code>\n\n</x-y>"];
        yield 'code block in an inline tag' => ['<ins><pre>&lt;b&gt;</pre></ins>', "<ins>\n\n<pre>&#60;b&#62;</pre>\n\n</ins>"];
        yield 'inline tag which hides Markdown' => ['<p>a <video><code>&lt;b&gt;</code></video></p>', 'a <video><code>&#60;b&#62;</code></video>'];
        yield 'after the block' => ['<div><p>a</p></div><p>b</p><p><code>&lt;c&gt;</code></p>', "<div>a\n\n</div>\n\nb\n\n`<c>`"];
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

    public function testContentsOfTagsWithoutAnyDoNotEndRawHtml(): void
    {
        $document = new \DOMDocument();
        @$document->loadHTML('<x:br></x:br>');
        if ($document->getElementsByTagName('br')->length === 0) {
            $this->markTestSkipped('Only some older versions of libxml leave out the prefix');
        }

        $code    = '<code>&lt;img src=x onerror=alert(1)&gt;</code>';
        $encoded = '<code>&#60;img src&#61;x onerror&#61;alert&#40;1&#41;&#62;</code>';

        $this->assertHtmlGivesMarkdown('<div><x:br><p>a</p></x:br>' . $code . '</div>', "<div>  \n" . $encoded . '</div>');
        $this->assertHtmlGivesMarkdown('<div><x:img src="u"><p>a</p></x:img>' . $code . '</div>', '<div>![](u)' . $encoded . '</div>');
        $this->assertHtmlGivesMarkdown('<div><x:br><x:br><ul><li>a</li></ul></x:br></x:br>' . $code . '</div>', "<div>  \n" . $encoded . '</div>');
        $this->assertHtmlGivesMarkdown('<p>a<x:br><div>b</div></x:br><code>c</code></p>', "a  \n`c`");
    }

    public function testInvisibleCharactersDoNotLeaveEmphasisTagsAlone(): void
    {
        $this->assertHtmlGivesMarkdown('<p><b>&#xFEFF;<br><code>c</code></b>x</p>', "\u{FEFF}  \n<b>`c`</b>x");
        $this->assertHtmlGivesMarkdown('<p><i>&#xFEFF;<br><br><code>c</code></i>x</p>', "\u{FEFF}<i><br><br>`c`</i>x");
        $this->assertHtmlGivesMarkdown('<p><b>a&#xFEFF;<br><code>c</code></b>x</p>', "<b>a\u{FEFF}  \n`c`</b>x");
        $this->assertHtmlGivesMarkdown('<p>a<i>&#xFEFF;</i>b</p>', "a\u{FEFF}b", ['italic_style' => '_']);
        $this->assertHtmlGivesMarkdown('<p><b>&#xFEFF;a</b></p>', "**\u{FEFF}a**");
    }

    public function testCodeWithLineSeparatorsIsNotTakenForAFence(): void
    {
        foreach (["\u{2028}", "\u{2029}"] as $separator) {
            $this->assertHtmlGivesMarkdown('<p><code>a' . $separator . '`x``</code></p>', '<code>a' . $separator . '&#96;x&#96;&#96;</code>');
            $this->assertHtmlGivesMarkdown('<p><code>a' . $separator . '`x</code></p>', '``a' . $separator . '`x``');
        }

        // Older versions of libxml output this one as an entity
        $this->assertStringNotContainsString('```', (new HtmlConverter())->convert("<p><code>a\u{85}`x``</code></p>"));

        $this->assertHtmlGivesMarkdown('<p><code>a`x``</code></p>', '``` a`x`` ```');
    }

    public function testTextOnlyTagsAreLeftOutWhenTheirContentsCouldBeParsed(): void
    {
        $contents = [
            '<img src=x onerror=alert(1)>',
            "\n<!--\na\n",
            "a\n<?b",
            "\n<![CDATA[\n",
            "a\n```\n",
            "\r~~~",
            "\n\n1. > ```\n",
            "\n-|-\n",
            "\n* | :-: |\r\n",
        ];

        foreach (['script', 'style', 'xmp'] as $tag) {
            foreach ($contents as $content) {
                // Older versions of libxml parse the contents of <xmp> like any other
                if ($tag !== 'xmp' || \LIBXML_VERSION >= 21400) {
                    $this->assertHtmlGivesMarkdown('<p>a <' . $tag . ' id="b">' . $content . '</' . $tag . '></p>', 'a');
                }
            }
        }

        foreach (['iframe', 'noembed', 'noframes', 'textarea', 'title', 'xmp'] as $tag) {
            $markdown = (new HtmlConverter())->convert('<p>a <' . $tag . '><svg onload=alert(1)></svg></' . $tag . '></p>');
            $this->assertStringNotContainsString('<svg', $markdown);
        }
    }

    public function testOtherContentsOfTextOnlyTagsAreKeptAsTheyAre(): void
    {
        $contents = [
            '',
            "a > b ~ c {}\n\n@media (1px<=width) and (width< 9px) {}",
            "a = b < c && d << 2;\n\ne = `f```;\n  g--;",
            '{"a": "b | c -|- ```", "d": 1}',
        ];

        foreach (['script', 'style'] as $tag) {
            foreach ($contents as $content) {
                $html = '<' . $tag . ' id="b">' . $content . '</' . $tag . '>';
                $this->assertHtmlGivesMarkdown('<p>a ' . $html . '</p>', 'a ' . $html);
            }
        }

        $this->assertHtmlGivesMarkdown('<p>a <script src="b"></script></p>', 'a <script src="b"></script>');
        $this->assertHtmlGivesMarkdown("<p>a <script>[\n1,\n-2\n]</script></p>", "a <script>[\n1,\n-2\n]</script>");
    }

    public function testTextOnlyTagsWhichAreLeftOutKeepBlocksApart(): void
    {
        $this->assertHtmlGivesMarkdown('a<style><b></style><p>c</p>', "a\n\nc");
        $this->assertHtmlGivesMarkdown('a<script><b></script><h2>c</h2>', "a\n\nc\n-");
    }

    public function testCarriageReturnsInRawHtmlDoNotEndListItems(): void
    {
        foreach (["\r", "\r\n"] as $newLine) {
            $this->assertHtmlGivesMarkdown('<ul><li><style>' . $newLine . '</style></li><li><code>&lt;b&gt;</code></li></ul>', "- <style>\n    </style>\n- `<b>`");
        }
    }

    public function testContentsOfTextOnlyTagsDoNotBreakUpCodeOrComments(): void
    {
        $markdown = (new HtmlConverter())->convert('<ul><li><p>a<style>`</style></p></li><code>&lt;b&gt;</code></ul>');
        $this->assertStringContainsString('<style>`</style>', $markdown);
        $this->assertStringContainsString('<code>&#60;b&#62;</code>', $markdown);

        foreach (['`', '\\\\'] as $contents) {
            $this->assertHtmlGivesMarkdown('<p>a <style>' . $contents . '</style><!--c--></p>', 'a <!--c-->', ['preserve_comments' => true]);
            $this->assertHtmlGivesMarkdown('<p>a <style>' . $contents . '</style><!--c--></p>', 'a <style>' . $contents . '</style>');
        }
    }

    public function testTextOnlyTagsAreLeftOutWhenTheirClosingTagWouldBeEscaped(): void
    {
        foreach (['script', 'style'] as $tag) {
            foreach (['\\', '\\\\\\', 'b\\', "b\n\\", '\\ \\'] as $contents) {
                $this->assertHtmlGivesMarkdown('<p>a <' . $tag . '>' . $contents . '</' . $tag . '> c</p>', 'a  c');
            }

            foreach (['\\\\', 'b\\\\\\\\', '\\b', '\\ ', "\\\n", "\\\t"] as $contents) {
                $html = 'a <' . $tag . '>' . $contents . '</' . $tag . '> c';
                $this->assertHtmlGivesMarkdown('<p>' . $html . '</p>', $html);
            }
        }

        // The contents of this one are escaped as text
        $this->assertHtmlGivesMarkdown('<p>a <textarea>\\</textarea> c</p>', 'a <textarea>\\\\</textarea> c');
    }

    public function testUnderscoresInUrlsAndEmailAddresses(): void
    {
        $this->assertHtmlGivesMarkdown('<p>https://example.com/report_final_v2.pdf</p>', 'https://example.com/report_final_v2.pdf');
        $this->assertHtmlGivesMarkdown('<p>See (www.example.com/a__b?c_d=1&amp;e_f=2).</p>', 'See (www.example.com/a__b?c_d=1&amp;e_f=2).');
        $this->assertHtmlGivesMarkdown('<p>HTTP://example.com/é_ü</p>', 'HTTP://example.com/é_ü');
        $this->assertHtmlGivesMarkdown('<p>ftp://example.com/a_b</p>', 'ftp://example.com/a_b');
        $this->assertHtmlGivesMarkdown('<p>john_doe@example.com or a_b@my_host.example.com</p>', 'john_doe@example.com or a_b@my_host.example.com');
        $this->assertHtmlGivesMarkdown('<p>john_doe-@example.com or a_b+@example.com</p>', 'john_doe-@example.com or a_b+@example.com');
        $this->assertHtmlGivesMarkdown('<p>https://example.com/a_b</p>', 'https://example.com/a_b', ['strip_tags' => true, 'italic_style' => '_', 'bold_style' => '__']);
        $this->assertHtmlGivesMarkdown('<p><i>https://example.com/a_b</i></p>', '_https://example.com/a_b_', ['italic_style' => '_']);

        // These could still make emphasis
        $this->assertHtmlGivesMarkdown('<p>https://example.com/_a_b_/c_</p>', 'https://example.com/\_a_b\_/c\_');
        $this->assertHtmlGivesMarkdown('<p>https://example.com/__a__</p>', 'https://example.com/\_\_a\_\_');
        $this->assertHtmlGivesMarkdown('<p>https://example.com/a_<u>b</u></p>', 'https://example.com/a\_<u>b</u>');
        $this->assertHtmlGivesMarkdown('<p>_john_doe@example.com_</p>', '\_john_doe@example.com\_');
        $this->assertHtmlGivesMarkdown('<p>https://example.com/a*b_c|d[e]\\</p>', 'https://example.com/a\*b_c\|d\[e\]\\\\');

        // Not URLs or email addresses
        $this->assertHtmlGivesMarkdown('<p>a_b https://example.com/ c_d e_f@g h_i@</p>', 'a\_b https://example.com/ c\_d e\_f@g h\_i@');
        $this->assertHtmlGivesMarkdown('<p><a href="/a">https://example.com/a_b</a></p>', '[https://example.com/a\_b](/a)');
        $this->assertHtmlGivesMarkdown('<p><a href="https://example.com/a_b">https://example.com/a_b</a></p>', '<https://example.com/a_b>');

        // Some parsers would start emphasis there, which code could then end
        $this->assertHtmlGivesMarkdown('<p>https://example.com/a_b <code>_</code></p>', 'https://example.com/a_b <code>&#95;</code>');
        $this->assertHtmlGivesMarkdown('<p>a_b@example.com <code>_</code></p>', 'a_b@example.com <code>&#95;</code>');
        $this->assertHtmlGivesMarkdown('<p>https://example.com/a_b <code>c</code></p>', 'https://example.com/a_b `c`');
    }

    public function testCodeAfterUrlIsNotPartOfIt(): void
    {
        $this->assertHtmlGivesMarkdown('<p>https://a.b/<code>&lt;b&gt;</code></p>', 'https://a.b/<code>&#60;b&#62;</code>');
        $this->assertHtmlGivesMarkdown('<p>(WWW.a.b/c?<b><code>e</code></b></p>', '(WWW.a.b/c?**<code>e</code>**');
        $this->assertHtmlGivesMarkdown('<p><b>http://a.b</b><a href="u"><code>c</code></a></p>', '**http://a.b**[<code>c</code>](u)');
        $this->assertHtmlGivesMarkdown('<p>https<b></b>:<b></b>//a.b/<code>c d</code><code>e</code></p>', 'https://a.b/<code>c d</code>`e`');

        $this->assertHtmlGivesMarkdown('<p>https://a.b/<a href="u"><ul></ul><code>c</code></a></p>', 'https://a.b/[<code>c</code>](u)');
        $this->assertHtmlGivesMarkdown('<p>https://a.b/<a href="u"><my_tag><h3></h3>--</my_tag><code>c</code></a></p>', 'https://a.b/[--<code>c</code>](u)');
        $this->assertHtmlGivesMarkdown('<p>https://a.b/<a href="u">c</a><code>d</code></p>', 'https://a.b/[c](u)<code>d</code>');

        $this->assertHtmlGivesMarkdown('<p>https://a.b/ <code>c</code></p>', 'https://a.b/ `c`');
        $this->assertHtmlGivesMarkdown('<p>https://a.b/<br><code>c</code></p>', "https://a.b/  \n`c`");
        $this->assertHtmlGivesMarkdown('<p><a href="https://a.b/">c</a>::<code>d</code></p>', '[c](https://a.b/)::`d`');
        $this->assertHtmlGivesMarkdown('<p>https://a.b/<span>c</span><code>d</code></p>', 'https://a.b/<span>c</span><code>d</code>');
        $this->assertHtmlGivesMarkdown('<p>https://a.b/<a href="u"><span>c</span></a><code>d</code></p>', 'https://a.b/[<span>c</span>](u)<code>d</code>');
        $this->assertHtmlGivesMarkdown('<p>https://a.b/</p><p><code>c</code></p>', "https://a.b/\n\n`c`");
        $this->assertHtmlGivesMarkdown('<p><a href="https://a.b/">https://a.b/</a><code>c</code></p>', '<https://a.b/><code>c</code>');
        $this->assertHtmlGivesMarkdown('<p>https://a.b/<a href="https://c.d/">e f</a><code>g</code></p>', 'https://a.b/[e f](https://c.d/)<code>g</code>');

        $this->assertHtmlGivesMarkdown('<p>x@a.b<code>c</code></p>', 'x@a.b`c`');
        $this->assertHtmlGivesMarkdown('<p>x<code>y@a.b &lt;b&gt;</code></p>', 'x<code>y&#64;a&#46;b &#60;b&#62;</code>');
        $this->assertHtmlGivesMarkdown('<p>x<code>a</code>"<code>y@a.b</code></p>', 'x`a`"<code>y&#64;a&#46;b</code>');
        $this->assertHtmlGivesMarkdown('<li>https://a.b/<p> --<code>c</code></p></li>', '1. https://a.b/ \\--`c`');
        $this->assertHtmlGivesMarkdown('<p>x <code>y@a.b</code> (<code>y@a.b</code>) <b><code>y@a.b</code></b></p>', 'x `y@a.b` (`y@a.b`) **`y@a.b`**');
        $this->assertHtmlGivesMarkdown('<ul><li>https://a.b/<ul><li><code>c</code></li></ul></li></ul>', "- https://a.b/\n    - `c`");
    }

    public function testCodeWithALongRunOfBackticksIsKeptAsHtml(): void
    {
        $this->assertHtmlGivesMarkdown('<code>a' . \str_repeat('`', 31) . 'b</code>', '`a' . \str_repeat('`', 31) . 'b`');
        foreach ([32, 1001, 2002] as $length) {
            $this->assertHtmlGivesMarkdown('<code>` ' . \str_repeat('`', $length) . '&lt;b&gt;</code>', '<code>&#96; ' . \str_repeat('&#96;', $length) . '&#60;b&#62;</code>');
        }
    }

    public function testValidUtf8IsKeptWhateverIsDeclared(): void
    {
        foreach (['us-ascii', 'iso-8859-1', 'windows-1252', 'utf-16le', 'ibm037', 'unknown'] as $charset) {
            $this->assertHtmlGivesMarkdown('<html><head><meta http-equiv="Content-Type" content="text/html; charset=' . $charset . '"></head><body><p>It’s</p><p>ok</p></body></html>', "It’s\n\nok", ['strip_tags' => true]);
        }
    }

    public function testDocumentDoesNotStartWithFrontMatter(): void
    {
        $code = "<pre><code>a\n---\n&lt;b&gt;</code></pre>";
        $this->assertHtmlGivesMarkdown('<hr>' . $code, "***\n\n```\na\n---\n<b>\n```");
        $this->assertHtmlGivesMarkdown('<h6></h6><hr><p>a: b</p><hr>', "***\n\na: b\n\n---");
        $this->assertHtmlGivesMarkdown('<div>---</div>' . $code, "\\---\n\n```\na\n---\n<b>\n```", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<hr><p>Å---</p>', "***\n\nÅ---");
        $this->assertHtmlGivesMarkdown('<p>&#65279;---</p>' . $code, "\u{FEFF}***\n\n```\na\n---\n<b>\n```");
        $this->assertHtmlGivesMarkdown('<hr><p>a</p>', "---\n\na");
        $this->assertHtmlGivesMarkdown('<hr><p>é---</p>', "---\n\né---");
        $this->assertHtmlGivesMarkdown('<p>a</p><hr><p>b</p><hr>', "a\n\n---\n\nb\n\n---");
    }

    public function testCommentsHaveNoTagsOrLinksInThem(): void
    {
        $options = ['preserve_comments' => true];
        $this->assertHtmlGivesMarkdown('<p><code>&lt;!--</code> a<!-- <b onclick="c"> --></p>', '`<!--` a<!-- &lt;b onclick="c"> -->', $options);
        $this->assertHtmlGivesMarkdown('<p>a<!-- ![b](c) --></p>', 'a<!-- !&#91;b&#93;(c) -->', $options);
        $this->assertHtmlGivesMarkdown('<p>a<!-- [`] --></p>', 'a<!-- &#91;&#96;&#93; -->', $options);
        $this->assertHtmlGivesMarkdown('<p><a href="u">a<!--](b)--></a></p>', '[a<!--&#93;(b)-->](u)', $options);
        $this->assertHtmlGivesMarkdown('<p><a href="u">a<!--]: b--></a></p>', '[a<!--&#93;: b-->](u)', $options);
        $this->assertHtmlGivesMarkdown('<p><a href="u">a<!--![-->b</a></p>', '[a<!--!&#91;-->b](u)', $options);
        $this->assertHtmlGivesMarkdown('<p><!--![--> <a href="u">a<!--]--></a></p>', '<!--!&#91;--> [a<!--&#93;-->](u)', $options);
        $this->assertHtmlGivesMarkdown('<p>a<!-- wp:a {"b":[1]} --></p>', 'a<!-- wp:a {"b":[1]} -->', $options);
    }

    public function testTextAfterALinkIsNotALinkDefinition(): void
    {
        // Some parsers would leave out the whole line
        $this->assertHtmlGivesMarkdown('<p><a href="u">[1]:<code>`</code></a></p>', '[\[1\]&#58;<code>&#96;</code>](u)');
        $this->assertHtmlGivesMarkdown('<p><a href="u">a</a> b[0]: <a href="v"><code>`</code></a></p>', '[a](u) b\[0\]&#58; [<code>&#96;</code>](v)');
        $this->assertHtmlGivesMarkdown('<p><a href="u">a</a> b[0]: c</p>', '[a](u) b\[0\]&#58; c');
        $this->assertHtmlGivesMarkdown('<p><a href="u">a</a> <code>b[0]: c</code></p>', '[a](u) <code>b&#91;0&#93;&#58; c</code>');
        $this->assertHtmlGivesMarkdown('<p><a href="u">a</a> <span>[0]</span><span>: b</span></p>', '[a](u) \[0\]&#58; b', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<p> <a href="u">a</a> [0] : b</p>', ' [a](u) \[0\] &#58; b');
        // Older versions of libxml leave out the space after the line break
        $this->assertStringEndsWith('[b](u) c\[0\]&#58; d', (new HtmlConverter())->convert("<p>a<br>\n  <a href=\"u\">b</a> c[0]: d</p>"));

        $environment = Environment::createDefaultEnvironment();
        $environment->addConverter(new class extends LinkConverter {
        });
        $this->assertSame('[a](u) b\[0\]&#58; c', (new HtmlConverter($environment))->convert('<p><a href="u">a</a> b[0]: c</p>'));

        $this->assertHtmlGivesMarkdown('<p>a <a href="u">b</a> c[0]: d <code>e[0]: f</code></p>', 'a [b](u) c\[0\]: d `e[0]: f`');
        $this->assertHtmlGivesMarkdown('<p><a href="u">a</a> b</p><p>c[0]: d</p>', "[a](u) b\n\nc\\[0\\]: d");
        $this->assertHtmlGivesMarkdown('<p><a href="u">a</a> <code>[b]</code></p>', '[a](u) `[b]`');
    }

    public function testCodeInALinkIsNotALinkDefinition(): void
    {
        $this->assertHtmlGivesMarkdown('<a href="u"><code>]: b</code></a>', '[<code>&#93;&#58; b</code>](u)');
        $this->assertHtmlGivesMarkdown('<a href="u"><code>] :</code></a> <code>]: b</code>', '[<code>&#93; &#58;</code>](u) <code>&#93;&#58; b</code>');
        $this->assertHtmlGivesMarkdown('<a href="u"><code>a[0] : b</code></a>', '[<code>a&#91;0&#93; &#58; b</code>](u)');
        $this->assertHtmlGivesMarkdown('<p><a href="u">a</a> <code>b[0] : c</code></p>', '[a](u) <code>b&#91;0&#93; &#58; c</code>');
        $this->assertHtmlGivesMarkdown('<a href="u"><code>a[0]&#9;: b</code></a>', "[<code>a&#91;0&#93;\t&#58; b</code>](u)");
        $this->assertHtmlGivesMarkdown('<a href="u"><code>a[0] b: c</code></a>', '[`a[0] b: c`](u)');
    }

    public function testDeclaredEncodingsWhichBrowsersDoNotSupportAreIgnored(): void
    {
        $converter = new HtmlConverter(['strip_tags' => true]);
        foreach (['utf-7', '&#117;tf-7', 'UTF7', 'unicode-1-1-utf-7', 'utf-16le', 'unknown'] as $charset) {
            $this->assertSame('+ADw-b+AD4-x', $converter->convert('<meta charset="' . $charset . '"><p>+ADw-b+AD4-x</p>'));
        }

        // This would be `<b>` in an EBCDIC encoding
        $this->assertStringNotContainsString('<', $converter->convert("<meta charset=\"cp037\"><p>\x4C\x82\x6E</p>"));
        $this->assertStringEndsWith('+ADw-b', $converter->convert("<meta charset=\"utf-7\"><p>\xFF+ADw-b</p>"));

        // These versions always ignore any declaration
        if (\LIBXML_VERSION >= 21300) {
            return;
        }

        $this->assertSame("\u{65E5}\u{672C}", $converter->convert("<meta charset=\"Shift_JIS\"><p>\x93\xFA\x96\x7B</p>"));
        $this->assertSame("\u{3053}", $converter->convert("<meta charset=\"iso-2022-jp\"><p>\x1B\$B\$3\x1B(B</p>"));
    }

    public function testInvalidBytesInDeclaredEncodingDoNotBecomeTags(): void
    {
        foreach ([true, false] as $suppressErrors) {
            $previousState = \libxml_use_internal_errors(true);
            try {
                $converter = new HtmlConverter(['suppress_errors' => $suppressErrors]);
                $this->assertStringNotContainsString('](', $converter->convert("<meta charset=\"iso-2022-jp\"><p><\x1B(B\x1B(Ba href=javascript:a>x</a></p>"));
                $this->assertStringNotContainsString('](', $converter->convert("<meta charset=\"iso-2022-jp\"><p>a</p><!--\x1B\$B\$3\x1B(B<a href=b>c</a>--><p>\x1B(I</p>"));

                // Only some versions of libxml support these
                foreach (['x-sjis', 'windows-949', 'korean', 'csbig5', 'x-gbk', 'gb2312'] as $charset) {
                    $markdown = $converter->convert('<meta charset="' . $charset . "\"><p>a \xB0\xA1 <u title='\xA2<svg onload=b>'>c</u> <\xFFsvg onload=b></p>");
                    $this->assertStringNotContainsString('<svg', $markdown);
                    $this->assertStringContainsString('>c</u>', $markdown);
                }
            } finally {
                \libxml_clear_errors();
                \libxml_use_internal_errors($previousState);
            }
        }
    }

    public function testImageTextIsNotTakenForAFootnote(): void
    {
        $this->assertHtmlGivesMarkdown('<img src="a" alt="^b">', '![&#94;b](a)');
    }

    public function testLinkDefinitionsSplitAcrossTextOnlyTagsAreLeftOut(): void
    {
        $this->assertHtmlGivesMarkdown("<p>a <style>\n\n[x</style><style>]: javascript:b\n\n[x</style><style>] c</style></p>", "a <style>\n\n[x</style><style>] c</style>");
        $this->assertHtmlGivesMarkdown('<p>a <style>\[b\]]: c</style></p>', 'a');
        $this->assertHtmlGivesMarkdown("<p>a <style>\n\n[x</style><style>\\\\]: javascript:b\n\n[x</style></p>", "a <style>\n\n[x</style>");
        $this->assertHtmlGivesMarkdown("<p>a <style>\n\nb\n: [x]: javascript:c</style></p>", 'a');
        $this->assertHtmlGivesMarkdown('<p>a <style>b[c]:hover{}</style></p>', 'a <style>b[c]:hover{}</style>');
    }

    public function testTextOnlyTagsWithMarkdownLinksAreLeftOut(): void
    {
        foreach (['[x](javascript:a)', '/* ![x](a.gif) */', '[x]: b', "a\n\n[x]:https://a.b/", "a\n\n[x]:&#106;avascript:a", "a\n\n[x]:java&#115;cript:a", "a\n\n> [x]:\n> javascript:a", "a\n\n[x\\]]:javascript\\:a", "a\n\n[x\ny]: b"] as $text) {
            $this->assertHtmlGivesMarkdown('<p>a <style>' . $text . '</style> b</p>', 'a  b');
        }

        foreach (["[a]:hover::before{content:\"\\201C\"}\n[a='b']:not(:disabled),\n[a]::after{}", 'a[0][1]?b[c]:d', "x={\n[a]:b}"] as $text) {
            $this->assertHtmlGivesMarkdown('<p>a <script>' . $text . '</script> b</p>', 'a <script>' . $text . '</script> b');
        }
    }

    public function testBlankCodeIsKeptAsHtml(): void
    {
        $this->assertHtmlGivesMarkdown('<p><code> </code> <code>&lt;b&gt;</code></p>', '<code> </code> `<b>`');
        $this->assertHtmlGivesMarkdown("<p><code> \t</code>a</p>", "<code> \t</code>a", ['strip_tags' => true]);
    }

    public function testEmphasisDelimitersInCodeAreEncoded(): void
    {
        $this->assertHtmlGivesMarkdown('<p><b><code>a*&lt;b&gt;</code></b></p>', '**<code>a&#42;&#60;b&#62;</code>**');
        $this->assertHtmlGivesMarkdown('<p><i>a <a href="u"><code>*</code></a> <code>&lt;b&gt;</code></i> <code>*</code></p>', '*a [<code>&#42;</code>](u) `<b>`* <code>&#42;</code>');
        $this->assertHtmlGivesMarkdown('<p><strong><code>a_b</code> <code>*</code></strong></p>', '__<code>a&#95;b</code> `*`__', ['bold_style' => '__', 'italic_style' => '_']);
        $this->assertHtmlGivesMarkdown('<p><em><code>a_b</code></em></p>', '*`a_b`*');
        $this->assertHtmlGivesMarkdown('<p>~~a <code>b~~</code> <code>~</code></p>', '~~a <code>b&#126;&#126;</code> <code>&#126;</code>');
    }

    public function testCodeIsKeptApartFromEarlierDelimiters(): void
    {
        // Some parsers end these in the middle of the code
        $this->assertHtmlGivesMarkdown('<p>a ~<code>&lt;b&gt;</code></p>', 'a ~<code>&#60;b&#62;</code>');
        $this->assertHtmlGivesMarkdown('<p>~a <code>~&lt;b&gt;</code></p>', '~a <code>&#126;&#60;b&#62;</code>');
        $this->assertHtmlGivesMarkdown('<p>\\~a <code>~</code></p>', '\\\\~a <code>&#126;</code>');
        $this->assertHtmlGivesMarkdown('<p><code>a`</code> <em>b</em> <code>*&lt;b&gt;</code></p>', '`` a` `` *b* <code>&#42;&#60;b&#62;</code>');
        $this->assertHtmlGivesMarkdown('<p><em>b</em> <code>_</code></p>', '_b_ <code>&#95;</code>', ['italic_style' => '_']);
        $this->assertHtmlGivesMarkdown('<p><a href="_a"><code>`</code></a> <code>_</code></p>', '[<code>&#96;</code>](_a) <code>&#95;</code>');
        $this->assertHtmlGivesMarkdown('<p><a href="_a"><code>]</code></a> <code>_</code></p>', '[<code>&#93;</code>](_a) <code>&#95;</code>');
        $this->assertHtmlGivesMarkdown('<p>~.<img src="https://a.b/c~" alt="~"><code>d</code></p>', '~.![~](https://a.b/c~)<code>d</code>');
        $this->assertHtmlGivesMarkdown('<p><a href="_a">b<br>c</a> <code>_</code></p>', "[b  \nc](_a) <code>&#95;</code>");
        $this->assertHtmlGivesMarkdown('<ol><li></li><li>~a</li><li><code>~</code></li></ol>', "1. \n2. ~a\n3. <code>&#126;</code>");
        $this->assertHtmlGivesMarkdown('<ul><li>~a<ul><li><code>~</code></li><li></li></ul></li></ul>', "- ~a\n    - <code>&#126;</code>\n    -");
        $this->assertStringContainsString('<code>&#126;</code>', (new HtmlConverter())->convert('<ul><li><p>~a</p><p><code>~</code></p><h1>b</h1></li></ul>'));
        $this->assertHtmlGivesMarkdown('<p>https://a.b/_<u>c</u> <code>_</code></p>', 'https://a.b/\_<u>c</u> <code>&#95;</code>');
        $this->assertHtmlGivesMarkdown('<p>https:<!-- -->//a.b/*<u>c</u> <code>*</code></p>', 'https://a.b/\*<u>c</u> <code>&#42;</code>');
        $this->assertHtmlGivesMarkdown('<p><a href="_a">b <span><a href="u">c</a></span></a> <code>_</code></p>', '[b <span>[c](u)</span>](_a) <code>&#95;</code>');
        $this->assertHtmlGivesMarkdown('<p>https://a.b/<a href="_a">b c</a> <code>_</code></p>', 'https://a.b/[b c](_a) <code>&#95;</code>');
        $this->assertHtmlGivesMarkdown('<div><p>~a</p><section><code>~</code></section></div>', "~a\n\n<code>&#126;</code>", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<p>a <script>~b</script><code>~&lt;b&gt;</code></p>', 'a ~b<code>&#126;&#60;b&#62;</code>', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<p>a <style>~b</style><code>~&lt;b&gt;</code></p>', 'a ~b<code>&#126;&#60;b&#62;</code>', ['strip_tags' => true]);
    }

    public function testCodeIsKeptApartFromABacktickInAScript(): void
    {
        // Some parsers take in the rest of a list which starts with an empty item
        $this->assertHtmlGivesMarkdown('<ol><li></li><li><script>`</script></li><li><code>&lt;b&gt;</code></li></ol>', "1. \n2. <script>`</script>\n3. <code>&#60;b&#62;</code>");
        $this->assertHtmlGivesMarkdown('<ul><li></li><li><style>`</style></li><li>a</li><li><code>b</code></li></ul>', "- \n- <style>`</style>\n- a\n- <code>b</code>");

        $this->assertHtmlGivesMarkdown('<ul><li>a</li><li><style>`</style></li><li><code>b</code></li></ul>', "- a\n- <style>`</style>\n- `b`");
        $this->assertHtmlGivesMarkdown('<ul><li></li><li><style>`</style></li></ul><p><code>b</code></p>', "- \n- <style>`</style>\n\n`b`");
    }

    public function testCodeDoesNotEndTheTextOfALink(): void
    {
        $this->assertHtmlGivesMarkdown('<a href="u"><code>`](&lt;b&gt;</code></a>', '[<code>&#96;&#93;&#40;&#60;b&#62;</code>](u)');
        $this->assertHtmlGivesMarkdown('<a href="u"><code>a</code></a> <code>](</code>', '[`a`](u) `](`');
        $this->assertHtmlGivesMarkdown('<a href="u"><code>`</code></a> <code>](</code>', '[<code>&#96;</code>](u) <code>&#93;&#40;</code>');
    }

    public function testTextInALinkIsNotAnotherLink(): void
    {
        // Some parsers ignore these backslashes
        $this->assertHtmlGivesMarkdown('<a href="u">[a](javascript:b)</a>', '[&#91;a&#93;(javascript:b)](u)');
        $this->assertHtmlGivesMarkdown('<a href="u">[a]<b></b>(javascript:b)</a>', '[&#91;a&#93;(javascript:b)](u)');
        $this->assertHtmlGivesMarkdown('<a href="u">![](<code>)&lt;b&gt;</code></a>', '[!&#91;&#93;(`)<b>`](u)');
        $this->assertHtmlGivesMarkdown('<a href="u"><u>!</u>[a</a>', '[!&#91;a](u)', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<p><a href="u"><code>`</code></a> [a](b) <a href="u"><code>`</code></a></p>', '[<code>&#96;</code>](u) &#91;a&#93;(b) [<code>&#96;</code>](u)');
        $this->assertHtmlGivesMarkdown('<p><a href="u">a~</a> [a](b)</p>', '[a~](u) &#91;a&#93;(b)');
        $this->assertHtmlGivesMarkdown('<p><a href="u"><i>\<a href="_a">b</a><code>_</code></i></a></p>', '[*\\\\[b](_a)<code>&#95;</code>*](u)');

        $this->assertHtmlGivesMarkdown('<p><a href="u">[1]</a><a href="v">[<i>2]</i></a></p><p>[a](b)</p>', "[\\[1\\]](u)[&#91;*2&#93;*](v)\n\n\\[a\\](b)");
        $this->assertHtmlGivesMarkdown('<a href="https://a.b/[c](d)">https://a.b/[c](d)</a>', '<https://a.b/%5Bc%5D(d)>');
    }

    public function testBracketsInALinkArePaired(): void
    {
        // Some parsers pair up brackets to find the end of a link, even those with a backslash before them
        $this->assertHtmlGivesMarkdown('<p><a href="u">*http://a.b/[a](javascript:b)</a></p>', '[\*http://a.b/&#91;a&#93;(javascript:b)](u)');
        $this->assertHtmlGivesMarkdown('<p><a href="u"><code>_&lt;b&gt;`</code>[a](javascript:b)</a></p>', '[<code>&#95;&#60;b&#62;&#96;</code>&#91;a&#93;(javascript:b)](u)');
        $this->assertHtmlGivesMarkdown('<a href="u">![1]</a>', '[!&#91;1&#93;](u)');
        $this->assertHtmlGivesMarkdown('<a href="u">[<b>1</b>]</a>', '[&#91;**1**&#93;](u)');
        $this->assertHtmlGivesMarkdown('<a href="u">]a[</a>', '[&#93;a&#91;](u)');
        $this->assertHtmlGivesMarkdown('<a href="u">]<code>[a</code></a>', '[&#93;<code>&#91;a</code>](u)');
        $this->assertHtmlGivesMarkdown('<a href="u"><code>a`</code> <code>*`</code></a>', '[<code>a&#96;</code> <code>&#42;&#96;</code>](u)');

        // Otherwise the whole paragraph could be a link definition
        $this->assertHtmlGivesMarkdown('<p><a href="u">a]</a><code>b[0]: c</code></p>', '[a&#93;](u)<code>b&#91;0&#93;&#58; c</code>');
        $this->assertHtmlGivesMarkdown('<p><a href="u">a[</a><code>]: b</code></p>', '[a&#91;](u)<code>&#93;&#58; b</code>');

        $this->assertHtmlGivesMarkdown('<a href="u">[1]</a>', '[\[1\]](u)');
        $this->assertHtmlGivesMarkdown('<a href="u">[PDF] Report [a [b]]</a>', '[\[PDF\] Report \[a \[b\]\]](u)');
        $this->assertHtmlGivesMarkdown('<a href="u"><code>a[0]</code></a>', '[`a[0]`](u)');
        $this->assertHtmlGivesMarkdown('<a href="u"><b>[PDF]</b> Report</a>', '[**\[PDF\]** Report](u)');
        $this->assertHtmlGivesMarkdown('<a href="u"><b>[a]</b> (b)</a>', '[**&#91;a&#93;** (b)](u)');
        $this->assertHtmlGivesMarkdown('<a href="u"><span>[a]</span>(b)</a>', '[&#91;a&#93;(b)](u)', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<p>a ] <a href="u">b</a> <code>[`</code></p>', 'a \] [b](u) `` [` ``');
    }

    public function testCodeAndTextInALinkInsideOfNestedEmphasis(): void
    {
        $this->assertHtmlGivesMarkdown('<p><i>a <i>b</i></i> <code>*&lt;b&gt;</code></p>', '*a b* <code>&#42;&#60;b&#62;</code>');
        $this->assertHtmlGivesMarkdown('<p><b><b>~</b><b><code>&lt;b&gt;</code></b></b></p>', '**&#126;`<b>`**');
        $this->assertHtmlGivesMarkdown('<a href="u"><b>x]<b>(javascript:b)</b></b></a>', '[**x&#93;(javascript:b)**](u)');
        $this->assertHtmlGivesMarkdown('<a href="u"><i>!<i>[a</i></i></a>', '[*!&#91;a*](u)');
        $this->assertHtmlGivesMarkdown('<a href="u"><b>a<b><code>](&lt;b&gt;</code></b></b></a>', '[**a<code>&#93;&#40;&#60;b&#62;</code>**](u)');
    }

    public function testCodeWithoutEarlierDelimitersIsStillMarkdown(): void
    {
        $this->assertHtmlGivesMarkdown('<p><code>~/.a</code> <code>~/.b</code> ~c</p>', '`~/.a` `~/.b` ~c');
        $this->assertHtmlGivesMarkdown('<p>~a <b>b</b></p><p><code>~*</code></p>', "~a **b**\n\n`~*`");
        $this->assertHtmlGivesMarkdown('<ul><li><b>a</b>: <code>b</code></li><li><code>*</code></li></ul>', "- **a**: `b`\n- `*`");
        $this->assertHtmlGivesMarkdown('<ol><li></li></ol><p>~a</p><ul><li>b</li><li><code>~</code></li></ul>', "1. \n\n~a\n\n- b\n- `~`");
        $this->assertHtmlGivesMarkdown('<p>a_b https://a.b/ <code>_</code></p>', 'a\_b https://a.b/ `_`');
        $this->assertHtmlGivesMarkdown('<p><a href="c_d"><img src="a" alt="b"></a> <code>_</code></p>', '[![b](a)](c_d) `_`');
        $this->assertHtmlGivesMarkdown('<h2>~a</h2><h3><code>~</code></h3>', "~a\n--\n\n### `~`");
        $this->assertHtmlGivesMarkdown('<p>a_b * <code>a_b*</code></p>', 'a\_b \* `a_b*`');
        $this->assertHtmlGivesMarkdown('<p><a href="https://a.b/c_d"><code>c</code></a> <code>_</code></p>', '[`c`](https://a.b/c_d) `_`');
        $this->assertHtmlGivesMarkdown('<p><a href="https://a.b/">c</a><code>d</code></p>', '[c](https://a.b/)`d`');

        $converter = new HtmlConverter();
        $this->assertSame('~a', $converter->convert('<p>~a</p>'));
        $this->assertSame('`~`', $converter->convert('<code>~</code>'));
    }

    public function testLinksAreNotFootnotes(): void
    {
        $this->assertHtmlGivesMarkdown('<p><a href="u">^a<code>]</code></a><code>&lt;b&gt;</code></p>', '[&#94;a<code>&#93;</code>](u)`<b>`');
        $this->assertHtmlGivesMarkdown('<p><a href="u"><span></span> ^a</a> 2^3 ^b</p>', '[ &#94;a](u) 2^3 ^b', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<p>a^<a href="u">b<code>]</code></a><code>&lt;b&gt;</code></p>', 'a&#94;[b<code>&#93;</code>](u)`<b>`');
        $this->assertHtmlGivesMarkdown('<p><span>^</span><b></b><a href="u">b</a></p>', '&#94;[b](u)', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<p><a href="">^ </a><a href="u">b</a></p>', '&#94; [b](u)', ['strip_placeholder_links' => true]);
        $this->assertHtmlGivesMarkdown('<div>^<a href="u">b</a></div>', '<div>&#94;[b](u)</div>');
        $this->assertHtmlGivesMarkdown('<p><a href="https://a.b/^">https://a.b/^</a></p>', '<https://a.b/^>');
    }

    public function testCodeAfterALinkIsStillMarkdown(): void
    {
        $this->assertHtmlGivesMarkdown('<p><a href="https://a.b/c_(d)">the docs</a>/<code>e</code></p>', '[the docs](https://a.b/c_(d))/`e`');
        $this->assertHtmlGivesMarkdown('<p><b><a href="https://a.b/">c</a></b><code>d</code></p>', '**[c](https://a.b/)**`d`');
        $this->assertHtmlGivesMarkdown('<p><img src="https://a.b/c.png" alt="d"><code>e</code></p>', '![d](https://a.b/c.png)`e`');
        $this->assertHtmlGivesMarkdown('<p>https://a.b/ (<a href="u"><code>c</code></a>)</p>', 'https://a.b/ ([`c`](u))');
        $this->assertHtmlGivesMarkdown('<p>a/b<code>@v4</code> c<code>@d</code></p>', 'a/b`@v4` c`@d`');
        $this->assertHtmlGivesMarkdown('<p><a href="https://a.b/">^1</a><code>c</code></p>', '[&#94;1](https://a.b/)`c`');

        // None of these are certain to be parsed as links
        $this->assertHtmlGivesMarkdown('<p>[c](https://a.b/)<code>d</code></p>', '\\[c\\](https://a.b/)<code>d</code>');
        $this->assertHtmlGivesMarkdown('<p>https://a.b/<a href="https://c.d/">e f</a><a href="https://g.h/">i</a><code>j</code></p>', 'https://a.b/[e f](https://c.d/)[i](https://g.h/)<code>j</code>');
        $this->assertStringEndsWith('<code>d</code>', (new HtmlConverter())->convert('<p><a href="https://a.b/"><h3>c</h3><p>c</p><p>c</p></a><code>d</code></p>'));

        $this->assertHtmlGivesMarkdown('<a href="javascript:http://a.b/{y">c</a><code>}d</code>', '[c](javascript:http://a.b/{y)<code>&#125;d</code>');
        $this->assertHtmlGivesMarkdown('<img src="File:http://a.b/{y"><code>}d</code>', '![](File:http://a.b/{y)<code>&#125;d</code>');
        $this->assertHtmlGivesMarkdown('http<a href="u">http://a.b/(c</a><code>)d</code>', 'http[http://a.b/(c](u)<code>&#41;d</code>');
        $this->assertHtmlGivesMarkdown('<a href="u">WWW.a.b/(c</a><code>)d</code>', '[WWW.a.b/(c](u)<code>&#41;d</code>');

        // Not all of the text before this is looked at
        $label = \str_repeat('c', 983);
        $this->assertHtmlGivesMarkdown('<p><b>https://a.b/<a href="https://c.d/">' . $label . '</a></b><code>e</code></p>', '**https://a.b/[' . $label . '](https://c.d/)**<code>e</code>');
    }

    public function testAttributesOfRawHtmlStayEncoded(): void
    {
        $this->assertHtmlGivesMarkdown('<span title="&quot; onmouseover=&quot;alert(1)">x</span>', '<span title="&quot; onmouseover=&quot;alert(1)">x</span>');
        $this->assertHtmlGivesMarkdown('<span title="[a](b)">x</span>', '<span title="&#91;a&#93;(b)">x</span>');
        $this->assertHtmlGivesMarkdown('<a title="&quot; onmouseover=&quot;alert(1)">x</a>', '<a title="&quot; onmouseover=&quot;alert(1)">x</a>');
        $this->assertHtmlGivesMarkdown('<div title="&quot;`"><em>x</em> &amp; &lt;y&gt;</div>', '<div title="&quot;&#96;">*x* &amp; &lt;y&gt;</div>');
    }

    public function testAttributesWhichMarkdownDoesNotRecognizeAreLeftOut(): void
    {
        $image = '&lt;img src=x onerror=alert(1)&gt;';

        $this->assertHtmlGivesMarkdown('<p>x <span .a="[y](a \'"><code>\')' . $image . '</code></span></p>', "x <span>`')<img src=x onerror=alert(1)>`</span>");
        $this->assertHtmlGivesMarkdown('<p>x <a .a="[y](a \'"><code>\')' . $image . '</code></a></p>', "x <a>`')<img src=x onerror=alert(1)>`</a>");
        $this->assertHtmlGivesMarkdown('<span .a="b" title=" .c=" .d="e" data-f.g="h" xlink:href="i" _j="k">x</span>', '<span _j="k" data-f.g="h" title=" .c=" xlink:href="i">x</span>');
        $this->assertHtmlGivesMarkdown('<div .a="b">x</div>', '<div>x</div>');
    }

    public function testTagsWhichMarkdownDoesNotRecognizeAreReplacedByTheirContents(): void
    {
        $image = '&lt;img src=x onerror=alert(1)&gt;';

        $this->assertHtmlGivesMarkdown('<p>a <x_y title="[y](a \'">foo </x_y><code>\')' . $image . '</code></p>', "a foo `')<img src=x onerror=alert(1)>`");
        $this->assertHtmlGivesMarkdown('<p>a <x.y>*b* <b>c</b></x.y></p>', 'a \*b\* **c**');
        $this->assertHtmlGivesMarkdown('<p><x_y><code>a</code></x_y><x_y><code>b</code></x_y></p>', '`a` `b`');
        $this->assertHtmlGivesMarkdown('<p><b>Note:</b><x_y>b</x_y></p>', '<b>Note:</b>b');
        $this->assertHtmlGivesMarkdown('<p><b>a<br><x_y><br>b</x_y></b></p>', "**a  \n<br>b**");

        // A break before a list has to stay out of it, as it would start an HTML block on a line of its own
        $markdown = (new HtmlConverter())->convert('<ul><li><b><ul><li>q</li></ul><br><x_y><ul><li><code>' . $image . '</code></li></ul></x_y></b></li></ul>');
        $this->assertStringNotContainsString('<br>', $markdown);
        $this->assertHtmlGivesMarkdown('<p><b>Note:</b><x-y>b</x-y></p>', '**Note:**<x-y>b</x-y>');

        // Older versions of libxml end the name at these characters
        if (\LIBXML_VERSION < 21400) {
            return;
        }

        $this->assertHtmlGivesMarkdown('<p>a <x`y>foo</x`y> <code>' . $image . '</code></p>', 'a foo `<img src=x onerror=alert(1)>`');
        $this->assertHtmlGivesMarkdown('<p>a <x[y](a\'><code>\')' . $image . '</code></p>', "a `')<img src=x onerror=alert(1)>`");
        $this->assertHtmlGivesMarkdown('<p>a <span [y](a="\'"><code>\')' . $image . '</code></span></p>', "a <span>`')<img src=x onerror=alert(1)>`</span>");
        $this->assertHtmlGivesMarkdown('<p>a<o:p>b</o:p></p>', 'ab');

        // A vertical tab is part of the name, as it isn't whitespace in HTML
        $this->assertHtmlGivesMarkdown("<div\x0B><code>" . $image . '</code></div>', '`<img src=x onerror=alert(1)>`');
        $this->assertHtmlGivesMarkdown("<div\x0Ba=\"b\"><code>" . $image . '</code></div>', '`<img src=x onerror=alert(1)>`');
        $this->assertHtmlGivesMarkdown("<p>x</p><script\x0B>alert(1)</script\x0B>", "x\n\nalert(1)");
        $this->assertHtmlGivesMarkdown("<span \x0Ba=\"b\" c=\"d\">x</span>", '<span c="d">x</span>');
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
        $this->assertHtmlGivesMarkdown('<div>\\<div>!<a href="u">x</a></div></div>', "\\\\\n\n\\![x](u)", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<div>\\<span>\\<span>!<a href="u">x</a></span></span></div>', '\\\\\\\\\\![x](u)', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<div>\\\\<span><span>!<a href="u">x</a></span></span></div>', '\\\\\\\\\\![x](u)', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<div>\\<a>!<span><a href="u">x</a></span></a></div>', '\\\\\\![x](u)', ['strip_tags' => true, 'strip_placeholder_links' => true]);
        $this->assertHtmlGivesMarkdown('<li><div>\\<p>!<a href="u">x</a></p></div></li>', '1. \\\\\\![x](u)', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<strong><div>Note\\<p>!<a href="u">x</a></p></div></strong>', '**Note\\\\\\![x](u)**', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<div>\\<div>\\!<a href="u">x</a></div></div>', "\\\\\n\n\\\\\\![x](u)", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<div>\\<a><div><div></div>!<a href="u">x</a></div></a></div>', '\\\\\\![x](u)', ['strip_tags' => true, 'strip_placeholder_links' => true]);
        $this->assertHtmlGivesMarkdown('<div>\\<a><span><br>!<a href="u">x</a></span></a></div>', '\\\\\\![x](u)', ['strip_tags' => true, 'strip_placeholder_links' => true, 'hard_break' => true]);

        // The same goes for any others in the element
        $this->assertHtmlGivesMarkdown('<div>\\<span>!<a href="u">x</a><p>\\!<a href="v">y</a></p></span></div>', "\\\\\\![x](u)\n\n\\\\\\![y](v)", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<div>\\<span>!<a href="u">x</a><span> \\!<a href="v">y</a></span></span></div>', '\\\\\\![x](u) \\\\\\![y](v)', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<div>\\<div>\\![<span> !<a href="u">x</a></span></div></div>', "\\\\\n\n\\\\!\\[ \\![x](u)", ['strip_tags' => true]);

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

    public function testLinkTo0IsNotTreatedAsRawHtml(): void
    {
        $this->assertHtmlGivesMarkdown('<p><a href="0">a<br>b</a> <code>c</code></p>', "[a  \nb](0) `c`");
        $this->assertHtmlGivesMarkdown('<p><a href="0">a<br>b</a> <a href="https://e.com">https://e.com</a></p>', "[a  \nb](0) <https://e.com>");
        $this->assertHtmlGivesMarkdown('<table><tr><th><a href="0">a</a> <code>c</code></th></tr></table>', "| [a](0) `c` |\n|---|", [], [new TableConverter()]);

        // Unlike one without a destination
        $this->assertHtmlGivesMarkdown('<p><a href="">a<br>b</a> <code>c</code></p>', "<a href=\"\">a  \nb</a> <code>c</code>");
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
        $this->assertHtmlGivesMarkdown('<div>\<code>a</code> and <code>b</code></div>', '\\\\<code>a</code> and `b`', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<p>\<code>a</code></p>', '\\\\<code>a</code>');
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

    /**
     * @dataProvider provideStrippedPlaceholderLinksNextToDelimiters
     *
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideStrippedPlaceholderLinksNextToDelimiters')]
    public function testStrippedPlaceholderLinksStayApartFromDelimiters(string $html, string $markdown, array $options = []): void
    {
        $this->assertHtmlGivesMarkdown($html, $markdown, $options + ['strip_placeholder_links' => true]);
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2?: array<string, mixed>}>
     */
    public static function provideStrippedPlaceholderLinksNextToDelimiters(): iterable
    {
        yield 'code after an empty list' => ['<p><code>a`b`&lt;b&gt;</code><a><ul></ul><code>c</code></a></p>', '``a`b`<b>`` `c`'];
        yield 'code after an empty heading' => ['<p><code>c</code><a><h3></h3><code>a`b`&lt;b&gt;</code></a></p>', '`c` ``a`b`<b>``'];
        yield 'code after a line break' => ['<p><code>c</code><a name="x"><br><code>a`b`&lt;b&gt;</code></a></p>', '`c` ``a`b`<b>``', ['hard_break' => true]];
        yield 'code after an empty destination' => ['<p><code>c</code><a href=""><br><code>d</code></a></p>', '`c` `d`', ['hard_break' => true]];
        yield 'comment after code' => ['<p><code>c</code><a><br><!--d--></a></p>', '`c`<wbr><!--d-->', ['hard_break' => true, 'preserve_comments' => true]];
        yield 'code already kept apart' => ['<p><code>c</code><a><code>d</code></a></p>', '`c` `d`'];
        yield 'code after a line break with a removed list marker after it' => ['<ul><li>a<br><i>- x</i><a><br><code>&lt;b&gt;</code></a></li></ul>', "- a\n    `<b>`", ['hard_break' => true, 'remove_nodes' => 'i']];
        yield 'backslash after a line break with a removed list marker after it' => ['<ul><li>a<br><i>- x</i><a><br>\\<code>&lt;b&gt;</code></a></li></ul>', "- a\n    \\\\<code>&#60;b&#62;</code>", ['hard_break' => true, 'remove_nodes' => 'i']];
        yield 'comment after a line break with a removed list marker after it' => ['<ul><li>a<br><i>- x</i><a><br><!--<b>--></a></li></ul>', "- a\n    <!--&lt;b>-->", ['hard_break' => true, 'remove_nodes' => 'i', 'preserve_comments' => true]];
        yield 'tag with a list marker after a line break' => ['<ul><li>a<br><span title="[y](z)">- x</span></li></ul>', "- a\n    <span title=\"&#91;y&#93;(z)\">\\- x</span>", ['hard_break' => true]];
        yield 'code after text' => ['<p>c<a><ul></ul><code>d</code></a></p>', 'c`d`'];
        yield 'text after code' => ['<p><code>c</code><a><ul></ul>d</a></p>', '`c`d'];
    }

    /**
     * @dataProvider provideBackslashesOutputByACustomConverter
     *
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideBackslashesOutputByACustomConverter')]
    public function testCodeAndCommentsStayApartFromBackslashesOfACustomConverter(string $html, string $markdown, array $options = []): void
    {
        // Those in text are always escaped, so a run of them never has an odd length
        $backslash = new class implements ConverterInterface {
            public function convert(ElementInterface $element): string
            {
                return '\\';
            }

            /**
             * @return string[]
             */
            public function getSupportedTags(): array
            {
                return ['u'];
            }
        };

        $converter = new HtmlConverter($options + ['strip_tags' => true, 'preserve_comments' => true]);
        $converter->getEnvironment()->addConverter($backslash);
        $converter->getEnvironment()->addConverter(new TableConverter());

        $this->assertSame($markdown, $converter->convert($html));
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2?: array<string, mixed>}>
     */
    public static function provideBackslashesOutputByACustomConverter(): iterable
    {
        yield 'code, with other Markdown between them' => ['<p><u></u><b><u></u><code>&lt;b&gt;</code></b></p>', '\\**\\ `<b>`**'];
        yield 'comment, with other Markdown between them' => ['<p><u></u><b><u></u><!--<b>--></b></p>', '\\**\\ <!--&lt;b>-->**'];
        yield 'code, with nothing between them' => ['<p><u></u><span><u></u><u></u><code>&lt;b&gt;</code></span></p>', '\\\\\\ `<b>`'];
        yield 'nested links' => ['<div><u></u><a><div><u></u><a><!--<b>--></a></div></a></div>', '\\\\ <!--&lt;b>-->', ['strip_placeholder_links' => true]];
        yield 'comment in a caption' => ['<b><div><u></u><table><caption><!--<i>--></caption><tr><td>x</td></tr></table></div></b>', "**\\ <!--&lt;i>-->\n\n| x |\n|---|**"];
        yield 'code in a stripped link' => ['<p><u></u><a><br><code>&lt;b&gt;</code></a></p>', '\\ `<b>`', ['strip_placeholder_links' => true, 'hard_break' => true]];
    }

    public function testExclamationMarkBeforeAStrippedPlaceholderLinkDoesNotMakeAnImage(): void
    {
        $options = ['strip_placeholder_links' => true];

        $this->assertHtmlGivesMarkdown('<p>Hello!<a><ul><ul></ul><a href="u">x</a></ul></a></p>', 'Hello\\![x](u)', $options);
        $this->assertHtmlGivesMarkdown('<p>Hello!<a><span><br><a href="u">x</a></span></a></p>', 'Hello\\![x](u)', $options + ['strip_tags' => true, 'hard_break' => true]);
        $this->assertHtmlGivesMarkdown('<p>Hello!<a>[x](u)</a></p>', 'Hello!\\[x\\](u)', $options);
        $this->assertHtmlGivesMarkdown('<p>Hello!<a>x</a></p>', 'Hello!x', $options);
        $this->assertHtmlGivesMarkdown('<p>Hello!<a name="n">x</a></p>', 'Hello!<a name="n">x</a>');
    }

    /**
     * @dataProvider provideExclamationMarksBeforeCaptions
     *
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideExclamationMarksBeforeCaptions')]
    public function testExclamationMarkBeforeACaptionDoesNotMakeAnImage(string $html, string $expected, array $options = []): void
    {
        $this->assertHtmlGivesMarkdown($html, $expected, $options, [new TableConverter()]);
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2?: array<string, mixed>}>
     */
    public static function provideExclamationMarksBeforeCaptions(): iterable
    {
        $table = '<table><caption><a href="u">x</a></caption><tr><td>y</td></tr></table>';

        yield 'in bold text' => ['<b>Hello!' . $table . '</b>', "**Hello\\![x](u)\n\n| y |\n|---|** "];
        yield 'already escaped backslash' => ['<b>Hello\\!' . $table . '</b>', "**Hello\\\\\\![x](u)\n\n| y |\n|---|** "];
        yield 'in an element of its own' => ['<b>Hello!<span>' . $table . '</span></b>', "**Hello\\![x](u)\n\n| y |\n|---|**", ['strip_tags' => true]];
        yield 'no link in the caption' => ['<b>Hello!<table><caption>[x](u)</caption><tr><td>y</td></tr></table></b>', "**Hello!\\[x\\](u)\n\n| y |\n|---|** "];
        yield 'caption at the bottom' => ['<b>Hello!' . $table . '</b>', "**Hello!| y |\n|---|\n\n[x](u)** ", ['table_caption_side' => 'bottom']];
        yield 'table in a cell' => ['<table><tr><td>Hello!' . $table . '</td></tr></table>', "| Hello&#33;[x](u)  \\| y \\| |\n|---|"];
        yield 'table in a caption' => ['<b>Hello!<table><caption>' . $table . '</caption><tr><td>z</td></tr></table></b>', "**Hello&#33;[x](u)\n\n| y |\n|---|\n\n| z |\n|---|** "];
        yield 'after a paragraph' => ['<p>Hello!</p>' . $table, "Hello!\n\n[x](u)\n\n| y |\n|---|"];
    }

    public function testNothingInARemovedElementIsOutput(): void
    {
        // A caption is output with the next table, wherever it is
        $html      = '<div><caption><li>x<br><span title="[y](a \'">- <!--\')<b>--></span></li></caption></div><table><tr><td>z</td></tr></table>';
        $converter = new HtmlConverter(['preserve_comments' => true, 'remove_nodes' => 'div']);
        $converter->getEnvironment()->addConverter(new TableConverter());

        $this->assertSame("| z |\n|---|", $converter->convert($html));
    }

    public function testCodeInsideOfPreIsNotSeparated(): void
    {
        $this->assertHtmlGivesMarkdown('<pre>x\\<code>`y`</code></pre>', "```\nx\\`y`\n```");
        $this->assertHtmlGivesMarkdown('<pre>x\\<code>&lt;y&gt;</code></pre>', "```\nx\\<y>\n```");
    }

    public function testBlocksContainingCodeStartOnTheirOwnLine(): void
    {
        $script = '&lt;script&gt;alert(1)&lt;/script&gt;';
        $fenced = "```\n> <script>alert(1)</script>\n> ```";

        $this->assertHtmlGivesMarkdown('<span>x</span><blockquote><pre>' . $script . '</pre></blockquote>', "<span>x</span>\n\n> " . $fenced);
        $this->assertHtmlGivesMarkdown('<a href="u">x</a><blockquote><pre>' . $script . '</pre></blockquote>', "[x](u)\n\n> " . $fenced, ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<address>x</address><ul><li><code>' . $script . '</code></li></ul>', "<address>x</address>\n\n- `<script>alert(1)</script>`");
        $this->assertHtmlGivesMarkdown('<div><ul><li><h2></h2><h2></h2><code>' . $script . '</code></li></ul></div>', "<div>\n\n- <code>&#60;script&#62;alert&#40;1&#41;&#60;&#47;script&#62;</code>\n\n</div>");
        $this->assertHtmlGivesMarkdown('<ul><li><address>x</address><ul><li><code>a</code></li></ul></li></ul>', "- <address>x</address>\n    \n    - `a`");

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
        $this->assertHtmlGivesMarkdown('<ul><li><ul><li>a</li><li><pre>' . $script . '</pre></li></ul></li></ul>', "-   - a\n    - " . $encoded);
        $this->assertHtmlGivesMarkdown('<ul><li><div><ul><li><pre>' . $script . '</pre></li></ul></div></li></ul>', '- - ' . $encoded, ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown(
            '<ul><li><ul><li><details>a</details></li><li><code>' . $script . '</code></li></ul></li></ul>',
            "-   - <details>a</details>\n    - <code>&#60;script&#62;alert&#40;1&#41;&#60;&#47;script&#62;</code>"
        );
        $this->assertHtmlGivesMarkdown('<menu><li><pre>' . $script . '</pre></li></menu>', "<menu>\n\n1. " . $encoded . "\n\n</menu>");
        $this->assertHtmlGivesMarkdown('<ul><li>a<ul><li><pre>a</pre></li></ul></li></ul>', "- a\n    -   ```\n        a\n        ```");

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

    public function testPreformattedCodeRespectsACustomCodeConverter(): void
    {
        $converter = new class extends CodeConverter {
            public function convert(ElementInterface $element): string
            {
                return "```php\ncustom\n```";
            }
        };

        $this->assertHtmlGivesMarkdown('<pre><code>one</code></pre>', "```php\ncustom\n```", [], [$converter]);
    }

    public function testHighlightedCodeGetsTheSameProtectionAsOtherCode(): void
    {
        $this->assertHtmlGivesMarkdown('<pre><code class="language-a|b"><span>-|-</span></code></pre>', "```\n-|-\n```");
        $this->assertHtmlGivesMarkdown('<pre><!--x--><code class="language-c++">a<br><br><b>b</b></code></pre>', "```cpp\na\n\nb\n```");
        $this->assertHtmlGivesMarkdown('<pre><script>x</script><code class="language-c#"><b>a</b></code></pre>', "```csharp\na\n```");
        $this->assertHtmlGivesMarkdown('<pre><b>x</b><code class="language-a.b">a</code></pre>', "```\na\n```", ['remove_nodes' => 'b']);
        $this->assertHtmlGivesMarkdown('<div><pre><code class="language-php"><br>a</code></pre></div>', "<div>\n\n<pre><code class=\"language-php\">&#10;a</code></pre>\n\n</div>");
        $this->assertHtmlGivesMarkdown('<p><code><b>~~</b></code></p>', '<code>&#126;&#126;</code>');
        $this->assertHtmlGivesMarkdown('<p><em><code>a<b>*</b></code></em></p>', '*<code>a&#42;</code>*');
        $this->assertHtmlGivesMarkdown('<p><b>Note:</b> <code><span>*</span>args</code></p>', '**Note:** <code>&#42;args</code>');
        $this->assertHtmlGivesMarkdown('<p>a~<code><span>x</span></code></p>', 'a~<code>x</code>');
        $this->assertHtmlGivesMarkdown('<p><a href="u">a</a> <code>b<span>]</span>: c</code></p>', '[a](u) <code>b&#93;&#58; c</code>');
        $this->assertHtmlGivesMarkdown('<a href="u"><code>a<span>]</span>(b)</code></a>', '[<code>a&#93;&#40;b&#41;</code>](u)');
        $this->assertHtmlGivesMarkdown('<a href="u"><code>a<span>[</span>0</code></a>', '[<code>a&#91;0</code>](u)');
        $this->assertHtmlGivesMarkdown('<a href="u"><code>a<span>`</span>b</code></a>', '[<code>a&#96;b</code>](u)');
        $this->assertHtmlGivesMarkdown('<a href="u"><code><span title="[_`">a</span>[0]</code></a>', '[`a[0]`](u)');
        $this->assertHtmlGivesMarkdown('<pre><span>' . \str_repeat('`', 128) . '</span>' . \str_repeat('`', 128) . '</pre>', '<pre><code>' . \str_repeat('&#96;', 256) . '&#10;</code></pre>');
        $this->assertHtmlGivesMarkdown('<pre><code><b>a</b>' . \str_repeat('`', 256) . '</code></pre>', '<pre><code>a' . \str_repeat('&#96;', 256) . '&#10;</code></pre>');
    }

    public function testHighlightedCodeInATableIsConvertedLikeOtherCode(): void
    {
        $html = '<table><tr><th>a</th></tr><tr><td><code><span>b</span>()<!--c--></code>%s</td></tr></table>';

        $this->assertHtmlGivesMarkdown(\sprintf($html, ''), "| a |\n|---|\n| `b()` |", [], [new TableConverter()]);
        $this->assertHtmlGivesMarkdown(\sprintf($html, '<span>d</span>'), "| a |\n|---|\n| <code>b&#40;&#41;</code><span>d</span> |", [], [new TableConverter()]);
    }

    public function testCommentsNextToCodeAreIgnored(): void
    {
        $converter = new class extends CodeConverter {
        };

        foreach ([[], [$converter]] as $converters) {
            $this->assertHtmlGivesMarkdown('<pre><!-- a --><code class="language-php">x</code><!-- b --></pre>', "```php\nx\n```", [], $converters);
        }
    }

    public function testSubclassCanConvertCodeItself(): void
    {
        $converter = new class extends HtmlConverter {
            protected function convertToMarkdown(ElementInterface $element): string
            {
                return $element->getTagName() === 'code' ? "```custom\nx\n```" : parent::convertToMarkdown($element);
            }
        };

        $this->assertSame("```custom\nx\n```", $converter->convert('<pre><code>a</code></pre>'));
    }

    public function testCodeConverterSubclassCanCustomizeTheFence(): void
    {
        $converter = new class extends CodeConverter {
            public function convert(ElementInterface $element): string
            {
                return \str_replace('```php', '```custom', parent::convert($element));
            }
        };

        $html = '<pre><code class="language-php"><br>x</code></pre>';
        $this->assertHtmlGivesMarkdown($html, "```custom\n\nx\n```", [], [$converter]);
    }

    public function testConvertedCodeKeepsLeadingBreaksInMixedAndRawContent(): void
    {
        $converter = new class extends CodeConverter {
        };

        $this->assertHtmlGivesMarkdown('<pre><code><br>x</code>b</pre>', "```\n\nxb\n```", [], [$converter]);
        $this->assertHtmlGivesMarkdown('<em><pre><code><br>x</code></pre></em>', '*<pre>&#10;&#10;x</pre>*', [], [$converter]);
        $this->assertHtmlGivesMarkdown('<pre><code>```<br>x</code><code><br>```</code></pre>', "```\nx\n```", [], [$converter]);
    }

    public function testCodeWithTooManyBackticksForAFenceWithACustomConverter(): void
    {
        $converter = new class extends CodeConverter {
        };

        $this->assertHtmlGivesMarkdown('<pre><code>' . \str_repeat('`', 256) . '</code></pre>', '<pre><code>' . \str_repeat('&#96;', 256) . '&#10;</code></pre>', [], [$converter]);
    }

    public function testLiteralFenceInsideOfCodeIsPartOfIt(): void
    {
        $this->assertHtmlGivesMarkdown("<pre><code>```\n&lt;img&gt;\n```</code></pre>", '<pre><code>&#96;&#96;&#96;&#10;&#60;img&#62;&#10;&#96;&#96;&#96;&#10;</code></pre>');
    }

    public function testEmptyCodeSiblingDoesNotMakeTheNextOneASoleChild(): void
    {
        $converter = new class extends PreformattedConverter {
        };

        $this->assertHtmlGivesMarkdown('<pre><code></code><code>x</code></pre>', "```\nx\n```", [], [$converter]);
    }

    public function testCustomPreConverterReceivesFencedCode(): void
    {
        $converter = new class extends PreformattedConverter {
            public function convert(ElementInterface $element): string
            {
                return '[' . $element->getValue() . ']';
            }
        };

        $this->assertHtmlGivesMarkdown('<pre><code class="language-php">x</code></pre>', "[```php\nx\n```]", [], [$converter]);
    }

    public function testCustomPreConverterCanWrapTheDefaultOneWithoutAConfiguration(): void
    {
        $converter = new class implements ConverterInterface {
            public function convert(ElementInterface $element): string
            {
                return (new PreformattedConverter())->convert($element);
            }

            /** @return string[] */
            public function getSupportedTags(): array
            {
                return ['pre'];
            }
        };

        $this->assertHtmlGivesMarkdown('<pre><code class="language-php">x</code></pre>', "```php\nx\n```", [], [$converter]);
        $this->assertHtmlGivesMarkdown('<pre><code></code></pre>', "```\n```", [], [$converter]);
        $this->assertHtmlGivesMarkdown('<pre>a<br>b</pre>', "```\na\nb\n```", [], [$converter]);
    }

    public function testCustomCodeConverterCanWrapTheDefaultOneWithoutAConfiguration(): void
    {
        $converter = new class implements ConverterInterface {
            public function convert(ElementInterface $element): string
            {
                return (new CodeConverter())->convert($element);
            }

            /** @return string[] */
            public function getSupportedTags(): array
            {
                return ['code'];
            }
        };

        $this->assertHtmlGivesMarkdown('<pre><!--x--><code class="language-php">x</code><script>y</script> </pre>', "```php\nx\n```", [], [$converter]);
        $this->assertHtmlGivesMarkdown('<pre><code class="language-php">x</code><!--x--> <code>y</code></pre>', "```\nx y\n```", [], [$converter]);
        $this->assertHtmlGivesMarkdown('<pre><code class="language-php">x</code>y</pre>', "```\nxy\n```", [], [$converter]);
        $this->assertHtmlGivesMarkdown('<pre>x<code class="language-php">y</code></pre>', "```\nxy\n```", [], [$converter]);
    }

    public function testPreWithoutAConverterWhoseContentsAreRemoved(): void
    {
        $convert = static function (string $html, array $options = []): string {
            $environment = new Environment($options + ['strip_tags' => true]);
            $environment->addConverter(new EmphasisConverter());

            return (new HtmlConverter($environment))->convert($html);
        };

        $this->assertSame('', $convert('<b><pre><script>```</script></pre></b>'));
        $this->assertSame('', $convert('<b><pre><span>```</span></pre></b>', ['remove_nodes' => 'span']));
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
        $this->assertHtmlGivesMarkdown("<ul><li><pre><code>a\r**b**</code></pre></li></ul>", "-   ```\n    a\n    **b**\n    ```");
        $this->assertHtmlGivesMarkdown('<ol start="1000000000"><li><pre>a</pre></li></ol>', "1.  ```\n    a\n    ```");
        $this->assertHtmlGivesMarkdown('<ol start="999999999"><li>a</li></ol>', '999999999. a');
        $this->assertHtmlGivesMarkdown('<ol start="-5"><li>a</li></ol>', '1. a');
        $this->assertHtmlGivesMarkdown('<ol start="100"><li>a<pre>b</pre></li></ol>', "100. a\n     \n     ```\n     b\n     ```");
        $this->assertHtmlGivesMarkdown('<ol start="99"><li>a<pre>b</pre></li></ol>', "99. a\n    \n    ```\n    b\n    ```");

        // A list directly inside of another has to start on its own line
        $this->assertHtmlGivesMarkdown('<ul><li>y</li>t<ol><li><pre>a</pre></li></ol></ul>', "- y\nt\n\n1.  ```\n    a\n    ```");
    }

    public function testLineBreaksInAttributesDoNotStartNewLines(): void
    {
        $this->assertHtmlGivesMarkdown('<p>a <img src="i&#10;.png" alt="b&#10;c" title="d&#13;&#10;e"></p>', 'a ![b c](i%0A.png "d e")');
        $this->assertHtmlGivesMarkdown('<p><a href="u" title="d&#10;e">t</a></p>', '[t](u "d e")');
    }

    public function testCarriageReturnsInPreAreOutputAsNewlines(): void
    {
        $this->assertHtmlGivesMarkdown("<ul><li>x<pre>```&#13;a\n&lt;b&gt;\n```</pre></li></ul>", "- x\n    \n    ```\n    a\n    <b>\n    ```");
        $this->assertHtmlGivesMarkdown("<ol><li><pre>```\na&#13;&lt;b&gt;\n```</pre></li></ol>", "1.  ```\n    a\n    <b>\n    ```");
        $this->assertHtmlGivesMarkdown('<ul><li>x<pre><code>a&#13;&lt;b&gt;&#13;&#10;c</code></pre></li></ul>', "- x\n    \n    ```\n    a\n    <b>\n    c\n    ```");
        $this->assertHtmlGivesMarkdown('<ul><li>x<pre>a&#13;&lt;b&gt;</pre></li></ul>', "- x\n    \n    ```\n    a\n    <b>\n    ```");
        $this->assertHtmlGivesMarkdown('<pre>&#13;&#10;a&#13;&#13;b</pre>', "```\na\n\nb\n```");
    }

    public function testCodeBlockIsNotTakenForATable(): void
    {
        $this->assertHtmlGivesMarkdown("<pre><code class=\"language-a|b\">-|-\n&lt;c&gt;</code></pre>", "```\n-|-\n<c>\n```");
        $this->assertHtmlGivesMarkdown("<pre>```a|b\n-|-\n&lt;c&gt;</pre>", "````\n```a|b\n-|-\n<c>\n````");
    }

    public function testListMarkerAfterLineBreakIsEscapedOnItsOwn(): void
    {
        $this->assertHtmlGivesMarkdown('<ul><li>a<br>- b<br>+ c</li></ul>', "- a  \n    \\- b  \n    \\+ c");
        $this->assertHtmlGivesMarkdown('<ul><li>a<br><b>- b</b></li></ul>', "- a  \n    **\\- b**");
        $this->assertHtmlGivesMarkdown('<ul><li>a<br>- <b>b</b></li></ul>', "- a  \n    \\- **b**");

        $this->assertHtmlGivesMarkdown('<ul><li>Steps:<br>1. a<br>2) b</li></ul>', "- Steps:  \n    1\\. a  \n    2\\) b");
        $this->assertHtmlGivesMarkdown('<ol><li><b>a</b><br>10. <i>b</i></li></ol>', "1. **a**  \n    10\\. *b*");
        $this->assertHtmlGivesMarkdown('<ul><li>a<br>1.5 b<br>2.</li></ul>', "- a  \n    1.5 b  \n    2.");
        $this->assertHtmlGivesMarkdown('<blockquote>a<br>- b<br>+ c<br>1. d</blockquote>', "> a  \n> \\- b  \n> \\+ c  \n> 1\\. d");
        $this->assertHtmlGivesMarkdown('<blockquote><ul><li>a<br>1. b</li></ul></blockquote>', "> - a  \n>     1\\. b");
        $this->assertHtmlGivesMarkdown("<ul><li>a<br>\n  1. b<br>\n  - c</li></ul>", "- a  \n     1\\. b  \n     \\- c");
        $this->assertHtmlGivesMarkdown('<blockquote>a<br> - b<br><br> 2. c</blockquote>', "> a  \n>  \\- b  \n>   \n>  2\\. c");
        // This is too long to be a list marker
        $this->assertHtmlGivesMarkdown('<ul><li>a<br>1234567890. b</li></ul>', "- a  \n    1234567890. b");
        // The text of a kept block isn't parsed as Markdown
        $this->assertHtmlGivesMarkdown('<blockquote><div>a<br>- b<br>1. c</div></blockquote>', "> <div>a  \n> - b  \n> 1. c</div>");
        // What comes after one is, as there's a blank line in between when it's at the start of a line
        $this->assertHtmlGivesMarkdown('<blockquote><div>a</div>b<br>1. c<br>- d</blockquote>', "> <div>a</div>\n> \n> b  \n> 1\\. c  \n> \\- d");
        $this->assertHtmlGivesMarkdown('<ul><li><div>a</div><br> 2) b</li></ul>', "- <div>a</div>  \n     2&#41; b");
        $this->assertHtmlGivesMarkdown('<blockquote>a<div>b</div>c<br>1. d</blockquote>', "> a<div>b</div>c  \n> 1&#46; d");
        $this->assertHtmlGivesMarkdown('<div>a</div><blockquote>b<br>1. c</blockquote>', "<div>a</div>\n\n> b  \n> 1\\. c");

        // Something which isn't output can come before the text
        $this->assertHtmlGivesMarkdown('<ul><li>a<br><!--- -->[x<br><!--- -->](y)</li></ul>', "- a  \n    \\[x  \n    \\](y)");
        $this->assertHtmlGivesMarkdown('<ul><li>a<br><script>- x</script>*b*</li></ul>', "- a  \n    \\*b\\*", ['remove_nodes' => 'script']);
        $this->assertHtmlGivesMarkdown('<ul><li>a<br><style>- <a</style>*b*</li></ul>', "- a  \n    \\*b\\*");
        $this->assertHtmlGivesMarkdown('<ul><li>a<br><!-- x -->- b</li></ul>', "- a  \n    \\- b");
    }

    public function testTextOutsideOfAnyBlockIsNotTakenForAList(): void
    {
        // After a line break
        $this->assertHtmlGivesMarkdown('<b>Shopping:</b><br>- Eggs<br>+ Milk', "**Shopping:**  \n\\- Eggs  \n\\+ Milk");
        $this->assertHtmlGivesMarkdown('<b>Steps:</b><br>1. Mix<br>2) Bake', "**Steps:**  \n1\\. Mix  \n2\\) Bake");
        $this->assertHtmlGivesMarkdown("<a href='u'>a</a><br>\n  1. <i>b</i>", "[a](u)  \n 1\\. *b*");
        $this->assertHtmlGivesMarkdown('<b>a<br>1. b</b>', "**a  \n1\\. b**");
        $this->assertHtmlGivesMarkdown('<b>a</b><br> <!-- x --> <!-- y --> - b', "**a**  \n   \\- b");
        $this->assertHtmlGivesMarkdown('<b>a</b><br>- b', "**a**\n\\- b", ['hard_break' => true]);
        $this->assertHtmlGivesMarkdown('<b>a</b><br>- b', "**a**  \n\\- b", ['strip_tags' => true]);

        // After a block
        $this->assertHtmlGivesMarkdown('<h3>Steps</h3>1. Mix<br>2. Bake', "### Steps\n\n1\\. Mix  \n2\\. Bake");
        $this->assertHtmlGivesMarkdown("<p>a</p>\n1986. b", "a\n\n1986\\. b");
        $this->assertHtmlGivesMarkdown('<ul><li>a</li></ul>- b', "- a\n\n\\- b");
        $this->assertHtmlGivesMarkdown('<div>a</div>- b', "<div>a</div>\n\n\\- b");
        // A backslash might show in these
        $this->assertHtmlGivesMarkdown('<span>a<br>- b</span>', "<span>a  \n&#45; b</span>");
        $this->assertHtmlGivesMarkdown('<b>a</b><div>b</div><br>- c', "**a**<div>b</div>  \n&#45; c");

        // Without a destination, these aren't output as links
        $this->assertHtmlGivesMarkdown('<a name="x">a<br>- b</a>', "<a name=\"x\">a  \n&#45; b</a>");
        $this->assertHtmlGivesMarkdown('<a name="x">a<br>- b</a>', "a  \n\\- b", ['strip_placeholder_links' => true]);

        // A backslash or entity would show in a code block
        $this->assertHtmlGivesMarkdown('<p>a</p> <!-- x --> <!-- y --> - b', "a\n\n   \\- b");
        $this->assertHtmlGivesMarkdown('<p>a</p> <!-- x --> <!-- y --> <!-- z --> - b', "a\n\n    - b");
        $this->assertHtmlGivesMarkdown("<h2>a</h2>\n  <b></b>\n  <i></i>\n  <b></b>\n  1. b", "a\n-\n\n    1. b");
        $this->assertHtmlGivesMarkdown('<b>a</b><br><br> <!-- x --> <!-- y --> <!-- z --> - b', "**a**\n\n    - b", ['hard_break' => true]);
        $this->assertHtmlGivesMarkdown('<table><tr><td>a</td></tr></table><br> <!-- x --> <!-- y --> <!-- z --> - b', "<table><tr><td>a</td></tr></table>\n\n  \n    - b");

        // These don't start a list
        $this->assertHtmlGivesMarkdown('<b>a</b> - b<br>-5<br>1.5', "**a** - b  \n-5  \n1.5");
        $this->assertHtmlGivesMarkdown('<b>a</b><br><span>- b</span>', "**a**  \n<span>- b</span>");
    }

    public function testTextAtTheStartOfTheDocumentIsNotTakenForAList(): void
    {
        $this->assertHtmlGivesMarkdown('- a<br>- b', "\\- a  \n\\- b");
        $this->assertHtmlGivesMarkdown('<html><body>- a<br>- b</body></html>', "\\- a  \n\\- b");
        $this->assertHtmlGivesMarkdown("<body>\n1. a<br>\n2. b</body>", "1\\. a  \n2\\. b");
        $this->assertHtmlGivesMarkdown('<b></b><!-- x -->- a<br>- b', "\\- a  \n\\- b");
        $this->assertHtmlGivesMarkdown('<p>x</p>- a', '\\- a', ['remove_nodes' => 'p']);

        // It would show in a code block
        $this->assertHtmlGivesMarkdown('<body> <!-- x --> <!-- y --> <!-- z --> - a</body>', '    - a');

        // Something else comes first on these lines
        $this->assertHtmlGivesMarkdown('<body><i>- a</i></body>', '*- a*');
        $this->assertHtmlGivesMarkdown('<body><span>- a</span></body>', '<span>- a</span>');
        $this->assertHtmlGivesMarkdown('<body><img src="i">- a</body>', '![](i)- a');
    }

    public function testTextInAStrippedTagOutsideOfAnyBlockIsNotTakenForAList(): void
    {
        $this->assertHtmlGivesMarkdown('<b>a</b><br><span>- b<br>- c</span>', "**a**  \n\\- b  \n\\- c", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<b>a</b><br><u><span>1. b</span></u>', "**a**  \n1\\. b", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<p>a</p><a name="x">- b<br>- c</a>', "a\n\n\\- b  \n\\- c", ['strip_placeholder_links' => true]);

        // Something else comes first on these lines
        $this->assertHtmlGivesMarkdown('<b>a</b><br>x<span>- b</span>', "**a**  \nx- b", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<b>a</b><br><i><span>- b</span></i>', "**a**  \n*- b*", ['strip_tags' => true]);

        // It would show in a code block
        $this->assertHtmlGivesMarkdown('<p>a</p> <!-- x --> <!-- y --> <!-- z --> <a name="x"> - b</a>', "a\n\n     - b", ['strip_placeholder_links' => true]);
    }

    public function testSpacesBetweenTagsAreKept(): void
    {
        $this->assertHtmlGivesMarkdown('<p><mark>a</mark> <b>b</b></p>', '<mark>a</mark> **b**');
        $this->assertHtmlGivesMarkdown('<p><mark>é</mark> <b>b</b></p>', '<mark>é</mark> **b**');
        $this->assertHtmlGivesMarkdown('<p><time>2026</time> <a href="u">b</a></p>', '2026 [b](u)', ['strip_tags' => true]);
    }

    public function testEscapedHtmlStaysEscapedWithoutConvertersForIt(): void
    {
        $html = '<h3>a</h3><p>&lt;b&gt; [x](y)</p><p><code>&lt;c|d&gt;</code></p><pre>&lt;e&gt;' . "\n" . '<code>&lt;f&gt;</code></pre>';

        $environment = new Environment();
        $environment->addConverter(new HeaderConverter());
        $this->assertSame("### a\n\n<p>&lt;b&gt; &#91;x&#93;(y)</p>\n\n<p><code>&#60;c&#124;d&#62;</code></p>\n\n<pre>&#60;e&#62;&#10;&#60;f&#62;</pre>", (new HtmlConverter($environment))->convert($html));

        $environment = new Environment(['strip_tags' => true]);
        $environment->addConverter(new HeaderConverter());
        $this->assertSame("### a\n\n&lt;b&gt; &#91;x&#93;(y)\n\n&lt;c&#124;d&gt;\n\n&lt;e&gt;\n&lt;f&gt;", (new HtmlConverter($environment))->convert($html));
    }

    public function testEntitiesInUrlsAreNotDecoded(): void
    {
        $this->assertHtmlGivesMarkdown('<a href="&amp;#106;avascript:a">x</a>', '[x](&amp;#106;avascript:a)');
        $this->assertHtmlGivesMarkdown('<a href="javascript&amp;colon;a" title="t">x</a>', '[x](javascript&amp;colon;a "t")');
        $this->assertHtmlGivesMarkdown('<a href="&amp;#x2F;&amp;sol;example.com">x</a>', '[x](&amp;#x2F;&amp;sol;example.com)');
        $this->assertHtmlGivesMarkdown('<img src="&amp;#106;avascript:a" alt="x">', '![x](&amp;#106;avascript:a)');
        $this->assertHtmlGivesMarkdown('<a href="http://example.com/?a&amp;lt;b">http://example.com/?a&amp;lt;b</a>', '[http://example.com/?a&amp;lt;b](http://example.com/?a&amp;lt;b)');

        // Neither would anything at either end be left out
        $this->assertHtmlGivesMarkdown('<a href="|javascript:a|">x</a>', '[x](%7Cjavascript:a%7C)');
        $this->assertHtmlGivesMarkdown('<img src="&#xFEFF;&#xA0;http://a|b">', '![](%EF%BB%BF%C2%A0http://a%7Cb)');

        // Nothing here would be decoded
        $this->assertHtmlGivesMarkdown('<a href="/?a=1&amp;copy=2">x</a>', '[x](/?a=1&copy=2)');
        $this->assertHtmlGivesMarkdown('<a href="http://example.com/?a=1&amp;b=2">http://example.com/?a=1&amp;b=2</a>', '<http://example.com/?a=1&b=2>');
    }

    /**
     * @dataProvider invalidUtf8
     */
    #[DataProvider('invalidUtf8')]
    public function testInvalidUtf8DoesNotAffectWhatIsAroundIt(string $html, string $expected): void
    {
        $this->assertHtmlGivesMarkdown($html, $expected);
    }

    public function testDeclaredEncodingAppliesAfterInvalidUtf8(): void
    {
        $html     = "<html><head><!--<meta charset=\"utf-8\">--><title>\xE9</title><meta http-equiv=\"Content-Type\" content=\"text/html; charset=iso-8859-1\"></head><body><p>a\xE9</p></body></html>";
        $markdown = (new HtmlConverter(['strip_tags' => true]))->convert($html);

        // Newer versions of libxml replace such bytes instead
        $this->assertContains((string) \substr($markdown, (int) \strpos($markdown, 'a')), ["a\u{E9}", "a\u{FFFD}"]);
    }

    public function testDeclaredLatin1IsKept(): void
    {
        foreach (['<meta charset="iso-8859-1">', '<meta charset="windows-1252">', '<meta http-equiv="Content-Type" content="text/html; charset=iso-8859-1">'] as $declaration) {
            $this->assertHtmlGivesMarkdown($declaration . "<p>caf\xE9 <b>a</b></p><p>b</p>", "caf\u{E9} **a**\n\nb", ['strip_tags' => true]);
        }
    }

    public function testInvalidUtf8BeforeAnEncodingIsDeclared(): void
    {
        $markdown = (new HtmlConverter())->convert("<code>&lt;b&gt; a&\xA9b</code> c<meta charset=\"iso-8859-1\">");

        // Newer versions of libxml replace such bytes instead
        $this->assertContains(\substr($markdown, 0, \strcspn($markdown, 'c')), ["`<b> a&\u{A9}b` ", "`<b> a&\u{FFFD}b` "]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidUtf8(): iterable
    {
        yield 'after an ampersand' => ["<code>&lt;b&gt; a&\xA9b</code> c", "`<b> a&\u{A9}b` c"];
        yield 'at the end of code' => ["<code>&lt;b&gt; caf\xE9</code> c", "`<b> caf\u{E9}` c"];
        yield 'in a paragraph' => ["<p>a &\xFF b</p><ul><li>caf\xE9</li></ul>", "a &amp;\u{FF} b\n\n- caf\u{E9}"];
        yield 'next to valid characters' => ["<p>na\xC3\xAFve caf\xE9 \u{1F600}\xF0</p>", "na\u{EF}ve caf\u{E9} \u{1F600}\u{F0}"];
        yield 'in an attribute' => ["<span title=\"[a](b) &\xFF\">c</span>", "<span title=\"&#91;a&#93;(b) &amp;\u{FF}\">c</span>"];
    }

    public function testLeavingOutConvertersKeepsOtherOutputAsItIs(): void
    {
        $convert = static function (string $html, array $converters, array $options = []): string {
            $environment = new Environment($options + ['suppress_errors' => true]);
            foreach ($converters as $converter) {
                $environment->addConverter($converter);
            }

            return (new HtmlConverter($environment))->convert($html);
        };

        $this->assertSame("<p>a_b</p>\n\n\n\n### c\n\n\n\n<p>d</p>", $convert("<p>a_b</p>\n\n<h3>c</h3>\n\n<p>d</p>", [new HeaderConverter()]));
        $this->assertSame("<section>\n\na_b\n\nc</section>", $convert("<section>\n\na_b\n\nc</section>", [new HeaderConverter()]));
        $this->assertSame('<pre class="a b" id="c"><code class="language-e">d<b></code></pre>', \html_entity_decode($convert('<pre class="a b" id="c"><code class="language-e"><i>d</i>&lt;b&gt;</code></pre>', [new HeaderConverter()])));
        $this->assertSame('<code>a&#60;b&#62;</code>', $convert('<code>a<code>&lt;b&gt;</code></code>', [new HeaderConverter()]));

        $this->assertSame('<pre>a b</pre>', \html_entity_decode($convert('<pre>a <code class="c">b</code></pre>', [new HeaderConverter()])));
        $this->assertSame('<b>&#95;a_b&#95;</b>', $convert('<b>_a_b_</b>', [new HeaderConverter()]));

        $blocks = [new BlockquoteConverter(), new CodeConverter(), new HeaderConverter(), new ListBlockConverter(), new ListItemConverter(), new ParagraphConverter()];
        $this->assertSame("```c\na\nb\n```", $convert("<pre><code class=\"language-c\">a\nb</code></pre>", $blocks, ['strip_tags' => true]));
        $this->assertSame('# <pre>&#96;&#96;&#96;</pre><code>&#60;b&#62;</code>', $convert('<h1><pre>```</pre><code>&lt;b&gt;</code></h1>', $blocks, ['strip_tags' => true, 'header_style' => 'atx']));
        $this->assertSame("- a\n    \n    ```\n    b\n    \n    <c>\n    ```", $convert("<ul><li>a<pre><code>b\n\n&lt;c&gt;</code></pre></li></ul>", $blocks, ['strip_tags' => true]));
        $this->assertSame("- a\n    &#58;-\n    `<b>&#124;`", \str_replace('|', '&#124;', $convert('<ul><li>a&#13;:-&#13;<code>&lt;b&gt;|</code></li></ul>', $blocks)));
        $this->assertSame("<u>\n<code>&#60;b&#62;</code>\n</u>", $convert("<p></p><u>\n<code>&lt;b&gt;</code>\n</u>", $blocks));
        $this->assertSame("a\n&#58;-\n&#35; b", $convert("<p>a\n:-\n# b</p>", [new CodeConverter()], ['strip_tags' => true]));
    }

    public function testDelimitersAreNotTooLongForParsers(): void
    {
        $runs = static function (int $count): string {
            return \implode(' ', \array_map(static function (int $length): string {
                return \str_repeat('`', $length);
            }, \range(1, $count))) . ' ';
        };
        $this->assertHtmlGivesMarkdown('<code>' . $runs(30) . '&lt;b&gt;</code>', \str_repeat('`', 31) . ' ' . $runs(30) . '<b> ' . \str_repeat('`', 31));
        $this->assertHtmlGivesMarkdown('<code>' . $runs(31) . '&lt;b&gt;</code>', '<code>' . \str_replace('`', '&#96;', $runs(31)) . '&#60;b&#62;</code>');

        $line = \str_repeat('`', 254) . "x\n";
        $this->assertHtmlGivesMarkdown('<pre>' . $line . '&lt;b&gt;</pre>', \str_repeat('`', 255) . "\n" . $line . "<b>\n" . \str_repeat('`', 255));

        $line     = \str_repeat('`', 255) . "x\n";
        $expected = '<pre><code>' . \str_repeat('&#96;', 255) . 'x&#10;&#60;b&#62;&#10;</code></pre>';
        $this->assertHtmlGivesMarkdown('<pre>' . $line . '&lt;b&gt;</pre>', $expected);
        $this->assertHtmlGivesMarkdown('<pre><code>' . $line . '&lt;b&gt;</code></pre>', $expected);

        $line = \str_repeat('`', 256) . "\n";
        $this->assertHtmlGivesMarkdown('<pre>' . $line . '`' . "\n&lt;b&gt;\n" . $line . '</pre>', '<pre><code>' . \str_repeat('&#96;', 256) . '&#10;&#96;&#10;&#60;b&#62;&#10;' . \str_repeat('&#96;', 256) . '&#10;</code></pre>');
    }

    public function testContentsOfTextOnlyTagsDoNotAffectTheLinkAroundThem(): void
    {
        $this->assertHtmlGivesMarkdown('<a href="u">x<style>](v)</style></a>', '[x](u)');
        $this->assertHtmlGivesMarkdown('<a href="u"><b>x<script>](v)</script></b></a>', '[**x**](u)');
        $this->assertHtmlGivesMarkdown('<a href="u"><code>&lt;b&gt;</code><style>``</style></a>', '[`<b>`](u)');
        $this->assertHtmlGivesMarkdown("<a href=\"u\">x<style>][y]\n\n[y]: v\n\n</style></a>", '[x](u)');
        $this->assertHtmlGivesMarkdown('<a href="u">x<style>a{b:c}</style></a>', '[x<style>a{b:c}</style>](u)');
        $this->assertHtmlGivesMarkdown('<p>x<script>a[0](b)</script></p>', 'x');
    }

    public function testCommentsAreLeftOutWithoutAConverterForThem(): void
    {
        $html = '<h3>a</h3><!--<b>|--><!--more-->';

        foreach ([false, true] as $stripTags) {
            $environment = new Environment(['strip_tags' => $stripTags]);
            $environment->addConverter(new HeaderConverter());
            $this->assertSame('### a', (new HtmlConverter($environment))->convert($html));

            $environment->getConfig()->setOption('preserve_comments', ['more']);
            $this->assertSame("### a\n\n<!--more-->", (new HtmlConverter($environment))->convert($html));
        }
    }

    public function testCodeIsKeptAsHtmlWithoutConvertersForTheBlocksAroundIt(): void
    {
        $environment = new Environment();
        $environment->addConverter(new CodeConverter());
        $environment->addConverter(new ListItemConverter());
        $this->assertSame("<ul>- <code>&#60;b&#62;</code>\n</ul>", (new HtmlConverter($environment))->convert('<ul><li><code>&lt;b&gt;</code></li></ul>'));

        $html = '<p>a|b</p><p>--</p><code>&lt;b&gt;|</code>';

        $environment = new Environment(['strip_tags' => true]);
        $environment->addConverter(new CodeConverter());
        $this->assertStringEndsWith('<code>&#60;b&#62;&#124;</code>', (new HtmlConverter($environment))->convert($html));

        $environment = new Environment();
        $environment->addConverter(new CodeConverter());
        $this->assertSame('`<b>|`<p>a</p>', (new HtmlConverter($environment))->convert('<code>&lt;b&gt;|</code><p>a</p>'));
    }

    public function testTextOnItsOwnLineDoesNotMakeATable(): void
    {
        $code = '<br><code>&lt;c&gt;|</code>';

        $this->assertHtmlGivesMarkdown('<p>a<br>:-' . $code . '</p>', "a  \n\\:-  \n`<c>|`");
        $this->assertHtmlGivesMarkdown('<p>a|b<br>-:' . $code . '</p>', "a\\|b\n\\-:\n`<c>|`", ['hard_break' => true]);
        $this->assertHtmlGivesMarkdown('<p>a<br><b></b>:<b></b>-' . $code . '</p>', "a  \n\\:-  \n`<c>|`");
        $this->assertHtmlGivesMarkdown('<h2>a<br>:-:' . $code . '</h2>', "a  \n&#58;-:  \n`<c>|`\n--------------------");

        // Outside of a paragraph, the text is all there is to go by
        $this->assertHtmlGivesMarkdown('<div><p>x</p>a<br>:-' . $code . '</div>', "<div>x\n\na  \n&#58;-  \n<code>&#60;c&#62;&#124;</code></div>");
        $this->assertHtmlGivesMarkdown('<ul><li>a|b<br>-<b></b>-' . $code . '</li></ul>', "- a\\|b  \n    &#45;-  \n    `<c>|`");
        $this->assertHtmlGivesMarkdown('<blockquote>a|b<br>-<!-- -->-' . $code . '</blockquote>', "> a\\|b  \n> &#45;-  \n> `<c>|`");
        $this->assertHtmlGivesMarkdown('<ul><li>a<br><u> <u>:-</u></u>' . $code . '</li></ul>', "- a  \n     &#58;-  \n    `<c>|`", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<ul><li>a<br><i><br><br>:-</i>' . $code . '</li></ul>', "- a  \n     &#58;-  \n    `<c>|`", ['italic_style' => '']);
        $this->assertHtmlGivesMarkdown('<ul><li>a<br>' . \str_repeat('<u></u>', 101) . ':-' . $code . '</li></ul>', "- a  \n    &#58;-  \n    `<c>|`", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<h3><a><blockquote>a</blockquote></a><br><blockquote>:<b></b>-' . $code . '</blockquote></h3>', "### > a  \n> &#58;-  \n> `<c>|`", ['strip_placeholder_links' => true]);

        // Anything else is left alone
        $this->assertHtmlGivesMarkdown('<p><b>a</b>:<br><b>b</b> - <b>c</b><br>: d</p>', "**a**:  \n**b** - **c**  \n: d");
        $this->assertHtmlGivesMarkdown('<section>a<br>- <b>b</b></section>', "a  \n- **b**", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<p>a</p><p>--</p><ul><li>a</li><li>-</li></ul><h3>-</h3>', "a\n\n\\--\n\n- a\n- \\-\n\n### -");
        $this->assertHtmlGivesMarkdown('<table><tr><td>-</td><td>--</td></tr><tr><td>-</td><td>:-</td></tr></table>', "| - | -- |\n|---|---|\n| - | :- |", [], [new TableConverter()]);
    }

    public function testLineBreakBeforeALotOfWhitespaceIsFound(): void
    {
        $markdown = (new HtmlConverter(['strip_tags' => true]))->convert('<ul><li>x</li><li><u><u>x<br>' . \str_repeat('<i> </i>', 2048) . '</u></u>- a</li></ul>');

        $this->assertStringEndsWith(' \\- a', $markdown);
    }

    public function testBlankLineIsKeptAfterDashes(): void
    {
        $options = ['strip_placeholder_links' => true];

        $this->assertHtmlGivesMarkdown('<div><a>x|<br><hr></a><br><code>&lt;c&gt;|</code></div>', "x\\|  \n---\n\n  \n`<c>|`", $options + ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<div><a><h2>x|</h2></a><br><code>&lt;c&gt;|</code></div>', "x\\|\n---\n\n  \n`<c>|`", $options + ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<div><b><h2>x|</h2></b><br><code>&lt;c&gt;|</code></div>', "x\\|\n---\n\n  \n`<c>|`", ['bold_style' => '', 'strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<h3><a><blockquote>x|<br><hr></blockquote></a><br>y</h3>', "### > x\\|  \n> ---\n\n  \ny", $options);

        // Stripped blocks inside of inline Markdown don't take it away
        $code = '<br><code>&lt;c&gt;|</code>';
        $this->assertHtmlGivesMarkdown('<h1><section><h2>x|</h2></section>' . $code . '</h1>', "x\\|\n---\n\n<br>`<c>|`\n===================", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<a href="u"><section><h2>x|</h2></section>' . $code . '</a>', "[## x\\|  \n`<c>|`](u)", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<b><section>x|<br><hr></section>' . $code . '</b>', "**x\\|  \n---\n\n<br>`<c>|`**", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<div><a><section><h2>x|</h2></section></a>' . $code . '</div>', "x\\|\n---\n\n  \n`<c>|`", $options + ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<div><b><section><h2>x|</h2></section></b>' . $code . '</div>', "x\\|\n---\n\n  \n`<c>|`", ['bold_style' => '', 'strip_tags' => true]);

        // Only where there was one
        $this->assertHtmlGivesMarkdown('<div><a><p>x</p></a><br>y</div>', "x  \ny", $options + ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<p>1 <a name="n">-</a> 5</p>', '1 - 5', $options);
        $this->assertHtmlGivesMarkdown('<p>1 <b>--</b> 5</p>', '1 -- 5', ['bold_style' => '']);
        $this->assertHtmlGivesMarkdown('<p>x <span><a name="n">--</a></span><br><code>&lt;c&gt;</code></p>', "x <span>--</span>  \n`<c>`", $options);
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

    public function testMisplacedTableContentsCannotBeSplitIntoCells(): void
    {
        $row     = '<tr><td>x</td><td>y</td></tr>';
        $table   = [new TableConverter()];
        $options = ['preserve_comments' => true];

        $this->assertHtmlGivesMarkdown('<table>' . $row . '<colgroup><code>a|&lt;b&gt;</code></colgroup></table>', "| x | y |\n|---|---|\n<code>a&#124;&#60;b&#62;</code>", [], $table);
        $this->assertHtmlGivesMarkdown('<table>' . $row . '<colgroup><col><b><code>a|&lt;b&gt;</code></b></colgroup></table>', "| x | y |\n|---|---|\n**<code>a&#124;&#60;b&#62;</code>**", [], $table);

        foreach (['colgroup', 'thead', 'tbody', 'tfoot', 'tr'] as $tag) {
            $this->assertHtmlGivesMarkdown('<table>' . $row . '<' . $tag . '><b><!--a|<c>--></b></' . $tag . '></table>', "| x | y |\n|---|---|\n**<!--a&#124;&lt;c>-->**" . ($tag === 'tr' ? '|' : ''), $options, $table);
        }

        $this->assertHtmlGivesMarkdown('<div>' . $row . '<b><!--a|<c>--></b></div>', "<div>\n\n| x | y |\n|---|---|\n\n**<!--a&#124;&lt;c>-->**</div>", $options, $table);
        $this->assertHtmlGivesMarkdown('<p>a<!--b|c--></p><table><tr><td>x</td></tr></table>', "a<!--b&#124;c-->\n\n| x |\n|---|", $options, $table);
        $this->assertHtmlGivesMarkdown('<p>a<!--b|c--></p>', 'a<!--b|c-->', $options);
        $this->assertHtmlGivesMarkdown('<table><colgroup><!--a|<b>--></colgroup>' . $row . '</table>', "<!--a&#124;&lt;b>-->| x | y |\n|---|---|", $options, $table);

        // Nothing is misplaced here, but the blank line after the table is trimmed
        $this->assertHtmlGivesMarkdown('<b>z<br><table>' . $row . '<tr><td>q</td></tr></table></b><!--a|<c>-->', "**z  \n| x | y |\n|---|---|\n| q |** <!--a&#124;&lt;c>-->", $options, $table);
        $this->assertHtmlGivesMarkdown('<table><caption><ul><tr><td>x</td><td>y</td></tr><i>e</i><!--a|<c>--></ul></caption></table>', "| x | y |\n|---|---|\n*e*<!--a&#124;&lt;c>-->", $options, $table);
        $this->assertHtmlGivesMarkdown('<table><colgroup><col></colgroup><tr><td><code>b</code></td></tr></table>', "| `b` |\n|---|", [], $table);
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
        $this->assertHtmlGivesMarkdown('<pre><code class="language-a`b">a</code></pre>', "```\na\n```");
    }

    /**
     * @dataProvider provideCodeLanguages
     */
    #[DataProvider('provideCodeLanguages')]
    public function testCodeLanguagesCanBeReadByEveryParser(string $language, string $expected): void
    {
        $this->assertHtmlGivesMarkdown('<pre><code class="language-' . $language . '">a</code></pre>', '```' . $expected . "\na\n```");
        $this->assertHtmlGivesMarkdown('<pre>```' . $language . "\na\n```</pre>", '```' . $expected . "\na\n```");
    }

    /**
     * @return iterable<array{string, string}>
     */
    public static function provideCodeLanguages(): iterable
    {
        yield ['c++', 'cpp'];
        yield ['C++', 'cpp'];
        yield ['c&#43;&#43;', 'cpp'];
        yield ['c#', 'csharp'];
        yield ['F#', 'fsharp'];
        yield ['objective-c', 'objective-c'];
        yield ['a_b', 'a_b'];
        yield ['PHP', 'PHP'];
        yield ['1c', '1c'];

        // Only the whole name is replaced
        yield ['obj-c++', ''];
        yield ['c++17', ''];
        yield ['asp.net', ''];
        yield ['.env', ''];
        yield ['a:b', ''];
        yield ['{.php}', ''];
        yield ['é', ''];
    }

    public function testTextAfterTheLanguageOfACodeBlock(): void
    {
        $this->assertHtmlGivesMarkdown("<pre>```c++ {.b}\na\n```</pre>", "```cpp\na\n```");
        $this->assertHtmlGivesMarkdown("<pre>\n<code class=\"language-c++\">```c# b\na</code>\n</pre>", "````cpp\n```c# b\na\n````");

        $subclass = new class extends PreformattedConverter {
        };
        $this->assertHtmlGivesMarkdown("<pre>```c++\na\n```</pre>", "```cpp\na\n```", [], [$subclass]);

        // A custom converter can use it for something else
        $converter = new class extends CodeConverter {
            public function convert(ElementInterface $element): string
            {
                return "```php title=\"a.php\"\na\n```";
            }
        };
        $this->assertHtmlGivesMarkdown('<pre><code>a</code></pre>', "```php title=\"a.php\"\na\n```", [], [$converter]);

        $subclass = new class extends CodeConverter {
        };
        $this->assertHtmlGivesMarkdown("<pre><b></b><code>```c++\na\n```</code></pre>", "```cpp\na\n```", [], [$subclass]);
    }

    public function testBlockquotes(): void
    {
        $this->assertHtmlGivesMarkdown('<blockquote>Something I said?</blockquote>', '> Something I said?');
        $this->assertHtmlGivesMarkdown('<blockquote><blockquote>Something I said?</blockquote></blockquote>', '> > Something I said?');
        $this->assertHtmlGivesMarkdown('<blockquote><p>Something I said?</p><p>Why, yes it was!</p></blockquote>', "> Something I said?\n> \n> Why, yes it was!");
    }

    public function testMalformedHtml(): void
    {
        $this->assertHtmlGivesMarkdown('<code><p>Some sample HTML</p></code>', '`Some sample HTML`'); // Invalid HTML, but should still work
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
        $this->assertHtmlGivesMarkdown('<!-- Test comment --><p>Test</p><!-- Test comment -->', "<!-- Test comment -->\n\nTest\n\n<!-- Test comment -->", ['preserve_comments' => true]);
    }

    public function testCommentMatchingEncodingHintIsPreserved(): void
    {
        $this->assertHtmlGivesMarkdown('<!--?xml encoding="UTF-8"--><p>café</p>', "<!--?xml encoding=\"UTF-8\"-->\n\ncafé", ['preserve_comments' => true]);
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
        $this->assertHtmlGivesMarkdown('<p>a<!-- <img src="x"> --></p>', 'a<!-- &lt;img src="x"> -->', ['preserve_comments' => true, 'strip_tags' => true]);
        $this->assertHtmlGivesMarkdown("<p>a<!--\n\n<img src=\"x\">\n\n--></p>", 'a<!-- &lt;img src="x"> -->', ['preserve_comments' => true]);
        $this->assertHtmlGivesMarkdown("<h3><!--\r<img src=\"x\">\r--></h3>", '### <!-- &lt;img src="x"> -->', ['preserve_comments' => true]);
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
        $this->assertHtmlGivesMarkdown('<!-- 1 --><!-- 2 --><p>Test</p><!-- 3 -->', "<!-- 1 -->\n\n<!-- 2 -->\n\nTest\n\n<!-- 3 -->", ['preserve_comments' => true]);
    }

    /**
     * @dataProvider provideCodeAfterTagsWhichMightStartAnHtmlBlock
     */
    #[DataProvider('provideCodeAfterTagsWhichMightStartAnHtmlBlock')]
    public function testCodeAfterTagsWhichMightStartAnHtmlBlock(string $html, string $expected): void
    {
        $html     = \str_replace('CODE', '<code>&lt;b&gt;</code>', $html);
        $expected = \str_replace('CODE', '<code>&#60;b&#62;</code>', $expected);
        $this->assertHtmlGivesMarkdown($html, $expected);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideCodeAfterTagsWhichMightStartAnHtmlBlock(): iterable
    {
        yield 'email address after a line break in the code' => ["<p><label>x<code>a\n@b.cc &lt;b&gt;</code></label></p>", '<label>x<code>a &#64;b&#46;cc &#60;b&#62;</code></label>'];
        yield 'inside of it' => ['<p><label>CODE</label></p>', '<label>CODE</label>'];
        yield 'custom element' => ['<p><x-y>CODE</x-y></p>', '<x-y>CODE</x-y>'];
        yield 'after it' => ['<p><label>a</label> b CODE</p>', '<wbr><label>a</label> b CODE'];
        yield 'on a later line' => ['<p><label>a</label><br>b<br>CODE</p>', "<wbr><label>a</label>  \nb  \nCODE"];
        yield 'after a line break' => ['<p>a<br><label>b</label>CODE</p>', "a  \n<wbr><label>b</label>CODE"];
        yield 'after whitespace' => ['<p>a<br> <label>CODE</label></p>', "a  \n <label>CODE</label>"];
        yield 'after an empty tag' => ['<p><b></b><label>CODE</label></p>', '<label>CODE</label>'];
        yield 'inside of emphasis after a line break' => ['<p>a <b>b<br><label>CODE</label></b></p>', "a **b  \n<wbr><label>CODE</label>**"];
        yield 'nested tags' => ['<p><label><span><b>CODE</b></span></label></p>', '<label><span>**CODE**</span></label>'];
        yield 'link' => ['<p><label><a href="u">CODE</a></label></p>', '<label>[CODE](u)</label>'];
        yield 'autolink' => ['<p><label>a</label> <a href="https://a.b">https://a.b</a></p>', '<label>a</label> [https://a.b](https://a.b)'];
        yield 'top level' => ['<label>a</label> CODE', '<wbr><label>a</label> CODE'];
        yield 'heading with an underline' => ['<h1><label>CODE</label></h1>', "<label>CODE</label>\n" . \str_repeat('=', 39)];
        yield 'list item' => ['<ul><li><input>CODE</li></ul>', '- <input></input>CODE'];
        yield 'nested list' => ['<ul><li><label>a</label><ul><li>b</li><li>CODE</li></ul></li></ul>', "- <wbr><label>a</label>\n    - b\n    - CODE"];
        yield 'paragraph in a nested list' => ['<ul><li><label>a</label><ul><li><p>CODE</p></li></ul></li></ul>', "- <wbr><label>a</label>\n    - CODE"];
        yield 'code block in a nested list' => ['<ul><li><label>a</label><ul><li><pre>&lt;b&gt;</pre></li></ul></li></ul>', "- <wbr><label>a</label>\n    - <pre>&#60;b&#62;</pre>"];
        yield 'list at the start of an item' => ['<ul><li>a</li><li><ul><li><label>b</label></li><li>CODE</li></ul></li></ul>', "- a\n-   - <label>b</label>\n    - CODE"];
        yield 'after an empty item' => ['<ul><li></li><li><label>b</label></li><li>CODE</li></ul>', "- \n- <label>b</label>\n- CODE"];
        yield 'blockquote' => ['<blockquote><label>CODE</label></blockquote>', '> <label>CODE</label>'];
        yield 'after a list marker' => ['<p>1. <label>CODE</label></p>', '1\\. <label>CODE</label>'];
        yield 'tag which is raw anywhere' => ['<p>a <svg>CODE</svg> <code>b</code></p>', 'a <svg>CODE</svg> `b`'];
        yield 'link which looks like a tag' => ['<p><a href="tel:123">tel:123</a> <code>&lt;b&gt;</code></p>', '[tel:123](tel:123) `<b>`'];

        // Anything else isn't affected
        yield 'code blocks after a table' => ['<table><tr><td>a</td></tr></table><pre>b</pre><p>c</p><pre>&lt;d&gt;</pre>', "<table><tr><td>a</td></tr></table>\n\n```\nb\n```\n\nc\n\n```\n<d>\n```"];
        yield 'known tag' => ['<p><span>a</span> <kbd><code>&lt;b&gt;</code></kbd></p>', '<span>a</span> <kbd>`<b>`</kbd>'];
        yield 'after text' => ['<p>a <label><code>&lt;b&gt;</code></label></p>', 'a <label>`<b>`</label>'];
        yield 'inside of a known tag' => ['<p><span><label><code>&lt;b&gt;</code></label></span></p>', '<span><label>`<b>`</label></span>'];
        yield 'inside of emphasis' => ['<p><b><label><code>&lt;b&gt;</code></label></b></p>', '**<label>`<b>`</label>**'];
        yield 'heading without an underline' => ['<h3><label><code>&lt;b&gt;</code></label></h3>', '### <label>`<b>`</label>'];
        yield 'next paragraph' => ['<p><label>a</label></p><p><code>&lt;b&gt;</code></p>', "<label>a</label>\n\n`<b>`"];
        yield 'next list item' => ['<ul><li><label>a</label></li><li><code>&lt;b&gt;</code></li></ul>', "- <label>a</label>\n- `<b>`"];
        yield 'code block after it' => ['<label>a</label><pre>&lt;b&gt;</pre>', "<wbr><label>a</label>\n\n```\n<b>\n```"];
        yield 'code block after a paragraph in an item' => ['<ul><li><label>a</label><pre>&lt;b&gt;</pre></li></ul>', "- <wbr><label>a</label>\n    \n    ```\n    <b>\n    ```"];
    }

    public function testCodeAfterALinkWithBlocksInItsTextIsNotTakenForItsDestination(): void
    {
        $this->assertHtmlGivesMarkdown('<a href="u"><p>a</p><h2>b</h2></a><code>](c)</code>', '[a<br>## b](u)<code>&#93;&#40;c&#41;</code>');
    }

    /**
     * @dataProvider provideLinksWithBlocksInTheirText
     *
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideLinksWithBlocksInTheirText')]
    public function testLinksWithBlocksInTheirTextStayLinks(string $html, string $expected, array $options = []): void
    {
        $this->assertHtmlGivesMarkdown($html, $expected, $options);
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2?: array<string, mixed>}>
     */
    public static function provideLinksWithBlocksInTheirText(): iterable
    {
        yield 'paragraphs' => ['<a href="u">a<img src="i" alt="b"><p>c</p><p>d</p></a>', "[a![b](i)c  \nd](u)"];
        yield 'paragraphs with hard breaks' => ['<a href="u"><p>a</p><p>b</p></a>', "[a\nb](u)", ['hard_break' => true]];
        yield 'line breaks' => ['<p><a href="u">a<br><br>b</a></p>', "[a  \nb](u)"];
        yield 'headings' => ['<a href="u"><h1>a</h1><h2>b</h2><h3>c</h3>d</a>', "[# a<br>## b<br>### c  \nd](u)"];
        yield 'heading and paragraph' => ['<a href="u"><h2>a</h2><p>b</p></a>', "[## a  \nb](u)"];
        yield 'heading in nested bold text' => ['<a href="u"><b><b><h2>x</h2> </b>y</b></a>', "[**## x  \ny**](u)"];
        yield 'list' => ['<a href="u"><ul><li>a</li><li>b</li></ul></a>', '[- a<br>- b](u)'];
        yield 'numbered list' => ['<a href="u"><ol><li>a</li><li>b</li></ol></a>', '[1. a<br>2. b](u)'];
        yield 'rule' => ['<a href="u">a<br><hr>b</a>', "[a<br>---  \nb](u)"];
        yield 'blockquote' => ['<a href="u">a<br><blockquote>b</blockquote></a>', '[a<br>> b](u)'];
        yield 'tag which starts an HTML block' => ['<a href="u">a<br><div>b</div></a>', '[a<br><div>b</div>](u)'];
        yield 'text which looks like a block' => ['<a href="u">a<br>- b<br>1. c</a>', '[a<br>- b<br>1. c](u)'];
        yield 'link in an ATX heading' => ['<h3><a href="u">a<p>b</p><p>c</p></a></h3>', '### [ab<br>c](u)'];
        yield 'style' => ["<a href=\"u\">a<style>\n\n#b {}\n</style></a>", '[a<style> #b {} </style>](u)'];
        yield 'script' => ["<a href=\"u\">a<script>b\n\nc</script></a>", '[a](u)'];
        yield 'bracket in a comment' => ['<a href="u">a<!-- [ --></a>', '[a<!-- &#91; -->](u)', ['preserve_comments' => true]];

        // Line breaks which don't end the paragraph are left alone
        yield 'line break' => ['<a href="u">a<br><b>b</b><br><span>c</span><br>-5</a>', "[a  \n**b**  \n<span>c</span>  \n-5](u)"];
        yield 'link without a destination' => ['<a>a<br><br>b</a>', "<a>a  \n  \nb</a>"];
    }

    /**
     * @dataProvider provideLinksWithLineBreaksAtTheirEdges
     *
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideLinksWithLineBreaksAtTheirEdges')]
    public function testLineBreaksAtTheEdgesOfLinksGoOutsideOfThem(string $html, string $expected, array $options = []): void
    {
        $this->assertHtmlGivesMarkdown($html, $expected, $options);
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2?: array<string, mixed>}>
     */
    public static function provideLinksWithLineBreaksAtTheirEdges(): iterable
    {
        yield 'at the end' => ['<p><a href="u">a<br></a>b</p>', "[a](u)  \nb"];
        yield 'at the start' => ['<p>a<a href="u"><br>b</a></p>', "a  \n[b](u)"];
        yield 'at both ends' => ['<p>a <a href="u"> <br> b <br> </a> c</p>', "a   \n[ b ](u)  \n c"];
        yield 'at the end with hard breaks' => ['<p><a href="u">a<br></a>b</p>', "[a](u)\nb", ['hard_break' => true]];
        yield 'at the start with hard breaks' => ['<p>a<a href="u"><br>b</a></p>', "a\n[b](u)", ['hard_break' => true]];
        yield 'more than one' => ['<p>a<a href="u"><br><br>b<br><br></a>c</p>', "a  \n[b](u)  \nc"];
        yield 'more than one with hard breaks' => ['<p>a<a href="u"><br><br>b<br><br></a>c</p>', "a\n[b](u)\nc", ['hard_break' => true]];
        yield 'next to others' => ['<p>a<br><a href="u"><br>b<br></a><br>c</p>', "a  \n[b](u)  \nc"];
        yield 'next to another link' => ['<p><a href="u">a<br></a><a href="v"><br>b</a></p>', "[a](u)  \n[b](v)"];
        yield 'nothing else in the link' => ['<p>a<a href="u"><br></a>b</p>', "a[](u)  \nb"];
        yield 'after an image' => ['<p><a href="u"><img src="i" alt="a"><br></a>b</p>', "[![a](i)](u)  \nb"];
        yield 'autolink' => ['<p><a href="https://e.com">https://e.com<br></a>b</p>', "<https://e.com>  \nb"];
        yield 'title' => ['<p><a href="u" title="t">a<br></a>b</p>', "[a](u \"t\")  \nb"];

        // Whatever comes after it starts a line
        yield 'list marker' => ['<p><a href="u">a<br></a>- b</p>', "[a](u)  \n\\- b"];
        yield 'list marker in an item' => ['<ul><li><a href="u">a<br></a>1. b</li></ul>', "- [a](u)  \n    1\\. b"];
        yield 'heading underline' => ['<p><a href="u">a<br></a>===</p>', "[a](u)  \n\\==="];
        yield 'heading underline in a list item' => ['<ul><li><a href="u">a<br></a>--</li></ul>', "- [a](u)  \n    \\--"];
        yield 'heading underline outside of a paragraph' => ['<a href="u">a<br></a>===', "[a](u)  \n\\==="];

        yield 'heading underline before a link' => ['<p>a<br>===<a href="u"><br>b</a></p>', "a  \n\\===  \n[b](u)"];
        yield 'text which looks like a link definition' => ['<p>a<a href="u"><br>b</a> [c]: d</p>', "a  \n[b](u) \\[c\\]&#58; d"];
        yield 'end of bold text' => ['<p><b><a href="u">a<br></a></b>b</p>', "**[a](u)**  \nb"];
        yield 'start of bold text' => ['<p>a<b><i><a href="u"><br>b</a></i></b></p>', "a  \n***[b](u)***"];
        yield 'edges of bold text in an ATX heading' => ['<h3>a<b><a href="u"><br>b<br></a></b>c</h3>', '### a<br>**[b](u)**<br>c'];
        yield 'end of a kept tag' => ['<p><span><a href="u">a<br></a></span>b</p>', "<span>[a](u)</span>  \nb"];
        yield 'comments in the link' => ['<p>a<a href="u"><!-- b --><br>c<br><!-- d --></a>e</p>', "a  \n[c](u)  \ne"];
        yield 'before a kept comment' => ['<p><a href="u">a<br></a><!-- b --><b>c</b></p>', "[a](u)<!-- b -->  \n**c**", ['preserve_comments' => true]];
        yield 'code' => ['<p><a href="u_v">a<br></a><code>b_c</code></p>', "[a](u_v)  \n`b_c`"];

        // It would end the emphasis or heading, or have no effect
        yield 'in bold text' => ['<p><b>a<a href="u"><br>b<br></a>c</b></p>', "**a  \n[b](u)  \nc**"];
        yield 'after another in bold text' => ['<p><b>a<br><a href="u"><br>b</a></b></p>', "**a  \n[b](u)**"];
        yield 'after another in a heading' => ['<h1>a<br><a href="u"><br>b</a></h1>', "a  \n[b](u)\n=========="];
        yield 'ATX heading' => ['<h3>a<a href="u"><br>b<br></a>c</h3>', '### a<br>[b](u)<br>c'];
        yield 'edges of a paragraph' => ['<p><a href="u"><br>a<br></a></p>', '[a](u)'];
        yield 'edges of a list item' => ['<ul><li><a href="u"><br>a<br></a></li><li>b</li></ul>', "- [a](u)\n- b"];
        yield 'before a nested list' => ["<ul><li><a href=\"u\">a<br></a>\n<ul><li>b</li></ul></li></ul>", "- [a](u)\n    - b"];
        yield 'before a kept tag' => ['<ul><li><a href="u">a<br></a><div>b</div></li></ul>', '- [a](u)<div>b</div>'];

        yield 'before a comment and a nested list' => ['<ul><li><a href="u">a<br></a><!-- b --><ul><li>c</li></ul></li></ul>', "- [a](u)\n    - c"];
        yield 'start of a kept tag in a paragraph' => ['<p><span><a href="u"><br>a</a></span></p>', '<span>[a](u)</span>'];
        yield 'after an empty tag in a kept tag' => ['<p><span><i><b> </b></i><code></code><a href="u"><br>a</a></span></p>', '<span> [a](u)</span>'];
        yield 'before an empty tag and another' => ['<p><a href="u">a<br></a><b> </b><br>b</p>', "[a](u)   \nb"];
        yield 'before an empty tag and a nested list' => ['<ul><li><a href="u">a<br></a><b> </b><ul><li>b</li></ul></li></ul>', "- [a](u)\n    - b"];
        yield 'after another in a tag' => ['<p>a<b><br></b><a href="u"><br>b</a></p>', "a  \n[b](u)"];
        yield 'before another in a tag' => ['<p><a href="u">a<br></a><b><br></b>b</p>', "[a](u)  \nb"];
        yield 'before another in nested tags' => ['<p><a href="u">a<br></a><span><b><br></b></span>b</p>', "[a](u)<span>  \n</span>b"];
        yield 'before a removed tag and another' => ['<p><a href="u">a<br></a><i>x</i><br>b</p>', "[a](u)  \nb", ['remove_nodes' => 'i']];
        yield 'in a removed tag' => ['<p>a<i>b<a href="u">c<br></a></i>d</p>', 'ad', ['remove_nodes' => 'i']];
        yield 'removed line break' => ['<p>a<a href="u"> <br>b</a></p>', 'a[ b](u)', ['remove_nodes' => 'br']];
        yield 'removed link' => ['<p>a<a href="u"><br>b<br></a>c</p>', 'ac', ['remove_nodes' => 'a']];
        yield 'preformatted code' => ['<pre>a<a href="u"><br><br>b</a></pre>', "```\na\n\nb\n```"];

        // These are between other things in the link
        yield 'icon above the text' => ['<p><a href="u"><span class="i"></span><br>a</a></p>', "[<span class=\"i\"></span>  \na](u)"];
        yield 'icon below the text' => ['<p><a href="u">a<br><span class="i"></span></a> b</p>', "[a  \n<span class=\"i\"></span>](u) b"];

        // These aren't line breaks
        yield 'blocks' => ['<a href="u"><p>a</p></a><a href="v"><p>b</p></a>', '[a](u)[b](v)'];
        yield 'blocks with hard breaks' => ['<a href="u"><p>a</p></a><a href="v"><p>b</p></a>', '[a](u)[b](v)', ['hard_break' => true]];
        yield 'empty heading with hard breaks' => ['<p>a<a href="u"><h3></h3></a>b</p>', 'a[](u)b', ['hard_break' => true]];
        yield 'line feeds' => ["<p>a<a href=\"u\">\nb\n</a>c</p>", 'a[ b ](u)c'];
    }

    public function testLineBreaksOfOtherConvertersStayInLinks(): void
    {
        $custom   = new class implements ConverterInterface {
            public function convert(ElementInterface $element): string
            {
                return ' / ';
            }

            /**
             * @return string[]
             */
            public function getSupportedTags(): array
            {
                return ['br'];
            }
        };
        $extended = new class extends HardBreakConverter {
            public function convert(ElementInterface $element): string
            {
                return ' / ';
            }
        };

        foreach ([$custom, $extended] as $lineBreakConverter) {
            $converter = new HtmlConverter();
            $converter->getEnvironment()->addConverter($lineBreakConverter);

            $this->assertSame('[a / ](u)', $converter->convert('<p><a href="u">a<br></a></p>'));
            $this->assertSame('c[ / a /  / ](u)b', $converter->convert('<p>c<a href="u"><br>a<br><br></a>b</p>'));
        }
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

    /**
     * @dataProvider provideContentAfterKeptBlocks
     *
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideContentAfterKeptBlocks')]
    public function testKeptBlocksEndBeforeWhatFollows(string $html, string $expected, array $options = [], bool $hasTableConverter = false): void
    {
        $this->assertHtmlGivesMarkdown($html, $expected, $options, $hasTableConverter ? [new TableConverter()] : []);
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2?: array<string, mixed>, 3?: bool}>
     */
    public static function provideContentAfterKeptBlocks(): iterable
    {
        yield 'text' => ['<div>a</div>b <b>c</b>', "<div>a</div>\n\nb **c**"];
        yield 'paragraphs' => ['<div>a</div><p>b</p><p><code>&lt;c&gt;</code></p>', "<div>a</div>\n\nb\n\n`<c>`"];
        yield 'heading' => ['<div>a</div><h3>b</h3>', "<div>a</div>\n\n### b"];
        yield 'list item' => ['<ul><li><div>a</div>b</li><li><div>c</div></li></ul>', "- <div>a</div>\n    \n    b\n- <div>c</div>"];
        yield 'blockquote' => ['<blockquote><div>a</div>b</blockquote>', "> <div>a</div>\n> \n> b"];
        yield 'nested blocks' => ['<div><div>a</div><div>b</div></div>c', "<div><div>a</div><div>b</div></div>\n\nc"];
        yield 'nested block on a new line' => ['<div>a<br><div>b</div>c</div>d', "<div>a  \n<div>b</div>\nc</div>\n\nd"];
        yield 'heading with an underline' => ['<h1><div>a</div>b</h1>', "<div>a</div>\nb\n=============="];
        yield 'comment' => ['<!-- a --><p>b</p>', "<!-- a -->\n\nb", ['preserve_comments' => true]];
        yield 'comment after a line break' => ['<p>a<br><!-- b -->c <code>&lt;d&gt;</code></p>', "a  \n<wbr><!-- b -->c `<d>`", ['preserve_comments' => true]];
        yield 'comment at the end of a stripped tag' => ['<html><head><!-- a --></head><body>b</body></html>', "<!-- a -->\n\nb", ['preserve_comments' => true, 'strip_tags' => true]];
        yield 'code block kept as HTML in a heading' => ['<h1><pre>a</pre>b</h1><p><code>&lt;c&gt;</code></p>', "<pre>a</pre>\nb\n==============\n\n`<c>`"];
        yield 'comment before a line break' => ['<!-- a --><br><pre>&lt;b&gt;</pre>', "<!-- a -->\n\n  \n\n```\n<b>\n```", ['preserve_comments' => true]];
        yield 'paragraphs in an unknown tag' => ['<x-y><p>a</p><p><code>&lt;b&gt;</code></p></x-y>', "<x-y>a\n\n<code>&#60;b&#62;</code>\n\n</x-y>"];
        yield 'code after an unknown tag with a block in it' => ['<x-y><p>a</p></x-y><p>1. <code>&lt;b&gt;</code></p><p><code>&lt;c&gt;</code></p>', "<x-y>a\n\n</x-y>\n\n1\\. <code>&#60;b&#62;</code>\n\n`<c>`"];
        yield 'code after a block when an earlier one stays open' => ['<p><b>x<br><div>a</div></b></p><div>b</div><code>&lt;c&gt;</code>', "**x  \n<div>a</div>**\n\n<div>b</div>\n\n<code>&#60;c&#62;</code>"];
        yield 'code in a paragraph after a block' => ['<div>a</div><p>b <code>&lt;c&gt;</code></p><p><code>&lt;d&gt;</code></p>', "<div>a</div>\n\nb <code>&#60;c&#62;</code>\n\n`<d>`"];
        yield 'code blocks in a stripped tag in bold text' => ['<b><div><pre>a</pre><pre>b</pre></div></b><pre>c</pre>', "**<pre>a</pre><pre>b</pre>** \n\n```\nc\n```", ['strip_tags' => true]];
        yield 'code blocks in a list in bold text' => ['<b><ul><li><pre>a</pre><pre>b</pre></li></ul></b><pre>c</pre>', "**- <pre>a</pre><pre>b</pre>** \n\n```\nc\n```"];
        yield 'code after a block and a removed list' => ['<div>a</div><ul><li>b</li></ul><code>&lt;c&gt;</code>', "<div>a</div>\n\n<code>&#60;c&#62;</code>", ['remove_nodes' => 'ul']];
        yield 'code after a block and a removed table' => ['<div>a</div><table><tr><td>b</td></tr></table>c <code>&lt;d&gt;</code>', "<div>a</div>\n\nc <code>&#60;d&#62;</code>", ['remove_nodes' => 'table'], true];
        yield 'code in a list after a block' => ['<div>a</div><ul><li><code>&lt;b&gt;</code></li></ul>', "<div>a</div>\n\n- `<b>`"];
        yield 'table inside of a block' => ['<div><h2>a</h2><table><tr><td>b</td></tr></table><p>c <a href="u">d</a></p></div>', "<div>a\n-\n\n<table><tr><td>b</td></tr></table>\n\nc [d](u)\n\n</div>"];
        yield 'whole document' => ['<html><head><title>a</title><style>b {}</style></head><body><p>c</p><p><code>&lt;d&gt;</code></p></body></html>', "<title>a</title>\n<style>b {}</style>\n</head><body>c\n\n`<d>`"];
        yield 'whole document with attributes' => ['<html lang="en"><head><title>a</title></head><body class="b"><p>c</p><p><code>&lt;d&gt;</code></p></body></html>', "<wbr><html lang=\"en\"><head>\n<title>a</title>\n</head><body class=\"b\">c\n\n`<d>`"];
        yield 'header row with a pipe in code' => ['<table><tr><th><code>a|&lt;b&gt;</code></th></tr><tr><td><code>c|&lt;d&gt;</code></td></tr></table>', "| <code>a&#124;&#60;b&#62;</code> |\n|---|\n| `c\\|<d>` |", [], true];

        // Nothing has to be added where the line ends anyway, or where nothing could be started
        yield 'line break' => ['<div>a</div><br>b', "<div>a</div>  \nb"];
        yield 'nothing' => ['<p>a</p><div>b</div>', "a\n\n<div>b</div>"];
        yield 'unknown tag without any code' => ['<p><label>a</label> b</p>', '<label>a</label> b'];
        yield 'emphasis' => ['<b><div>a</div>b</b>', '**<div>a</div>b**'];
        yield 'link' => ['<a href="u"><div>a</div>b</a>', '[<div>a</div>b](u)'];
        yield 'heading without an underline' => ['<h3><div>a</div>b</h3>', '### <div>a</div>b'];
    }

    public function testDeleteBlankP(): void
    {
        $this->assertHtmlGivesMarkdown('<p></p>', '');
        $this->assertHtmlGivesMarkdown('<p></p>', '', ['strip_tags' => true]);
    }

    public function testDivs(): void
    {
        $this->assertHtmlGivesMarkdown('<div>Hello</div><div>World</div>', "<div>Hello</div>\n\n<div>World</div>");
        $this->assertHtmlGivesMarkdown('<div>Hello</div><div>World</div>', "Hello\n\nWorld", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown("<div>Hello</div>\n<div>World</div>", "Hello\n\nWorld", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<p>Paragraph</p><div>Hello</div><div>World</div>', "Paragraph\n\nHello\n\nWorld", ['strip_tags' => true]);
    }

    public function testStrippedBlocksKeepTheirTextApart(): void
    {
        $this->assertHtmlGivesMarkdown('<section>Hello</section><section>World</section>', "Hello\n\nWorld", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<article>Hello</article>World', "Hello\n\nWorld", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<section><p>Hello</p></section><section><section>World</section></section>!', "Hello\n\nWorld\n\n!", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<dl><dt>Term</dt><dd>Description</dd></dl>', "Term\n\nDescription", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<table><tr><th>Name</th><th>Level</th></tr><tr><td>Alice</td><td>120</td></tr></table>Total', "Name\n\nLevel\n\nAlice\n\n120\n\nTotal", ['strip_tags' => true]);

        // Blocks without text add nothing
        $this->assertHtmlGivesMarkdown('Hello <section></section>World', 'Hello World', ['strip_tags' => true]);

        // Inline elements still run on
        $this->assertHtmlGivesMarkdown('<span>Hello</span><span>World</span>', 'HelloWorld', ['strip_tags' => true]);
    }

    public function testStrippedBlocksKeepTheirTextApartFromWhatIsBeforeThem(): void
    {
        $options = ['strip_tags' => true];
        $this->assertHtmlGivesMarkdown('<div>Hello<div>World</div></div>', "Hello\n\nWorld", $options);
        $this->assertHtmlGivesMarkdown('<div>Hello <b>big</b><section>World</section></div>', "Hello **big**\n\nWorld", $options);
        $this->assertHtmlGivesMarkdown('<ul><li>Hello<div>World</div></li><li>!</li></ul>', "- Hello\n    \n    World\n- !", $options);
        $this->assertHtmlGivesMarkdown('<blockquote>Hello<div>World</div></blockquote>', "> Hello\n> \n> World", $options);

        // The block can be the first thing in other stripped tags
        $this->assertHtmlGivesMarkdown('<div>Hello<span><div><div>World</div></div></span></div>', "Hello\n\nWorld", $options);

        // Its text starts a paragraph, so what looks like a list marker there is escaped
        $this->assertHtmlGivesMarkdown('<div>Hello<div>- World</div></div>', "Hello\n\n\\- World", $options);

        // Only a space fits on one line
        $this->assertHtmlGivesMarkdown('<a href="u">Hello<div>World</div></a>', '[Hello World](u)', $options);
        $this->assertHtmlGivesMarkdown('<a href="u">Hello <div>World</div></a>', '[Hello World](u)', $options);
        $this->assertHtmlGivesMarkdown('<table><tr><td>Hello<div>World</div></td></tr></table>', "| Hello World |\n|---|", $options, [new TableConverter()]);

        // Nothing is added where they're already apart, or without any text
        $this->assertHtmlGivesMarkdown('<ul><li>Hello<br><div>World</div></li></ul>', "- Hello  \n    World", $options);
        $this->assertHtmlGivesMarkdown('<div>Hello<br> <section>World</section></div>', "Hello  \n World", $options);
        $this->assertHtmlGivesMarkdown('<div>Hello<div><p>World</p></div></div>', "Hello\n\nWorld", $options);
        $this->assertHtmlGivesMarkdown('<div>Hello<div><ul><li>World</li></ul></div></div>', "Hello\n\n- World", $options);
        $this->assertHtmlGivesMarkdown('<ul><li><div>Hello</div></li></ul>', '- Hello', $options);
        $this->assertHtmlGivesMarkdown('<a href="u">Hello<div> World</div></a>', '[Hello World](u)', $options);
        $this->assertHtmlGivesMarkdown('<b>Hello<br><div>World</div></b>', "**Hello  \nWorld**", $options);
        foreach (['', '<span></span>', '<section><b></b></section>'] as $empty) {
            $this->assertHtmlGivesMarkdown('<div>Hello<section>' . $empty . '</section>World</div>', 'HelloWorld', $options);
            $this->assertHtmlGivesMarkdown('<a href="u">Hello<div>' . $empty . '</div></a>', '[Hello](u)', $options);
            $this->assertHtmlGivesMarkdown('<h2>Hello<section>' . $empty . '</section></h2>', "Hello\n-----", $options);
        }

        $this->assertHtmlGivesMarkdown('<div>Hello<section> </section>World</div>', 'Hello World', $options);
        $this->assertHtmlGivesMarkdown("<div>Hello<section>\n<aside>Ad</aside>\n</section>World</div>", 'Hello World', $options + ['remove_nodes' => 'aside']);
        $this->assertHtmlGivesMarkdown('<a href="u">Hello<section> </section></a>', '[Hello](u)', $options);
        $this->assertHtmlGivesMarkdown('<h2>Hello<section> </section></h2>', "Hello\n-----", $options);

        // A converter for something in the block can replace what's before that
        $converter = new class extends DefaultConverter implements PreConverterInterface {
            public function preConvert(ElementInterface $element): void
            {
                $previous = null;
                $block    = $element->getParent();
                $parent   = $block !== null ? $block->getParent() : null;
                foreach ($parent !== null ? $parent->getChildren() : [] as $child) {
                    if ($block !== null && $child->equals($block) && $previous !== null) {
                        $previous->setFinalMarkdown(\rtrim($previous->getValue()));
                    }

                    $previous = $child;
                }
            }

            /**
             * @return string[]
             */
            public function getSupportedTags(): array
            {
                return ['mark'];
            }
        };
        $this->assertHtmlGivesMarkdown('<div>Hello <figure><mark></mark></figure>World</div>', 'Hello World', $options, [$converter]);

        // Scripts and styles don't break up the text around them
        $this->assertHtmlGivesMarkdown('<div>Hello<script>World</script>!</div>', 'HelloWorld!', $options);

        // The tags are kept otherwise
        $this->assertHtmlGivesMarkdown('<ul><li>Hello<div>World</div></li></ul>', '- Hello<div>World</div>');
    }

    public function testNothingIsPutBeforeABlockWithACustomConverter(): void
    {
        $converter = new class extends DefaultConverter {
            public function convert(ElementInterface $element): string
            {
                return '| ' . \rtrim($element->getValue()) . ' ';
            }

            /**
             * @return string[]
             */
            public function getSupportedTags(): array
            {
                return ['td'];
            }
        };
        $this->assertHtmlGivesMarkdown('<table><tr><td>a</td><td>b</td></tr></table>', '| a | b', ['strip_tags' => true], [$converter]);
        $this->assertHtmlGivesMarkdown('<div>Hello<td><section>World</section></td></div>', 'Hello| World', ['strip_tags' => true], [$converter]);

        $converter = new class extends DivConverter {
            public function convert(ElementInterface $element): string
            {
                return $element->getAttribute('class') === 'inline' ? $element->getValue() : parent::convert($element);
            }
        };
        $this->assertHtmlGivesMarkdown('<section>Hello <div class="inline">big</div> World</section>', 'Hello big World', ['strip_tags' => true], [$converter]);
    }

    public function testStrippedTableCellsKeepBlockMarkersLiteral(): void
    {
        $html = '<table><tr><td>Name</td><td>---</td><td>- item</td><td><span>1. item</span></td><td><hr></td></tr></table>';

        $this->assertHtmlGivesMarkdown($html, "Name\n\n&#45;--\n\n\\- item\n\n1\\. item\n\n---", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<section>Hello</section>+ item', "Hello\n\n\\+ item", ['strip_tags' => true]);
    }

    public function testStrippedBlocksInsideLinks(): void
    {
        $this->assertHtmlGivesMarkdown('<a href="u"><section>Hello</section>World</a>', '[Hello World](u)', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<a href="u"><section>Hello</section></a>', '[Hello](u)', ['strip_tags' => true]);

        // What follows can be outside of an element around the block
        $this->assertHtmlGivesMarkdown('<a href="u"><ins><section>Hello</section></ins>World</a>', '[Hello World](u)', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<a href="u"><ins><section>Hello</section></ins></a>World', '[Hello](u)World', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<a href="u"><ins><section>Hello </section></ins>World</a>', '[Hello World](u)', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<a href="u"><section>Hello </section>World</a>', '[Hello World](u)', ['strip_tags' => true]);
    }

    public function testBlankLinesInsideStrippedBlocksAreKept(): void
    {
        $options = ['strip_tags' => true];
        $this->assertHtmlGivesMarkdown('<p><header><h3>Title</h3></header>text</p>', "### Title\n\ntext", $options);
        $this->assertHtmlGivesMarkdown('<p><section><h1>Title</h1> </section>text</p>', "Title\n=====\n\ntext", $options);
        $this->assertHtmlGivesMarkdown('<p><section><p>a</p></section>b</p>', "a\n\nb", $options);

        // Even inside of links and emphasis
        $this->assertHtmlGivesMarkdown('<a href="u"><section><p>a</p></section>b</a>', "[a  \nb](u)", $options);
        $this->assertHtmlGivesMarkdown('<a href="http://a.b/"><section><p>http://a.b/</p></section></a>', '<http://a.b/>', $options);
        $this->assertHtmlGivesMarkdown('<b><header><h1>a</h1></header><section><p>b</p></section><ul><li>c</li></ul></b>', "**a\n=\n\nb\n\n- c**", $options);
        $this->assertHtmlGivesMarkdown('<b><section>a<br><div><pre>b</pre></div></section>c</b><pre>d</pre>', "**a  \n<pre>b</pre>\n\nc**\n\n```\nd\n```", $options);

        // Neither is a single line break lost, which can end HTML or start a heading
        $this->assertHtmlGivesMarkdown("<p><section><pre>a\n```\nb</pre></section><em>c</em></p>", "<pre>a&#10;&#96;&#96;&#96;&#10;b</pre>\n*c*", $options);
        $this->assertHtmlGivesMarkdown('<p><section>a<br></section><section><h3>b</h3></section></p>', "a  \n### b", $options);

        // Anchors aren't output as links
        $this->assertHtmlGivesMarkdown('<a name="top"><header><h2>Title</h2></header>text</a>', "Title\n-----\n\ntext", $options + ['strip_placeholder_links' => true]);
        $this->assertHtmlGivesMarkdown('<a name="top"><section><p>a</p></section><section><p>b</p></section></a>', "a\n\nb", $options + ['strip_placeholder_links' => true]);

        // Text would otherwise be another cell, which isn't shown
        $table = '<table><tr><td>x</td></tr><tr><td>y</td></tr></table>';
        $this->assertHtmlGivesMarkdown('<p><figure>' . $table . '</figure>text</p>', "| x |\n|---|\n| y |\n\ntext", $options, [new TableConverter()]);
        $this->assertHtmlGivesMarkdown('<a href="u"><figure>' . $table . '</figure>text</a>', "[| x |<br>|---|<br>| y |  \ntext](u)", $options, [new TableConverter()]);
        $this->assertHtmlGivesMarkdown('<p><section>x|</section>text</p>', 'x\\| text', $options);
    }

    public function testSpaceAfterStrippedBlocksInsideEmphasis(): void
    {
        $options = ['strip_tags' => true];
        $this->assertHtmlGivesMarkdown('<b><section>Hello</section></b>World', '**Hello** World', $options);
        $this->assertHtmlGivesMarkdown('<i><b><section>Hello</section></b></i>World', '***Hello*** World', $options);
        $this->assertHtmlGivesMarkdown('<a href="u"><b><section>Hello</section></b>World</a>', '[**Hello** World](u)', $options);
        $this->assertHtmlGivesMarkdown('<b><section>Hello</section></b>World', 'Hello World', $options + ['bold_style' => '']);

        // Only where one is needed
        $this->assertHtmlGivesMarkdown('<b><section>Hello</section></b> World', '**Hello** World', $options);
        $this->assertHtmlGivesMarkdown('<p><section>Hello</section> World</p>', 'Hello World', $options);
        $this->assertHtmlGivesMarkdown('<b><section>Hello</section></b>', '**Hello**', $options);
        $this->assertHtmlGivesMarkdown('<a href="u"><b><section>Hello</section></b></a>World', '[**Hello**](u)World', $options);

        // These spaces are left out before a block
        $this->assertHtmlGivesMarkdown('<a href="u"><section>Hello</section> <p>World</p></a>', '[Hello World](u)', $options);
        $this->assertHtmlGivesMarkdown('<a href="u"><b><section>Hello</section></b> <p>World</p></a>', '[**Hello** World](u)', $options);
        $this->assertHtmlGivesMarkdown("<a href=\"u\"><section>Hello</section>\n&nbsp;\n<div>World</div></a>", '[Hello World](u)', $options);
        $this->assertHtmlGivesMarkdown('<a href="u"><b><section>Hello</section></b> &nbsp;<div>World</div></a>', '[**Hello** World](u)', $options);
        $this->assertHtmlGivesMarkdown('<b><section>Hello</section> &#x3000;<div>World</div></b>', '**Hello World**', $options);
    }

    public function testStrippedDivsAtTheEndOfHeadings(): void
    {
        $options = ['strip_tags' => true];
        $this->assertHtmlGivesMarkdown('<h1><div>Title</div></h1><p>x</p>', "Title\n=====\n\nx", $options);
        $this->assertHtmlGivesMarkdown('<h2>My <div>Title</div></h2>', "My Title\n--------", $options);
        $this->assertHtmlGivesMarkdown("<h1>\n<div>Title</div>\n</h1>", "Title\n=====", $options);
        $this->assertHtmlGivesMarkdown('<h1><div><section><div>Title</div></section></div></h1>', "Title\n=====", $options);
        $this->assertHtmlGivesMarkdown('<h1><div>Title<br></div></h1>', "Title  \n=======", $options);
        $this->assertHtmlGivesMarkdown('<h1>Title<div></div></h1>', "Title\n=====", $options);
        $this->assertHtmlGivesMarkdown('<h1><div>Title</div></h1><p>x</p>', "# Title\n\nx", $options + ['header_style' => 'atx']);

        // Anything after the div still has to be kept apart from it
        $this->assertHtmlGivesMarkdown('<h1><div>My</div>Title</h1>', "My\n\nTitle\n=========", $options);
        $this->assertHtmlGivesMarkdown('<h1><div>Title</div><ul><li>a</li></ul></h1>', "Title\n\n- a\n\n\n============", $options);
        $this->assertHtmlGivesMarkdown('<h1><a name="top"><div>My</div></a>Title</h1>', "<a name=\"top\">My\n\n</a>Title\n===========================", $options);

        // Code and comments kept as HTML still end their line, whatever another converter adds after them
        $converter = new class implements ConverterInterface {
            public function convert(ElementInterface $element): string
            {
                return '==' . $element->getValue() . '==';
            }

            /**
             * @return string[]
             */
            public function getSupportedTags(): array
            {
                return ['mark'];
            }
        };
        $this->assertHtmlGivesMarkdown('<h3><mark><div><pre>a</pre></div></mark></h3>', "### ==<pre>a</pre>\n\n==", $options, [$converter]);
        $this->assertHtmlGivesMarkdown('<h3><mark><div>a<!--b--></div></mark></h3>', "### ==a<!--b-->\n\n==", $options + ['preserve_comments' => true], [$converter]);
    }

    public function testSpacesFromStrippedBlocksDoNotMakeLinkDefinitions(): void
    {
        $options = ['strip_tags' => true];
        $this->assertHtmlGivesMarkdown('<p><a href="u">a</a> <section>b]</section>: c</p>', '[a](u) b\\] &#58; c', $options);
        $this->assertHtmlGivesMarkdown('<a href="u"><section>[a]</section>: c</a>', '[\\[a\\] &#58; c](u)', $options);
        $this->assertHtmlGivesMarkdown('<a href="u"><span>[a] </span>: c</a>', '[\\[a\\] &#58; c](u)', $options);
        $this->assertHtmlGivesMarkdown('<section>x</section><b> </b><i> </i><a href="u">a</a> b]: c', "x\n\n  [a](u) b\\]&#58; c", $options);
        $this->assertHtmlGivesMarkdown('<section>x</section>y <a href="u">a</a> b]: c', "x\n\ny [a](u) b\\]: c", $options);
    }

    public function testSpacesAfterStrippedBlocks(): void
    {
        $options = ['strip_tags' => true];
        $this->assertHtmlGivesMarkdown('<section>Hello</section> 1. item', "Hello\n\n1\\. item", $options);
        $this->assertHtmlGivesMarkdown('<section>Hello</section> - item', "Hello\n\n\\- item", $options);
        $this->assertHtmlGivesMarkdown('<table><tr><td>Name</td><td> <span>- item</span></td></tr></table>', "Name\n\n\\- item", $options);

        // There can be a line break in between
        $this->assertHtmlGivesMarkdown("<header>Hi</header>\n<br>\n2. two", "Hi\n\n  \n2\\. two", $options);
        $this->assertHtmlGivesMarkdown('<section>Hello</section><b> </b>2. item', "Hello\n\n 2\\. item", $options);
        $this->assertHtmlGivesMarkdown('<section>Hello</section><br><section><section> - item</section></section>', "Hello\n\n  \n\\- item", $options);

        // Which can also be at the start of an element around it
        $this->assertHtmlGivesMarkdown('<section>Hello</section><span><b> </b>1. item</span>', "Hello\n\n 1\\. item", $options);
        $this->assertHtmlGivesMarkdown('<section>Hello</section><section><br>2. two</section>', "Hello\n\n  \n2\\. two", $options);
        $this->assertHtmlGivesMarkdown("<header>Hi</header>\n<main>\n <br>\n <section>\n  <div>\n   <nav>\n    <article>\n     World</article></nav></div></section></main>", "Hi\n\n  \nWorld", $options);
        $this->assertHtmlGivesMarkdown('foo <span><b> </b>- a</span>', 'foo  - a', $options);

        // The whitespace between nested blocks would otherwise add up to an indented code block
        $html = "<div>Hello</div>\n<div>\n  <section>\n    <article>\n      <div>\n        World\n      </div>\n    </article>\n  </section>\n</div>";
        $this->assertHtmlGivesMarkdown($html, "Hello\n\nWorld", $options);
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
        $this->assertHtmlGivesMarkdown('<div>Thanks<br>--<br>Colin</div>', "<div>Thanks  \n&#45;-  \nColin</div>");
        $this->assertHtmlGivesMarkdown('<address>Thanks<br>=<br>Colin</address>', "<address>Thanks  \n=  \nColin</address>");
        $this->assertHtmlGivesMarkdown('<p><u>Foo<br>Bar</u><br>=</p>', "<u>Foo  \nBar</u>  \n\\=");
        $this->assertHtmlGivesMarkdown('<ul><li>Foo<br>- </li></ul>', "- Foo  \n    \\-");
        $this->assertHtmlGivesMarkdown('<ul><li>Foo<br>- Bar</li></ul>', "- Foo  \n    \\- Bar");
        $this->assertHtmlGivesMarkdown('Foo<br />* Bar', "Foo  \n\\* Bar");
        $this->assertHtmlGivesMarkdown("<p>123456789) Foo and 1234567890) Bar!</p>\n<p>1. Platz in 'Das große Backen'</p>", "123456789\\) Foo and 1234567890) Bar!\n\n1\\. Platz in 'Das große Backen'");
        $this->assertHtmlGivesMarkdown("<p>\n  1. Foo\n</p>", ' 1\. Foo');
        $this->assertHtmlGivesMarkdown('<p>Foo<br> 1) Bar</p>', "Foo  \n 1\\) Bar");
        $this->assertHtmlGivesMarkdown("<p>\n  # Foo\n</p>", ' \# Foo');
        $this->assertHtmlGivesMarkdown('<p>Foo<br> ###### Bar</p>', "Foo  \n \\###### Bar");
        $this->assertHtmlGivesMarkdown('<p>Foo<br> #</p>', "Foo  \n \\#");
        $this->assertHtmlGivesMarkdown('<blockquote> # Foo</blockquote>', '> \# Foo');
        $this->assertHtmlGivesMarkdown('<ul><li> ## Foo</li></ul>', '- \## Foo');
        $this->assertHtmlGivesMarkdown('<p> #Foo and ####### Bar</p>', ' #Foo and ####### Bar');
        $this->assertHtmlGivesMarkdown('<ul><li>Foo<br> # Bar</li></ul>', "- Foo  \n     \\# Bar");
        $this->assertHtmlGivesMarkdown('<blockquote>Foo<br> # Bar</blockquote>', "> Foo  \n>  \\# Bar");
        $this->assertHtmlGivesMarkdown('<div> # Foo</div>', '\# Foo', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<div> # Foo</div>', '<div> # Foo</div>');
        $this->assertHtmlGivesMarkdown('<p>Foo <b>Bar</b> # Baz</p>', 'Foo **Bar** # Baz');
        $this->assertHtmlGivesMarkdown('<h2> # Foo</h2>', " \\# Foo\n-------");
        $this->assertHtmlGivesMarkdown('<p>Foo</p> # Bar', "Foo\n\n \\# Bar");
        $this->assertHtmlGivesMarkdown('<p>Foo<br><b> </b><i> </i> 1. Bar</p>', "Foo  \n   1\\. Bar");
        $this->assertHtmlGivesMarkdown('<p>Foo<br><b> </b><i> </i> # Bar</p>', "Foo  \n   \\# Bar");
        $this->assertHtmlGivesMarkdown('<section><span> # Foo</span></section>', '<section><span> # Foo</span></section>');
        // Headings and nested lists are still ones where the paragraph around them is kept
        $this->assertHtmlGivesMarkdown('<p><font><h3>Foo</h3></font></p>', '### Foo', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<p> <font><h3>Foo</h3></font></p>', '### Foo', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<p><font><ul><li>Foo<ol><li>Bar</li></ol></li></ul></font></p>', "<font>- Foo\n    1. Bar\n\n</font>");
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

        $this->assertHtmlGivesMarkdown('<code>a<?br x?>b</code>', '`a<?br x?>b`');
        $this->assertHtmlGivesMarkdown('<pre><?script x?><code class="language-php">y</code></pre>', "```\n<?script x?>y\n```");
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
        $this->assertHtmlGivesMarkdown('<p>a</p></body><div><p>b</p><body><pre>&lt;img&gt;</pre></div>', "a\n\n<div>b\n\n<wbr><body>\n\n<pre>&#60;img&#62;</pre>\n\n</body></div>");
        $this->assertHtmlGivesMarkdown('<p>a</p></body><div><p>b</p><body><code>&lt;b&gt;</code></div>', "a\n\n<div>b\n\n<wbr><body><code>&#60;b&#62;</code></body></div>");
        $this->assertHtmlGivesMarkdown('<title>a</title></head></html><p>b</p>', "a\n\nb", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<!-- c --><title>a</title>', '<title>a</title>');
        $this->assertHtmlGivesMarkdown('<!-- c --><title>a</title>', "<!-- c -->\n\n<title>a</title>", ['preserve_comments' => true]);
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
            $this->assertHtmlGivesMarkdown($noFrames . 'b<body><pre>&lt;img&gt;</pre>', "</head>b\n\n<wbr><body>\n\n```\n<img>\n```");
        }

        $this->assertHtmlGivesMarkdown('<html><head><title>a</title></head><body><p><code>&lt;b&gt;</code></p></body></html>', "<title>a</title>\n</head><body><code>&#60;b&#62;</code>");
    }

    public function testContentsOfStrippedRawTextTags(): void
    {
        $options = ['strip_tags' => true];
        $this->assertHtmlGivesMarkdown('<style>p > a {}</style><p>b</p>', "p &gt; a {}\n\nb", $options);
        $this->assertHtmlGivesMarkdown('<p>a <script>b[0] < c</script></p>', 'a b\\[0\\] &lt; c', $options);
        $this->assertHtmlGivesMarkdown('<p><style>`</style><code>&lt;img&gt;</code></p>', '&#96;`<img>`', $options);
        $this->assertHtmlGivesMarkdown('<p><style>\\</style><code>&lt;img&gt;</code></p>', '\\\\<code>&#60;img&#62;</code>', $options);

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
        $this->assertHtmlGivesMarkdown('<p><code>~~~</code></p>', '<code>&#126;&#126;&#126;</code>');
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
        $this->assertHtmlGivesMarkdown('<p>a' . $empty . '<code>x</code></p>', 'a <code>x</code>', ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<p>a\\' . $empty . '<!--c--></p>', 'a\\\\ <!--c-->', ['strip_tags' => true, 'preserve_comments' => true]);

        // Each comment leaves an empty sibling between the backslashes
        foreach ([50, 51, 52] as $count) {
            $run = \str_repeat('\\<!---->', $count);
            $this->assertHtmlGivesMarkdown('<p>' . $run . '<code>x</code></p>', \str_repeat('\\\\', $count) . ($count > 50 ? ' ' : '') . '<code>x</code>');
        }

        // The limit is for every level taken together
        $this->assertHtmlGivesMarkdown('<p>a</p><div>' . $nest(30, '<p>b</p>') . '</div>', "a\n\n\n\nb", ['strip_tags' => true]);

        $list = '<ul><li><pre>&lt;b&gt;</pre></li></ul>';
        $this->assertHtmlGivesMarkdown($nest(30, $list), "-   ```\n    <b>\n    ```", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<ul><li>a' . $nest(10, $list) . '</li></ul>', "- a\n    \n    \n    -   ```\n        <b>\n        ```", ['strip_tags' => true]);

        // Code in a list which might share its line with the item around it can't rely on a fence
        $this->assertHtmlGivesMarkdown('<ul><li>a<section>' . \str_repeat('<p></p>', 101) . $list . '</section></li></ul>', "- a\n    \n    \n    - <pre>&#60;b&#62;</pre>", ['strip_tags' => true]);
        $this->assertHtmlGivesMarkdown('<ul><li>a' . $nest(30, $list) . '</li></ul>', "- a\n    \n    \n    - <pre>&#60;b&#62;</pre>", ['strip_tags' => true]);
    }

    public function testListItemsAfterOtherContentInTheList(): void
    {
        $pre  = '<li><pre>&lt;b&gt;</pre></li></ul>';
        $code = '<li><code>&lt;b&gt;</code></li></ul>';

        // The item would otherwise be in the same paragraph or HTML block, where its code might not be parsed as code
        $this->assertHtmlGivesMarkdown('<ul><li>a</li>b' . $pre, "- a\nb\n\n-   ```\n    <b>\n    ```");
        $this->assertHtmlGivesMarkdown('<ul><li>a</li>b<i></i> <!----> <i></i>' . $code, "- a\nb  \n\n- `<b>`");
        $this->assertHtmlGivesMarkdown('<ul><div>a</div>' . $code, "<div>a</div>\n\n- `<b>`");
        $this->assertHtmlGivesMarkdown('<ul><div>a</div><li>b</li>' . $code, "<div>a</div>\n\n- b\n- `<b>`");
        $this->assertHtmlGivesMarkdown('<ul><div>a</div><br>' . $code, "<div>a</div>  \n\n- `<b>`");
        $this->assertHtmlGivesMarkdown('<ol>a<br><li><pre>&lt;b&gt;</pre></li></ol>', "a  \n\n2.  ```\n    <b>\n    ```");
        $this->assertHtmlGivesMarkdown('<ol>a<li>b</li><li><pre>&lt;b&gt;</pre></li></ol>', "a\n\n2. b\n3.  ```\n    <b>\n    ```");
        $this->assertHtmlGivesMarkdown('<ul><b>a</b><li>b<p>c</p></li><li>d<blockquote>e</blockquote></li></ul>', "**a**\n\n- b\n    \n    c\n- d\n    \n    > e");

        // There's already one after some of it
        $this->assertHtmlGivesMarkdown('<ul><div>a</div><p>b</p>' . $code, "<div>a</div>\n\nb\n\n- `<b>`");
        $this->assertHtmlGivesMarkdown('<ul>a<ul><li>b</li></ul>' . $code, "a\n\n- b\n\n- `<b>`");

        // It's still found after a long run of siblings without any output
        foreach ([99, 100, 101, 102] as $count) {
            $empty = \str_repeat('<!---->', $count);
            $this->assertHtmlGivesMarkdown('<ul><li>a</li>b' . $empty . $pre, "- a\nb\n\n-   ```\n    <b>\n    ```");
            $this->assertHtmlGivesMarkdown('<ul><div>a</div>' . $empty . $code, "<div>a</div>\n\n" . ($count > 100 ? "\n\n" : '') . '- `<b>`');
        }

        // Nothing can be put before an item where everything has to stay on one line
        $this->assertHtmlGivesMarkdown('<p><a href="u"><ul>a<li><pre>&lt;b&gt;</pre></li></ul></a></p>', '[a- <pre>&#60;b&#62;</pre>](u)');

        // A comment only affects what's on the same line
        $this->assertHtmlGivesMarkdown('<ul><li>a</li><!--b--><li><pre>&lt;b&gt;</pre></li>' . $pre, "- a\n<!--b-->\n\n-   ```\n    <b>\n    ```\n-   ```\n    <b>\n    ```", ['preserve_comments' => true]);
    }

    public function testSpacesBeforeANestedListDoNotIndentItsMarker(): void
    {
        $pre = '<li><pre>&lt;b&gt;</pre></li>';

        // The lines after the first would otherwise not be indented far enough to be part of the item
        $this->assertHtmlGivesMarkdown('<ol><li><p>a</p> <!--b--> <!--c--> <ol><li>d<ul>' . $pre . '</ul></li></ol></li></ol>', "1. a\n    \n      \n    1. d\n        -   ```\n            <b>\n            ```");
        $this->assertHtmlGivesMarkdown('<ol><li><p>a</p> <b></b> <i></i> <ul>' . $pre . '</ul></li></ol>', "1. a\n    \n      \n    -   ```\n        <b>\n        ```");
        $this->assertHtmlGivesMarkdown('<ul><li><p>a</p> <ul><li>b</li></ul></li></ul>', "- a\n    \n    - b");
    }

    public function testNestedOrderedListWhichCannotInterruptAParagraph(): void
    {
        $pre = '<li><pre>&lt;b&gt;</pre></li></ol></li></ul>';

        $this->assertHtmlGivesMarkdown('<ul><li>a<ol>' . $pre, "- a\n    1.  ```\n        <b>\n        ```");
        $this->assertHtmlGivesMarkdown('<ul><li>a<ol start="2">' . $pre, "- a\n    \n    2.  ```\n        <b>\n        ```");
        $this->assertHtmlGivesMarkdown('<ul><li>a<ol start="0">' . $pre, "- a\n    \n    0.  ```\n        <b>\n        ```");
        $this->assertHtmlGivesMarkdown('<ul><li>a<ol><li></li>' . $pre, "- a\n    \n    1. \n    2.  ```\n        <b>\n        ```");
        $this->assertHtmlGivesMarkdown('<ul><li><p>a</p><ol start="2">' . $pre, "- a\n    \n    2.  ```\n        <b>\n        ```");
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
        yield 'list in a link' => ['a<a href="u"><ol><li>b</li><li>c</li></ol></a>', 'a[1. b<br>2. c](u)'];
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
                    $expected  = $stripTags ? '```' . $prefix . '<b>' . $prefix . '```' : '<pre>&#60;b&#62;</pre>';
                    $this->assertStringContainsString($prefix . $expected, "\n" . $converter->convert($html));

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
        $this->assertHtmlGivesMarkdown($html, "- a\n- c\n-   ```\n    f\n    ```");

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
