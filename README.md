HTML To Markdown for PHP
========================

[![Latest Version](https://img.shields.io/packagist/v/league/html-to-markdown.svg?style=flat-square)](https://packagist.org/packages/league/html-to-markdown)
[![Software License](http://img.shields.io/badge/license-MIT-brightgreen.svg?style=flat-square)](LICENSE)
[![Build Status](https://img.shields.io/github/actions/workflow/status/thephpleague/html-to-markdown/tests.yml?branch=master&style=flat-square)](https://github.com/thephpleague/html-to-markdown/actions?query=workflow%3ATests+branch%3Amaster)
[![Coverage Status](https://img.shields.io/scrutinizer/coverage/g/thephpleague/html-to-markdown.svg?style=flat-square)](https://scrutinizer-ci.com/g/thephpleague/html-to-markdown/code-structure)
[![Quality Score](https://img.shields.io/scrutinizer/g/thephpleague/html-to-markdown.svg?style=flat-square)](https://scrutinizer-ci.com/g/thephpleague/html-to-markdown)
[![Total Downloads](https://img.shields.io/packagist/dt/league/html-to-markdown.svg?style=flat-square)](https://packagist.org/packages/league/html-to-markdown)

Library which converts HTML to [Markdown](http://daringfireball.net/projects/markdown/) for your sanity and convenience.


**Requires**: PHP 7.2+

**Lead Developer**: [@colinodell](http://twitter.com/colinodell)

**Original Author**: [@nickcernis](http://twitter.com/nickcernis)


### Why convert HTML to Markdown?

*"What alchemy is this?"* you mutter. *"I can see why you'd convert [Markdown to HTML](https://github.com/thephpleague/commonmark),"* you continue, already labouring the question somewhat, *"but why go the other way?"*

Typically you would convert HTML to Markdown if:

1. You have an existing HTML document that needs to be edited by people with good taste.
2. You want to store new content in HTML format but edit it as Markdown.
3. You want to convert HTML email to plain text email.
4. You know a guy who's been converting HTML to Markdown for years, and now he can speak Elvish. You'd quite like to be able to speak Elvish.
5. You just really like Markdown.

### How to use it

Require the library by issuing this command:

```bash
composer require league/html-to-markdown
```

Add `require 'vendor/autoload.php';` to the top of your script.

Next, create a new HtmlConverter instance, passing in your valid HTML code to its `convert()` function:

```php
use League\HTMLToMarkdown\HtmlConverter;

$converter = new HtmlConverter();

$html = "<h3>Quick, to the Batpoles!</h3>";
$markdown = $converter->convert($html);
```

The `$markdown` variable now contains the Markdown version of your HTML as a string:

```php
echo $markdown; // ==> ### Quick, to the Batpoles!
```

The included `demo` directory contains an HTML->Markdown conversion form to try out.

### Conversion options

> [!CAUTION]  
> By default, this library preserves HTML tags without Markdown equivalents, like `<span>`, `<div>`, `<iframe>`, `<script>`, etc. If you will be parsing untrusted input from users, **please consider setting the `strip_tags` and/or `remove_nodes` options** documented below, and also using a library (like [HTML Purifier](https://github.com/ezyang/htmlpurifier)) to provide additional HTML filtering. If the input is untrusted, always sanitize the final HTML after rendering the Markdown too. The HTML parser doesn't always read HTML the way browsers do, so these options, or sanitizing the HTML before converting it, aren't enough on their own.

To strip HTML tags that don't have a Markdown equivalent while preserving the content inside them, set `strip_tags` to true, like this:

```php
$converter = new HtmlConverter(array('strip_tags' => true));

$html = '<span>Turnips!</span>';
$markdown = $converter->convert($html); // $markdown now contains "Turnips!"
```

Or more explicitly, like this:

```php
$converter = new HtmlConverter();
$converter->getConfig()->setOption('strip_tags', true);

$html = '<span>Turnips!</span>';
$markdown = $converter->convert($html); // $markdown now contains "Turnips!"
```

Note that only the tags themselves are stripped, not the content they hold.

Inside `<pre>` and `<code>`, the converter reads the text regardless of `strip_tags`.
Syntax highlighting such as `<span>`, `<a>` and `<b>` contributes only its text.
The contents of `<script>`, `<style>` and `<template>` are omitted.
In preformatted code, `<br>` becomes a line break and block elements such as `<div>` start on their own lines.
In inline code, these breaks become a space where they're all that separates the text around them, and are removed otherwise. Escape literal tags as HTML entities, e.g. `&lt;br&gt;` for `<br>`.

To strip tags and their content, pass a space-separated list of tags in `remove_nodes`, like this:

```php
$converter = new HtmlConverter(array('remove_nodes' => 'span div'));

$html = '<span>Turnips!</span><div>Monkeys!</div>';
$markdown = $converter->convert($html); // $markdown now contains ""
```

By default, all comments are stripped from the content. To preserve them, use the `preserve_comments` option, like this:

```php
$converter = new HtmlConverter(array('preserve_comments' => true));

$html = '<span>Turnips!</span><!-- Monkeys! -->';
$markdown = $converter->convert($html); // $markdown now contains "<span>Turnips!</span><!-- Monkeys! -->"
```

To preserve only specific comments, set `preserve_comments` with an array of strings, like this:

```php
$converter = new HtmlConverter(array('preserve_comments' => array('Eggs!')));

$html = '<span>Turnips!</span><!-- Monkeys! --><!-- Eggs! -->';
$markdown = $converter->convert($html); // $markdown now contains "<span>Turnips!</span><!-- Eggs! -->"
```

By default, placeholder links are preserved. To strip the placeholder links, use the `strip_placeholder_links` option, like this:

```php
$converter = new HtmlConverter(array('strip_placeholder_links' => true));

$html = '<a>Github</a>';
$markdown = $converter->convert($html); // $markdown now contains "Github"
```

### Style options

By default both bold and italic tags are converted using the asterisk syntax. Change these by using the `bold_style` and `italic_style` options.

```php
$converter = new HtmlConverter();
$converter->getConfig()->setOption('italic_style', '*');
$converter->getConfig()->setOption('bold_style', '__');

$html = '<em>Italic</em> and a <strong>bold</strong>';
$markdown = $converter->convert($html); // $markdown now contains "*Italic* and a __bold__"
```

### Line break options

By default, `br` tags are converted to two spaces followed by a newline character as per [traditional Markdown](https://daringfireball.net/projects/markdown/syntax#p). Set `hard_break` to `true` to omit the two spaces, as per GitHub Flavored Markdown (GFM).

```php
$converter = new HtmlConverter();
$html = '<p>test<br>line break</p>';

$converter->getConfig()->setOption('hard_break', true);
$markdown = $converter->convert($html); // $markdown now contains "test\nline break"

$converter->getConfig()->setOption('hard_break', false); // default
$markdown = $converter->convert($html); // $markdown now contains "test  \nline break"
```

### Autolinking options

By default, `a` tags are converted to the easiest possible link syntax, i.e. if no text or title is available, then the `<url>` syntax will be used rather than the full `[url](url)` syntax. The full syntax is still used where Markdown might not be parsed, such as inside of a `<div>` which is kept as HTML, and for URLs which could be taken for HTML attributes there. Set `use_autolinks` to `false` to change this behavior to always use the full link syntax.

```php
$converter = new HtmlConverter();
$html = '<p><a href="https://thephpleague.com">https://thephpleague.com</a></p>';

$converter->getConfig()->setOption('use_autolinks', true); // default
$markdown = $converter->convert($html); // $markdown now contains "<https://thephpleague.com>"

$converter->getConfig()->setOption('use_autolinks', false);
$markdown = $converter->convert($html); // $markdown now contains "[https://thephpleague.com](https://thephpleague.com)"
```

### Passing custom Environment object

You can pass current `Environment` object to customize i.e. which converters should be used.

```php
$environment = new Environment(array(
    // your configuration here
));
$environment->addConverter(new HeaderConverter()); // optionally - add converter manually

$converter = new HtmlConverter($environment);

$html = '<h3>Header</h3>
<img src="" />
';
$markdown = $converter->convert($html); // $markdown now contains "### Header" and "<img src="" />"
```

### Writing custom converters

To change how a tag is converted, implement `ConverterInterface`, or extend one of the included converters, and add it to the environment:

```php
$converter = new HtmlConverter();
$converter->getEnvironment()->addConverter(new MyFigureConverter());
```

In `convert()`, `$element->getValue()` returns the element's contents. For most tags, these have already been converted to Markdown. For `#text`, `#comment`, `<code>`, `<pre>`, `<script>` and `<style>`, and for any element in `preConvert()`, treat it as the original text, without any escaping. Depending on the version of libxml, the same goes for other tags whose contents aren't parsed as HTML, such as `<iframe>`.

**Your converter is responsible for keeping its own output safe.** What it returns is output as Markdown, and its effect depends on everything around it. If the HTML is untrusted, always sanitize the final HTML after rendering the Markdown, whether or not you use custom converters.

These tips can help to avoid common problems, but don't replace sanitizing:

- Extend the included converter for a tag where there is one, and change as little as possible.
- Escape anything you get from `getAttribute()`, `getChildrenAsString()`, or any of the tags above whose text isn't escaped.
- The contents can start or end with a block, such as a list, table or code block. Keep the line breaks around and inside of them, and put a blank line between them and anything you add.
- Put blank lines before and after any HTML tags you add around the contents, as Markdown isn't parsed inside of an HTML block until there's a blank line. This doesn't work for `<pre>`, `<script>`, `<style>` or `<textarea>`.
- Only output code blocks of your own for `<pre>`, preferably by extending `PreformattedConverter`. Otherwise, use a fence which is longer than any run of the same character in the code. If there's a `<code>` inside of the `<pre>`, its contents may already be a fenced code block.
- Don't insert the result of calling `convert()` on other HTML into your output. It's a complete document, which might not mean the same inside of another one.

### Table support

Support for Markdown tables is not enabled by default because it is not part of the original Markdown syntax. To use tables add the converter explicitly:

```php
use League\HTMLToMarkdown\HtmlConverter;
use League\HTMLToMarkdown\Converter\TableConverter;

$converter = new HtmlConverter();
$converter->getEnvironment()->addConverter(new TableConverter());

$html = "<table><tr><th>A</th></tr><tr><td>a</td></tr></table>";
$markdown = $converter->convert($html);
```

Each row has to be on a single line, so `br` tags inside of a cell become spaces. Set `table_preserve_line_breaks` to `true` to keep them as HTML instead. Those at the start or end of a cell, at the end of a heading, in code, or between the items of a list are still left out or become spaces.

```php
$converter->getConfig()->setOption('table_preserve_line_breaks', true);
$markdown = $converter->convert('<table><tr><th>One<br>Two</th></tr></table>'); // $markdown now contains "| One<br>Two |"
```

Only use this if whatever renders the Markdown allows raw HTML, as GitHub does for `br` tags. Renderers which escape HTML show the tag as text, and those which strip it run the words together, such as `OneTwo`.

### Strikethrough support

Strikethrough isn't part of the original Markdown syntax either, so `del`, `s` and `strike` tags are only converted when you add the converter explicitly:

```php
use League\HTMLToMarkdown\HtmlConverter;
use League\HTMLToMarkdown\Converter\StrikethroughConverter;

$converter = new HtmlConverter();
$converter->getEnvironment()->addConverter(new StrikethroughConverter());

$html = '<p>Was <del>$20</del>, now ~$15</p>';
$markdown = $converter->convert($html); // $markdown now contains "Was ~~$20~~, now \~$15"
```

Tildes in text are escaped once it is added. A deletion around whole blocks, such as `<del><p>A</p><p>B</p></del>`, can't be written with `~~`, so it is kept as HTML, or replaced by its contents if you use `strip_tags`.

Code right after the delimiters of a deletion, such as in `<del><code>a</code></del>`, and code with a tilde in it which is inside of a deletion or after one in the same paragraph, is output as `<code>` tags instead of backticks, as parsers disagree on what makes up strikethrough.

### Limitations

- Markdown Extra, MultiMarkdown and other variants aren't supported – just Markdown.
- The output is meant for parsers which follow the [CommonMark spec](https://spec.commonmark.org/), such as [league/commonmark](https://github.com/thephpleague/commonmark). Other parsers might show some of it differently, and we usually don't add workarounds for them. If the HTML is untrusted, always sanitize the final HTML after rendering the Markdown, whichever parser you use.

### Style notes

- Setext (underlined) headers are the default for H1 and H2. If you prefer the ATX style for H1 and H2 (# Header 1 and ## Header 2), set `header_style` to 'atx' in the options array when you instantiate the object:

    `$converter = new HtmlConverter(array('header_style'=>'atx'));`

     Headers of H3 priority and lower always use atx style.

- Links and images are referenced inline. Footnote references (where image src and anchor href attributes are listed in the footnotes) are not used.
- Blockquotes aren't line wrapped – it makes the converted Markdown easier to edit.

### Dependencies

HTML To Markdown requires PHP's [xml](http://www.php.net/manual/en/xml.installation.php), [lib-xml](http://www.php.net/manual/en/libxml.installation.php), and [dom](http://www.php.net/manual/en/dom.installation.php) extensions, all of which are enabled by default on most distributions.

Errors such as "Fatal error: Class 'DOMDocument' not found" on distributions such as CentOS that disable PHP's xml extension can be resolved by installing php-xml.

### Contributors

Many thanks to all [contributors](https://github.com/thephpleague/html-to-markdown/graphs/contributors) so far. Further improvements and feature suggestions are very welcome.

### How it works

HTML To Markdown creates a DOMDocument from the supplied HTML, walks through the tree, and converts each node to a text node containing the equivalent markdown, starting from the most deeply nested node and working inwards towards the root node.

### To-do

- Support for nested lists and lists inside blockquotes.
- Offer an option to preserve tags as HTML if they contain attributes that can't be represented with Markdown (e.g. `style`).

### Trying to convert Markdown to HTML?

Use one of these great libraries:

 - [league/commonmark](https://github.com/thephpleague/commonmark) (recommended, follows the CommonMark spec)

These don't fully follow the spec, so results aren't guaranteed:

 - [cebe/markdown](https://github.com/cebe/markdown)
 - [PHP Markdown](https://michelf.ca/projects/php-markdown/)
 - [Parsedown](https://github.com/erusev/parsedown) - Turn on its [safe mode](https://github.com/erusev/parsedown#security) for untrusted content. Any HTML tags will then be shown as text.

No guarantees about the Elvish, though.
