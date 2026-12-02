<?php

declare(strict_types=1);
use Smalot\PdfParser\Parser;

// Bounded subprocess used by the private preparation tool; never an HTTP endpoint.
require dirname(__DIR__).'/vendor/autoload.php';

try {
    $document = (new Parser)->parseFile($argv[1]);
    $pages = $document->getPages();
    if (count($pages) < 1) {
        throw new RuntimeException('PDF has no readable pages');
    }
    $excerpt = '';
    foreach ($pages as $page) {
        $text = $page->getText();
        if (mb_strlen($excerpt) < 4000) {
            $excerpt .= mb_substr($text, 0, 4000 - mb_strlen($excerpt));
        }
    }
    echo json_encode(['pages' => count($pages), 'text_excerpt' => $excerpt], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $error) {
    fwrite(STDERR, "PDF readability validation failed\n");
    exit(1);
}
