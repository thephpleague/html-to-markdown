# Change Log
All notable changes to this project will be documented in this file.
Updates should follow the [Keep a CHANGELOG](http://keepachangelog.com/) principles.

## [Unreleased][unreleased]

## [5.4.0] - 2027-01-01

### Added

- Added a `table_preserve_line_breaks` option to keep `<br>` inside of table cells converted with `TableConverter`, such as `| One<br>Two |`, instead of turning it into spaces. It's off by default (#340)

### Fixed

- Fixed text outside of any paragraph or other block becoming a list when it starts with something like `- ` or `1. ` at the start of the document, or after a line break or a block, such as in `<b>Shopping:</b><br>- Eggs` or `<h2>Steps</h2>1. Mix` (#334)
- Fixed the space after tags such as `<img>`, `<sub>` or `<mark>` getting lost before another tag with versions of libxml before 2.9.5 (#336)
- Fixed line breaks at the start or end of a link getting lost, such as in `<a href="/x">One<br></a>Two`. They now go before or after the link, as a single one (#339)
- Fixed blocks after text running into it in the items of a list which comes first in another item, such as `<ul><li><ul><li>One<p>Two</p></li></ul></li></ul>` becoming `- - OneTwo` (#341)
- Fixed parts of a list which comes first in another item becoming code or part of the text before them, either because of a single space before them, such as in `<ol><li><ul><li><p>One</p> Two</li></ul></li></ol>`, or because there are several such lists (#341)

## [5.3.1] - 2026-12-31

### Fixed

- Fixed the `reversed` attribute of ordered lists and the `value` attribute of their items being ignored, so the numbers in the Markdown match the ones a browser shows, unless any of them is below 0 or above 999999999. Many Markdown parsers only use the first number of a list, and count up from there (#329)
- Fixed text running into the text of a block element removed by `strip_tags` after it, such as `<li>Hello<div>World</div></li>` becoming `- HelloWorld` (#330)
- Fixed the text of a list item becoming a heading when it's followed by a nested bullet list which starts with an empty item, such as in `<ul><li>Shopping<ul><li></li><li>Milk</li></ul></li></ul>`. There's now a blank line before such a list. (#331)
- Fixed a `<div>` at the end of a heading breaking it with `strip_tags`, such as `<h1><div>Title</div></h1>`, which put blank lines between the title and its underline (#332)
- Fixed text running together after a link removed by `strip_placeholder_links` which has a block at its end, such as `<a name="top"><p>Hello</p></a>World` becoming `HelloWorld` (#332)
- Fixed `bin/html-to-markdown` not waiting for input from STDIN, which made it show its help or leave out the rest of the HTML when that arrived late (#332)
- Fixed cells with `rowspan` or `colspan` in tables converted with `TableConverter` shifting the cells after them into the wrong columns. The columns they take up are now filled in with empty cells, up to a limit for documents which would otherwise become huge (#242, #296)

## [5.3.0] - 2026-12-30

### Added

- Added a `StrikethroughConverter` which converts `<del>`, `<s>` and `<strike>` to `~~text~~`. Like `TableConverter`, it isn't used unless you add it to the environment (#91, #185, #256, #317)

### Changed

- The converter now reads the text inside `<pre>` and `<code>` without the highlighting tags, regardless of `strip_tags`. Line breaks from `<br>` and block elements become newlines in preformatted code, and a space in inline code where nothing else separates the text. The contents of `<script>`, `<style>` and `<template>` are omitted (#245, #311)
- `remove_nodes` now also applies inside `<pre>` and `<code>`. Syntax highlighters often wrap code in `<span>` or `<div>`, so removing those can leave out some or all of the code (#311)

### Fixed

- Fixed tables converted with `TableConverter` being broken by another table inside of them, which added a second delimiter row, left columns out of the first one, or replaced or took the caption (#324, #326)
- Fixed the delimiter row of a table in a cell of another table being output as text in that cell with `TableConverter`, such as `\|---\|` (#324)
- Fixed text running together after block elements removed by `strip_tags`, such as adjacent table cells without `TableConverter`. Stripped blocks now separate their text from what follows with a blank line, or a space inside links and other inline Markdown (#297, #327)
- Fixed text after a blank line not being escaped with `strip_tags` where it looks like a list marker, blockquote or thematic break, such as `<div>Hello</div>- item`, and being indented by the whitespace between nested blocks, which could make a code block of it (#297)
- Fixed line breaks inside of inline code being removed without leaving a space, which ran the text around them together, such as `<code>git commit\n--amend</code>` becoming `` `git commit--amend` `` (#313)
- Fixed underscores inside of words being escaped in plain-text URLs and email addresses, such as `https://example.com/report\_final.pdf`, which broke the links that some parsers make of them (#204, #328)

## [5.2.11] - 2026-12-29

### Security

Some Markdown parsers don't comply with the CommonMark spec, and could turn code or the text of a link in this library's output into live HTML or a `javascript:` link. Parsers which follow the spec aren't affected. This release works around that for:

- Code after or inside of a tag such as `<label>`, `<button>` or a custom element at the start of a line
- Code after a blank line inside of a `<div>`, `<details>` or other block kept as HTML
- Most cases of code anywhere after a block or comment kept as HTML
- Code with a `|` in the first row of a table
- Code right after a backslash
- Code blocks with a language such as `c++` or `c#`
- Code blocks with a line of only three or more backticks, which are now output as HTML
- Links with a blank line in their text

Code in a `<pre>` could also become live HTML with any Markdown parser, inside of or after an element with a custom converter which extends `EmphasisConverter`. This is fixed as well.

### Changed

- The languages `c++`, `c#` and `f#` of fenced code blocks are now output as `cpp`, `csharp` and `fsharp`. Any other name with characters other than ASCII letters, digits, `-` and `_` is left out, as is anything after the name in a fence written out in a `<pre>`.
- Code inside of a block kept as HTML, such as a `<div>`, is now always output as HTML instead of Markdown. Code blocks there keep their language.
- Links with paragraphs, headings, lists or other blocks in their text now stay links, with line breaks or `<br>` instead of blank lines
- There's now a blank line between a block kept as HTML and whatever follows it, so that Markdown there is parsed. Documents with code in them can also have a `<wbr>` before other tags at the start of a line.

### Fixed

- Fixed text such as `1. foo` after a line break in a list item or blockquote becoming a list, such as in `<ul><li>Steps:<br>1. foo</li></ul>`. The same goes for `- foo` and `+ foo` in a blockquote, or with a space or new line before them in a list item. (#322)
- Fixed the alignment of columns being lost in tables converted with `TableConverter` when it's set with `text-align` in a `style` attribute or with an `align` attribute in upper case (#321)
- Fixed lines which start with a link being left out by some Markdown parsers when code in them has a `]`, a space and a `:`, such as `<a href="u"><code>a[0] : b</code></a>`

## [5.2.10] - 2026-12-29

### Security

- Fixed links with brackets in their text, such as `<a href="u">[a](javascript:b)</a>`, no longer being links with some Markdown parsers since 5.2.9. Text in such a link could become a link of its own instead, including one with a `javascript:` URL. Brackets are now encoded in pairs, and those without another half always are.
- Fixed code with a `~` in it becoming live HTML with some Markdown parsers when it's after a `<script>` or `<style>` with a `~` in it and `strip_tags` is enabled
- Fixed code in a list with an empty item becoming live HTML with some Markdown parsers when there's a `<script>` or `<style>` with a backtick in it before that

### Changed

- Code in a link is kept as HTML when it has a backtick or an unpaired bracket in it

### Fixed

- Fixed lines which start with a link and have a `]:` later on, such as `<a href="u">a</a> b[0]: c`, being left out by some Markdown parsers

## [5.2.9] - 2026-12-29

### Security

- Fixed code becoming live HTML with some Markdown parsers (GHSA-pgg8-xfc5-wqqr):
  - Code right after a `~`, or with a `~`, `*` or `_` in it which could end strikethrough or emphasis from earlier in the same paragraph
  - Code with `](` in it inside of a link
- Fixed text in a link which looks like another link, such as `[a](javascript:b)`, becoming one with some Markdown parsers (GHSA-pgg8-xfc5-wqqr)
- Fixed custom converters which extend `EmphasisConverter` for other tags, without a name for those in `getNormTag()`, taking in everything up to the next bold or italic text when directly after some, which could make the contents of a `<style>` live HTML

### Changed

- Code is kept as HTML in these places, such as in `**Note:** <code>&#42;args</code>`. Code with a `~`, `*` or `_` in it is still output as Markdown if there's nothing before it in the same paragraph or list item which it could end.

### Fixed

- Fixed line breaks inside of headings ending the heading, such as `<h3>Foo<br>Bar</h3>` or `<h2>Foo<br></h2>`. They're now kept as HTML in ATX headings and where there's more than one in a row, and left out at the end (#312)
- Fixed bullet lists at the start of a bullet list item having all but their first item nested inside of that one, such as in `<ul><li><ul><li>a</li><li>b</li></ul></li></ul>`. Two more spaces are now output between the marker and such a list, so that all of its items are indented by the same amount (#319)
- Fixed bold text inside of bold text and italics inside of italics getting delimiters of their own, such as `<i><em>foo</em></i>` becoming bold and `<b>foo<b>bar</b></b>` becoming `**foo**bar****`. Only the outer ones are now output, unless a custom converter is used for these tags. (#316)
- Fixed text such as `===` after a line break making a heading out of the line before it when it's split across bold or italics next to each other, such as in `<b>foo<br>=</b><b>==<br>bar</b>` (#316)
- Fixed code and autolinks around a link to `0`, such as in `<p><a href="0">a<br>b</a> <code>c</code></p>`, being output as if they were inside of HTML (#320)

## [5.2.8] - 2026-12-28

### Added

- Added a "Writing custom converters" section to the README, with what converters of your own are responsible for

### Security

- Fixed text directly inside of a `<div>` not being escaped, since 4.8.0, which let it become links, images or emphasis (GHSA-84g5-6q6p-2cch)
- Fixed autolinks, such as `<https://example.com>`, being output inside of HTML which is kept as it is, where browsers take them for tags with attributes, which could include event handlers (GHSA-q66f-692c-7294)
- Fixed captions outside of a table, or of a table left out with `remove_nodes`, being output with a table of the next document converted with the same `HtmlConverter` when `TableConverter` is used (GHSA-h4xg-j933-pgfw)
- Fixed conversions taking time out of proportion to the size of the document with many nested tables, captions or empty lists, or many elements inside of ones left out with `remove_nodes` (GHSA-f66c-wrc3-j96w)
- Fixed many cases where harmless contents of a document could become live HTML or `javascript:` links once the Markdown is rendered, some only with certain options, parsers or older versions of libxml (GHSA-26v6-c5gq-m3jr):
  - Code, comments and other tags after a backtick, backslash or `|`, or after certain line breaks
  - Code in tables, table captions and `<colgroup>`, and text which could start a table, when a parser supports them
  - Code directly after a URL, email address or link, or with very many backticks or unusual line separators in it
  - `<pre>` with carriage returns in it, or a `|` in its language
  - Code in a nested list with comments, or elements without any output, before it
  - The contents and attributes of tags kept as HTML, including `<style>`, `<script>` and comments kept with `preserve_comments`
  - Tags with names or attributes which Markdown parsers don't recognize
  - Code with `~~` in it, or in emphasis with the character for that in the code, and code after other code with only spaces or tabs in it, with some parsers
  - Text which could be taken for a link definition, a footnote or front matter, including the text of an image
  - URLs which contain the text of an entity, such as `&amp;#106;avascript:`
  - Text, `<code>` and `<pre>` when the converter for any of them is left out of the `Environment`
  - Documents which aren't valid UTF-8, or in the encoding they declare, or which declare one that browsers don't support, such as UTF-7

### Changed

These follow from the security fixes above:

- Markdown written as text inside of a `<div>`, such as `<div>**bold**</div>`, is no longer kept as Markdown. Its special characters are output as entities, such as `&#91;` for `[`, or escaped with a backslash when `strip_tags` is used.
- `<style>`, `<script>` and other tags whose contents are only text, such as `<iframe>`, are left out along with their contents when those contain anything like a tag, link, code fence or table, or end in a backslash which would escape the closing tag. Inside of a link, a backtick, `[` or `]` is enough, as is a backtick with `preserve_comments`.
- Links whose text is their own URL are output as `[url](url)` instead of `<url>` wherever Markdown might not be parsed, and for some unusual URLs
- Code is kept as HTML in more places where Markdown for it wouldn't be reliable, such as directly after a URL, in emphasis when it has a character from `bold_style` or `italic_style` in it, when it has `~~` in it or is only spaces or tabs, or with more than 31 backticks in a row
- `<`, brackets, backticks and `|` in comments kept with `preserve_comments` are output as entities where they could be a problem. Conditional comments, such as `<!--[if mso]>`, don't work anymore if they have any tags in them.
- Attributes with names which Markdown parsers don't recognize are left out, and tags with such names, such as `<my_tag>`, are replaced by their contents
- Brackets in the attributes of tags kept as HTML are output as entities, and a `|` or surrounding Unicode whitespace in URLs is percent-encoded
- Carriage returns in `<pre>`, and in tags kept as HTML in a list item, are output as line feeds
- Nested lists after anything else in the same item start on a line of their own, instead of being indented by any spaces left before them, such as around a comment
- The contents of elements left out with `remove_nodes` are no longer converted at all
- `<hr>` at the start of a document is output as `***` if there's a `---` line later on
- With `table_pipe_escape` set to an empty string, a `|` in a table cell is replaced with a space
- Invalid UTF-8 is taken for Latin-1 if the document doesn't declare an encoding. A declared encoding is ignored for the whole document if browsers don't support it, or if the document isn't valid in it. With versions of libxml since 2.13, invalid UTF-8 is always taken for Latin-1.
- Converting typical documents takes around 35% longer than with 5.2.7, as more has to be checked to keep their contents safe. The time taken is still in proportion to their size.

### Fixed

- Fixed losing track of whether Markdown is parsed around custom converters which trim or leave out an element's contents, or which call `convert()` on the same `HtmlConverter`. They're still responsible for keeping their own output safe, as described in the README.
- Fixed valid UTF-8 being garbled or cut off when a `<meta>` tag declares another encoding, with some older versions of libxml, such as 2.9
- Fixed Latin-1 documents, including those which declare their encoding, being output with replacement characters, cut off, or completely empty with versions of libxml since 2.13
- Fixed nested `<code>` being output with the backticks of the inner one as part of the code. Only the outermost one is converted now.
- Fixed text starting with `* ` after a line break in a list item being escaped twice, which showed a backslash, such as in `<li>a<br>* b</li>`
- Fixed a `!` directly before a link making an image out of it, such as in `<p>Hello!<a href="u">x</a></p>`, including before table captions and nested links (#290)
- Fixed text which looks like a heading, or an ordered list marker in a paragraph, not being escaped after a space at the start of a line, such as in `<p>a<br> 1. b</p>` or `<p> # a</p>`, which made a list or a heading out of it (#314)
- Fixed code blocks at the start of a list item gaining spaces at the start of each line, such as in `<ul><li><pre>a</pre></li></ul>`. Up to three spaces are now output between the marker and the code block, so that both are indented by the same amount (#315)

## [5.2.7] - 2026-12-21

### Security

- Fixed the output for level 1 and 2 headings nested inside of each other doubling in size with each level, which could use up all available memory (GHSA-92qr-wh4p-255f). The underlines of these headings are now at most 80 characters long, which also applies to any others with longer text.
- Fixed parts of a document being output without being converted or escaped, which let HTML in them through, even with `strip_tags` or `remove_nodes` (GHSA-92fw-w3jq-f32r). This affected anything after `</html>`, code in a second `<body>`, processing instructions such as `<?x ... ?>`, entities in the doctype, comments in a document without a body, and with `strip_tags`, the contents of `<style>`, `<script>` and other tags whose contents aren't parsed as HTML. Anything after `</body>` or `</html>` is now converted as part of the body, processing instructions are left out unless they're inside of `<pre>` or `<code>`, and the contents of those tags are escaped like any other text when they're stripped.
- Fixed a processing instruction named after bold or italic text next to such text, such as `<?b x><b>y</b>`, causing an infinite loop, since 5.2.4 with libxml older than 2.14 (GHSA-cm5w-67w7-gjjf)
- Fixed `~~~` in text starting a code block, which could then be ended by the contents of a later `<pre>`, letting the rest of them through as HTML (GHSA-rp97-j6m3-6p48). Such text is now output as `&#126;&#126;&#126;`.
- Fixed the contents of `<pre>` and `<code>` in some list items being able to become live HTML (GHSA-qwh3-w46j-mj7q). This affected ordered lists inside of a list item which follow text and don't start with a non-empty item numbered 1, and items after text or HTML directly inside of the list. Both now have a blank line before them, without which they weren't recognized as list items.
- Fixed the time taken to convert certain documents growing out of proportion to their size (GHSA-gqwm-x323-c48j). This affected empty lists at many levels of nesting or after a large sibling, empty paragraphs and other blocks at many levels of nesting when `strip_tags` is used, and many code spans or comments inside of elements which are left out, such as with `remove_nodes`.
- Fixed documents with many lines inside of deeply nested blockquotes or lists taking a very long time to convert, and using up all available memory (GHSA-w6j5-gmf8-8crp). Only the first 32 levels of blockquotes and list items, counted together, are now output as such. The contents of any further ones are kept, as separate blocks inside of the last of those levels. Inside of links, headings and other inline text, they also keep the marker on their first line.

### Fixed

- Fixed list items after a comment being indented, which could nest them inside of the item before it
- Fixed bold and italic text which starts or ends with punctuation right next to other text, such as `<strong>Note:</strong>text`, where `**Note:**text` wouldn't be recognized and the asterisks would be shown. Such text is now kept as HTML, unless `strip_tags` is used. The same goes for underscores inside of a word (#305)
- Fixed text at the start of a level 1 or 2 heading not being escaped where it looks like a list marker or thematic break, such as `<h2>1. Introduction</h2>`, which made a list item with a horizontal rule after it instead of the heading (#310)

## [5.2.6] - 2026-12-17

### Fixed

- Fixed text at the start of a list item or blockquote not being escaped where it looks like a list marker, thematic break or code fence, such as `<li>1986. A great year</li>`, which made a nested list that starts at 1986 (#306)
- Fixed consecutive line breaks inside of bold or italic text making a blank line, which ended the paragraph and broke the formatting, such as `<b>Hello<br><br>World</b>`. They're now kept as HTML, giving `**Hello<br><br>World**` (#217, #302)
- Fixed a newline straight after inline content being dropped instead of separating the words around it, such as `<a href="/u">hello</a>\nworld` becoming `[hello](/u)world`, or `<strong>one</strong>\n<strong>two</strong>` becoming `**one****two**` (#309)

## [5.2.5] - 2026-12-16

### Fixed

- Fixed emphasis around content that is just `0`, such as `<em>0</em>`, being left out (#304)
- Fixed two blank lines being output before a nested list which follows a paragraph in a list item, such as `<li><p>Item</p><ul><li>Nested</li></ul></li>` (#241, #303)
- Fixed the language of a code block being taken from any class containing `language-`, such as `no-language-detection`, rather than from the class starting with it (#307)
- Fixed a run of `#` at the end of an ATX heading, such as in `<h3>C #</h3>`, being taken as its closing sequence and left out (#299)

## [5.2.4] - 2026-12-05

### Changed

- Converting is now around 20% faster, as less work is done for each node (#291)

### Fixed

- Fixed email links whose text is the email address still being output as autolinks, such as `<test@example.com>`, when `use_autolinks` is `false` (#301)
- Fixed an extra blank line being added to the end of code blocks whose code ends in a newline, as it does in the HTML which Markdown renderers output, such as `<pre><code>echo 1;\n</code></pre>` (#300)
- Fixed links to `0`, such as `<a href="0">Test</a>`, being treated as having no destination, so that they were kept as HTML, or reduced to their text with `strip_placeholder_links` (#292)
- Fixed table captions of `0` being left out (#293)
- Fixed `<!--?xml encoding="UTF-8"-->` appearing at the start of the output with libxml 2.14 or newer, when comments are kept with `preserve_comments` or the start of the document is kept as HTML (#263, #298)
- Fixed comments kept with `preserve_comments` letting HTML in them through. A comment after other text in a paragraph was escaped, so that it was output as text, along with anything inside of it. A comment could also be ended early by a blank line or the end of a heading, or by text which browsers or Markdown parsers end comments at, such as `<!-->` or `--`. Comments are no longer escaped, are kept apart from a backslash before them, are put on one line, and are left out if they would end early (#289)
- Fixed a line of only `=` or `-` after a line break not being escaped, which made a heading out of the line before it, such as in `<p>Foo<br>=</p>`. Lines of `-` were already escaped inside of paragraphs, but not inside of list items, blockquotes or headings (#226, #286)
- Fixed emphasis next to an empty one of the same kind losing one of its delimiters, such as `<strong> </strong><strong>hello</strong>` becoming ` hello**`. Emphasis next to one of the same kind which is removed with `remove_nodes` also lost one (#252, #287)
- Fixed `&lt;/body&gt;` or `&lt;/html&gt;` in code or comments causing the document's own closing tags to be output after it, and everything from `&lt;!DOCTYPE ` in code up to the next `>` being removed, which could be the rest of the document (#254, #288)

## [5.2.3] - 2026-10-19

### Security

- Fixed the time taken to convert certain documents growing with the square of their size, rather than in proportion to it (GHSA-4xjf-2r66-5r28). This affected a long run of backslashes before inline code, content after a large list item, many comments or processing instructions outside of `<html>`, and processing instructions anywhere, as well as misplaced table parts and long runs of backslashes in table cells when `TableConverter` is used.

### Fixed

- Fixed text inside of `<pre>` and `<code>` which looked like those tags, such as `&lt;/pre&gt;`, being removed
- Fixed attribute values of `<pre>` and `<code>` containing `>` being output as part of their content
- Fixed code nested inside of other code which is kept as HTML being encoded twice

## [5.2.2] - 2026-10-18

### Fixed

- Fixed the `suppress_errors` option leaving libxml's internal error handling enabled after conversion, which affected later XML handling elsewhere in the application (#268, #269)

## [5.2.1] - 2026-10-18

### Fixed

- Fixed links whose text is a URL with percent-encoded characters shown decoded, such as `/` for `%2F`, not being output as autolinks (#248, #284). The autolink keeps the encoded URL.
- Fixed links whose text is a URL containing `_` or `*` not being output as autolinks

## [5.2.0] - 2026-10-18

### Changed

- Non-breaking spaces, as well as narrow no-break and figure spaces, are now kept as they are rather than being converted to regular spaces, so that text such as `12,50&nbsp;€` stays on one line (#258, #283). They're output as the characters themselves, not as `&nbsp;`. Where whitespace is dropped or trimmed, as in text consisting only of whitespace before a block and at the ends of paragraphs, list items, blockquotes and table cells, they now are too, so those used only for spacing still leave nothing behind.
- Emphasis next to a non-breaking space now has it moved outside of its delimiters, which couldn't otherwise be recognized

### Fixed

- Fixed headings, paragraphs and horizontal rules being output on the same line as inline content directly before them, such as an image, including inside list items (#259, #282)
- Fixed an extra blank line at the start of a code block converted from a `<pre>` whose content starts with a newline (#244, #278)
- Fixed links whose text is a URL containing `&` not being output as autolinks (#248, #281)
- Fixed a line consisting of only `-` or `+` not being escaped, which made it an empty list item
- Fixed a non-breaking space being removed from the start of a blockquote, list item or table caption, which could leave text starting with `- ` to be taken as a list
- Fixed whitespace between a block and a following `<pre>` or `<table>` being output on a line of its own

## [5.1.4] - 2026-10-10

### Security

- Fixed the time taken to convert a document growing with the square of the number of elements sharing a parent, rather than in proportion to it (GHSA-h3wg-gqjr-jjmw). This affected list items, `<pre>`, `<code>`, table rows and cells and preserved HTML tags on every version of PHP, and all other elements on older versions of PHP (seen on 8.0 and below).

## [5.1.3] - 2026-10-05

### Security

- Fixed `<pre>` and `<code>` contents being able to break out of their code block or span (GHSA-8m5h-gv5q-jmp5)
- Fixed attribute values of preserved HTML tags being able to break out of their quotes (GHSA-vc6h-86x6-wcjg)
- Fixed the `href`, `src`, `title` and `alt` of links and images being able to break out of the Markdown link or image they are output as (GHSA-r2cp-59h5-vgjj)

### Changed

These changes to the output are all part of the fixes above.

- Backticks in regular text, and in the `alt` and `title` of links and images, are now output as `&#96;`, and as `%60` in URLs. This is visible wherever the Markdown is read without being rendered.
- In the `alt` and `title` of links and images, `&`, `"`, `<`, `>`, `[`, `]`, `\`, `*` and `_` are now output as entities
- In the URLs of links and images, spaces, `"`, `<`, `>`, `[`, `]`, `\`, `*` and control characters are now percent-encoded, as are parentheses which aren't balanced or are nested more than three deep. A URL containing a space is no longer put in angle brackets.
- An image with a `title` but no `src` now has `<>` as its destination
- An email address starting with `!` or `?` is no longer output as an autolink
- Code blocks and spans now use delimiters which can't be closed by the backticks they contain, and spans are padded with spaces where needed to keep their contents intact
- `<pre>`, `<blockquote>`, `<ul>`, `<ol>`, and tables converted by `TableConverter`, are now separated from anything before them by a blank line. A list nested in a list item directly after a preserved block-level tag becomes a loose list as a result.
- Inline `<code>` is now always converted to a code span instead of sometimes becoming a fenced block
- Where Markdown might not be parsed, code is now kept as a `<code>` or `<pre>` element with its punctuation encoded as entities, which shows as such if the Markdown is rendered with HTML escaped. This applies to:
    - inline `<code>` on the same lines as a preserved block-level tag, such as the first paragraph inside a `<div>` when `strip_tags` is disabled, or after a preserved comment
    - `<pre>` inside of emphasis, a link, a heading or a paragraph, or inside of a list which is the first thing in a list item
    - code inside of a list item which isn't in a list, or which follows something other than a list item
- A `<pre>` containing several `<code>` elements, or other content alongside one, now becomes a single code block without a language
- Adjacent code spans, and a code span following an unescaped backslash, are now separated by a space, and empty `<code>` elements are omitted
- The `language-*` class of a code block is now found among classes separated by any whitespace, and has backticks removed
- Attribute values of preserved HTML tags are no longer entity-decoded, so they now contain `&amp;`, `&quot;` and `&#xA;` where the decoded characters used to be, and `&#96;` in place of a backtick
- Line breaks in the `alt` and `title` of links and images are now replaced by a space, and percent-encoded in URLs
- A list marker at the start of a `<code>` following a `<br>` in a list item is no longer escaped
- The contents of a list item numbered 100 or higher are now indented far enough to stay part of it, and an `<ol>` with a `start` which isn't a valid list number is numbered from 1
- Processing instructions before the root element are now output at the start of the body, like comments
- With `TableConverter`:
    - a table's caption is now separated from its rows by a blank line, as is a row which isn't in a table from whatever is around it
    - code inside of a table is kept as HTML, as above, when the table also contains a caption, a `<pre>`, or anything else which is kept as HTML
    - all code in a document is kept as HTML when any part of a table in it is out of place, such as a cell outside of a row, or one table inside of another

Custom converters aren't covered by these protections, with two exceptions: a blank line is still put before `<pre>`, `<blockquote>`, `<ul>`, `<ol>` and `<table>` when they have one, and inline `<code>` is still kept as HTML where Markdown might not be parsed. A custom converter which outputs block-level HTML of its own around its contents has to protect any code inside of it itself.

## [5.1.2] - 2026-09-07

### Fixed

- Fixed `start="0"` on ordered lists being ignored (#277)

## [5.1.1] - 2023-07-12

### Fixed

- Fixed `<pre>` tags with attributes not being parsed (#215, #238)
- Fixed missing type checks and coercions

## [5.1.0] - 2022-03-02

### Changed

 - Changed horizontal rule style (#218, #219)

### Fixed

 - Fixed `Element::getValue()` not handling possible nulls

## [5.0.2] - 2021-11-06

### Fixed

 - Fixed missplaced comment nodes appearing at the start of the HTML input (#212)

## [5.0.1] - 2021-09-17

### Fixed

 - Fixed lists not using the correct amount of indentation (#211)

## [5.0.0] - 2021-03-28

### Added

 - Added support for tables (#203)
    - This feature is disable by default - see README for how to enable it
 - Added new `strip_placeholder_links` option to strip `<a>` tags without `href` attributes (#196)
 - Added new methods to `ElementInterface`:
    - `hasParent()`
    - `getNextSibling()`
    - `getPreviousSibling()`
    - `getListItemLevel()`
 - Added several parameter and return types across all classes
 - Added new `PreConverterInterface` to allow converters to perform any necessary pre-parsing

### Changed

 - Supported PHP versions increased to PHP 7.2 - 8.0
 - `HtmlConverter::convert()` may now throw a `\RuntimeException` when unexpected `DOMDocument`-related errors occur

### Fixed

 - Fixed complex nested lists containing heading and paragraphs (#198)
 - Fixed consecutive emphasis producing incorrect markdown (#202)

## [4.10.0] - 2020-06-30
### Added

 - Added the ability to disable autolinking with a configuration option (#187, #188)

## [4.9.1] - 2019-12-27
### Fixed
 - Fixed issue with HTML entity escaping in text (#184)

## [4.9.0] - 2019-11-02
### Added
 - Added new option to preserve comments (#177, #179)

## [4.8.3] - 2019-10-31
### Fixed
 - Fixed whitespace preservation around `<code>` tags (#174, #178)

## [4.8.2] - 2019-08-02
### Fixed
 - Fixed headers not being placed onto a new line in some cases (#172)
 - Fixed handling of links containing spaces (#175)

### Removed
 - Removed support for HHVM

## [4.8.1] - 2018-12-24
### Added
 - Added support for PHP 7.3

### Fixed
 - Fixed paragraphs following tables (#165, #166)
 - Fixed incorrect list item escaping (#168, #169)

## [4.8.0] - 2018-09-18
### Added
 - Added support for email auto-linking
 - Added a new interface (`HtmlConverterInterface`) for the main `HtmlConverter` class
 - Added additional test cases (#14)

### Changed
 - The `italic_style` option now defaults to `'*'` so that in-word emphasis is handled properly (#75)

### Fixed
 - Fixed several issues of `<code>` and `<pre>` tags not converting to blocks or inlines properly (#26, #70, #102, #140, #161, #162)
 - Fixed in-word emphasis using underscores as delimiter (#75)
 - Fixed character escaping inside of `<div>` elements
 - Fixed header edge cases

### Deprecated
 - The `bold_style` and `italic_style` options have been deprecated (#75)

## [4.7.0] - 2018-05-19
### Added
 - Added `setOptions()` function for chainable calling (#149)
 - Added new `list_item_style_alternate` option for converting every-other list with a different character (#155)

### Fixed
 - Fixed insufficient newlines after code blocks (#144, #148)
 - Fixed trailing spaces not being preserved in link anchors (#157)
 - Fixed list-like lines not being escaped inside of lists items (#159)

## [4.6.2]
### Fixed
 - Fixed issue with emphasized spaces (#146)

## [4.6.1]
### Fixed
 - Fixed conversion of `<pre>` tags (#145)

## [4.6.0]
### Added
 - Added support for ordered lists starting at numbers other than 1

### Fixed
 - Fixed overly-eager escaping of list-like text (#141)

## [4.5.0]
### Added
 - Added configuration option for list item style (#135, #136)

## [4.4.1]

### Fixed
 - Fixed autolinking of invalid URLs (#129)

## [4.4.0]

### Added
 - Added `hard_break` configuration option (#112, #115)
 - The `HtmlConverter` can now be instantiated with an `Environment` (#118)

### Fixed
 - Fixed handling of paragraphs in list item elements (#47, #110)
 - Fixed phantom spaces when newlines follow `br` elements (#116, #117)
 - Fixed link converter not sanitizing inner spaces properly (#119, #120)

## [4.3.1]
### Changed
 - Revised the sanitization implementation (#109)

### Fixed
 - Fixed tag-like content not being escaped (#67, #109)
 - Fixed thematic break-like content not being escaped (#65, #109)
 - Fixed codefence-like content not being escaped (#64, #109)

## [4.3.0]
### Added
 - Added full support for PHP 7.0 and 7.1

### Changed
 - Changed `<pre>` and `<pre><code>` conversions to use backticks instead of indendation (#102)

### Fixed
 - Fixed issue where specified code language was not preserved (#70, #102)
 - Fixed issue where `<code>` tags nested in `<pre>` was not converted properly (#70, #102)
 - Fixed header-like content not being escaped (#76, #105)
 - Fixed blockquote-like content not being escaped (#77, #103)
 - Fixed ordered list-like content not being escaped (#73, #106)
 - Fixed unordered list-like content not being escaped (#71, #107)

## [4.2.2]
### Fixed
 - Fixed sanitization bug which sometimes removes desired content (#63, #101)

## [4.2.1]
### Fixed
 - Fixed path to autoload.php when used as a library (#98)
 - Fixed edge case for tags containing only whitespace (#99)

### Removed
 - Removed double HTML entity decoding, as this is not desireable (#60)

## [4.2.0]

### Added
 - Added the ability to invoke HtmlConverter objects as functions (#85)

### Fixed
 - Fixed improper handling of nested list items (#19 and #84)
 - Fixed preceeding or trailing spaces within emphasis tags (#83)

## [4.1.1]

### Fixed
 - Fixed conversion of empty paragraphs (#78)
 - Fixed `preg_replace` so it wouldn't break UTF-8 characters (#79)

## [4.1.0]

### Added
 - Added `bin/html-to-markdown` script

### Changed
 - Changed default italic character to `_` (#58)

## [4.0.1]

### Fixed
 - Added escaping to avoid * and _ in a text being rendered as emphasis (#48)

### Removed
 - Removed the demo (#51)
 - `.styleci.yml` and `CONTRIBUTING.md` are no longer included in distributions (#50)

## [4.0.0]

This release changes the visibility of several methods/properties. #42 and #43 brought to light that some visiblities were
not ideally set, so this releases fixes that. Moving forwards this should reduce the chance of introducing BC-breaking changes.

### Added
 - Added new `HtmlConverter::getEnvironment()` method to expose the `Environment` (#42, #43)

### Changed
 - Changed `Environment::addConverter()` from `protected` to `public`, enabling custom converters to be added (#42, #43)
 - Changed `HtmlConverter::createDOMDocument()` from `protected` to `private`
 - Changed `Element::nextCached` from `protected` to `private`
 - Made the `Environment` class `final`

## [3.1.1]
### Fixed
 - Empty HTML strings now result in empty Markdown documents (#40, #41)

## [3.1.0]
### Added
 - Added new `equals` method to `Element` to check for equality

### Changes
 - Use Linux line endings consistently instead of plaform-specific line endings (#36)

### Fixed
 - Cleaned up code style

## [3.0.0]
### Changed
 - Changed namespace to `League\HTMLToMarkdown`
 - Changed packagist name to `league/html-to-markdown`
 - Re-organized code into several separate classes
 - `<a>` tags with identical href and inner text are now rendered using angular bracket syntax (#31)
 - `<div>` elements are now treated as block-level elements (#33)

## [2.2.2]
### Added
 - Added support for PHP 5.6 and HHVM
 - Enabled testing against PHP 7 nightlies
 - Added this CHANGELOG.md

### Fixed
 - Fixed whitespace preservation between inline elements (#9 and #10)

## [2.2.1]
### Fixed
 - Preserve placeholder links (#22)

## [2.2.0]
### Added
 - Added CircleCI config

### Changed
 - `<pre>` blocks are now treated as code elements

### Removed
 - Dropped support for PHP 5.2
 - Removed incorrect README comment regarding `#text` nodes (#17)

## [2.1.2]
### Added
 - Added the ability to blacklist/remove specific node types (#11)

### Changed
 - Line breaks are now placed after divs instead of before them
 - Newlines inside of link texts are now removed
 - Updated the minimum PHPUnit version to 4.*

## [2.1.1]
### Added
 - Added options to customize emphasis characters

## [2.1.0]
### Added
 - Added option to strip HTML tags without Markdown equivalents
 - Added `convert()` method for converter reuse
 - Added ability to set options after instance construction
 - Documented the required PHP extensions (#4)

### Changed
 - ATX style now used for h1 and h2 tags inside blockquotes

### Fixed
 - Newlines inside blockquotes are now started with a bracket
 - Fixed some incorrect docblocks
 - `__toString()` now returns an empty string if input is empty
 - Convert head tag if body tag is empty (#7)
 - Preserve special characters inside tags without md equivalents (#6)


## [2.0.1]
### Fixed
 - Fixed first line indentation for multi-line code blocks
 - Fixed consecutive anchors get separating spaces stripped (#3)

## [2.0.0]
### Added
 - Initial release

[unreleased]: https://github.com/thephpleague/html-to-markdown/compare/5.4.0...master
[5.4.0]: https://github.com/thephpleague/html-to-markdown/compare/5.3.1...5.4.0
[5.3.1]: https://github.com/thephpleague/html-to-markdown/compare/5.3.0...5.3.1
[5.3.0]: https://github.com/thephpleague/html-to-markdown/compare/5.2.11...5.3.0
[5.2.11]: https://github.com/thephpleague/html-to-markdown/compare/5.2.10...5.2.11
[5.2.10]: https://github.com/thephpleague/html-to-markdown/compare/5.2.9...5.2.10
[5.2.9]: https://github.com/thephpleague/html-to-markdown/compare/5.2.8...5.2.9
[5.2.8]: https://github.com/thephpleague/html-to-markdown/compare/5.2.7...5.2.8
[5.2.7]: https://github.com/thephpleague/html-to-markdown/compare/5.2.6...5.2.7
[5.2.6]: https://github.com/thephpleague/html-to-markdown/compare/5.2.5...5.2.6
[5.2.5]: https://github.com/thephpleague/html-to-markdown/compare/5.2.4...5.2.5
[5.2.4]: https://github.com/thephpleague/html-to-markdown/compare/5.2.3...5.2.4
[5.2.3]: https://github.com/thephpleague/html-to-markdown/compare/5.2.2...5.2.3
[5.2.2]: https://github.com/thephpleague/html-to-markdown/compare/5.2.1...5.2.2
[5.2.1]: https://github.com/thephpleague/html-to-markdown/compare/5.2.0...5.2.1
[5.2.0]: https://github.com/thephpleague/html-to-markdown/compare/5.1.4...5.2.0
[5.1.4]: https://github.com/thephpleague/html-to-markdown/compare/5.1.3...5.1.4
[5.1.3]: https://github.com/thephpleague/html-to-markdown/compare/5.1.2...5.1.3
[5.1.2]: https://github.com/thephpleague/html-to-markdown/compare/5.1.1...5.1.2
[5.1.1]: https://github.com/thephpleague/html-to-markdown/compare/5.1.0...5.1.1
[5.1.0]: https://github.com/thephpleague/html-to-markdown/compare/5.0.2...5.1.0
[5.0.2]: https://github.com/thephpleague/html-to-markdown/compare/5.0.1...5.0.2
[5.0.1]: https://github.com/thephpleague/html-to-markdown/compare/5.0.0...5.0.1
[5.0.0]: https://github.com/thephpleague/html-to-markdown/compare/4.10.0...5.0.0
[4.10.0]: https://github.com/thephpleague/html-to-markdown/compare/4.9.1...4.10.0
[4.9.1]: https://github.com/thephpleague/html-to-markdown/compare/4.9.0...4.9.1
[4.9.0]: https://github.com/thephpleague/html-to-markdown/compare/4.8.3...4.9.0
[4.8.3]: https://github.com/thephpleague/html-to-markdown/compare/4.8.2...4.8.3
[4.8.2]: https://github.com/thephpleague/html-to-markdown/compare/4.8.1...4.8.2
[4.8.1]: https://github.com/thephpleague/html-to-markdown/compare/4.8.0...4.8.1
[4.8.0]: https://github.com/thephpleague/html-to-markdown/compare/4.7.0...4.8.0
[4.7.0]: https://github.com/thephpleague/html-to-markdown/compare/4.6.2...4.7.0
[4.6.2]: https://github.com/thephpleague/html-to-markdown/compare/4.6.1...4.6.2
[4.6.1]: https://github.com/thephpleague/html-to-markdown/compare/4.6.0...4.6.1
[4.6.0]: https://github.com/thephpleague/html-to-markdown/compare/4.5.0...4.6.0
[4.5.0]: https://github.com/thephpleague/html-to-markdown/compare/4.4.1...4.5.0
[4.4.1]: https://github.com/thephpleague/html-to-markdown/compare/4.4.0...4.4.1
[4.4.0]: https://github.com/thephpleague/html-to-markdown/compare/4.3.1...4.4.0
[4.3.1]: https://github.com/thephpleague/html-to-markdown/compare/4.3.0...4.3.1
[4.3.0]: https://github.com/thephpleague/html-to-markdown/compare/4.2.2...4.3.0
[4.2.2]: https://github.com/thephpleague/html-to-markdown/compare/4.2.1...4.2.2
[4.2.1]: https://github.com/thephpleague/html-to-markdown/compare/4.2.0...4.2.1
[4.2.0]: https://github.com/thephpleague/html-to-markdown/compare/4.1.1...4.2.0
[4.1.1]: https://github.com/thephpleague/html-to-markdown/compare/4.1.0...4.1.1
[4.1.0]: https://github.com/thephpleague/html-to-markdown/compare/4.0.1...4.1.0
[4.0.1]: https://github.com/thephpleague/html-to-markdown/compare/4.0.0...4.0.1
[4.0.0]: https://github.com/thephpleague/html-to-markdown/compare/3.1.1...4.0.0
[3.1.1]: https://github.com/thephpleague/html-to-markdown/compare/3.1.0...3.1.1
[3.1.0]: https://github.com/thephpleague/html-to-markdown/compare/3.0.0...3.1.0
[3.0.0]: https://github.com/thephpleague/html-to-markdown/compare/2.2.2...3.0.0
[2.2.2]: https://github.com/thephpleague/html-to-markdown/compare/2.2.1...2.2.2
[2.2.1]: https://github.com/thephpleague/html-to-markdown/compare/2.2.0...2.2.1
[2.2.0]: https://github.com/thephpleague/html-to-markdown/compare/2.1.2...2.2.0
[2.1.2]: https://github.com/thephpleague/html-to-markdown/compare/2.1.1...2.1.2
[2.1.1]: https://github.com/thephpleague/html-to-markdown/compare/2.1.0...2.1.1
[2.1.0]: https://github.com/thephpleague/html-to-markdown/compare/2.0.1...2.1.0
[2.0.1]: https://github.com/thephpleague/html-to-markdown/compare/2.0.0...2.0.1
[2.0.0]: https://github.com/thephpleague/html-to-markdown/compare/775f91e...2.0.0

