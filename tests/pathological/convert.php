#!/usr/bin/env php
<?php

declare(strict_types=1);

use League\HTMLToMarkdown\Converter\CodeConverter;
use League\HTMLToMarkdown\Converter\ConverterInterface;
use League\HTMLToMarkdown\Converter\StrikethroughConverter;
use League\HTMLToMarkdown\Converter\TableConverter;
use League\HTMLToMarkdown\ElementInterface;
use League\HTMLToMarkdown\HtmlConverter;

require_once __DIR__ . '/../../vendor/autoload.php';

ini_set('display_errors', 'stderr');

$html = stream_get_contents(STDIN);
if ($html === false || $html === '') {
    fwrite(STDERR, "No input provided\n");
    exit(1);
}

$options = json_decode($argv[1] ?? '[]', true);

$converter = new HtmlConverter(is_array($options) ? $options : []);
if (($argv[2] ?? null) === 'table') {
    $converter->getEnvironment()->addConverter(new TableConverter());
} elseif (($argv[2] ?? null) === 'strikethrough') {
    $converter->getEnvironment()->addConverter(new StrikethroughConverter());
} elseif (($argv[2] ?? null) === 'wrapped-code') {
    $converter->getEnvironment()->addConverter(new class implements ConverterInterface {
        public function convert(ElementInterface $element): string
        {
            return (new CodeConverter())->convert($element);
        }

        /** @return string[] */
        public function getSupportedTags(): array
        {
            return ['code'];
        }
    });
}

echo $converter->convert($html);
