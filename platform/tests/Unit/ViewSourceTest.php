<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class ViewSourceTest extends TestCase
{
    /**
     * Blade tokenizes templates with token_get_all(), so a literal PHP open tag in a template (even inside
     * a code sample string) switches the tokenizer into PHP mode; on PHP 8.4 that broke the webhooks docs page.
     */
    public function test_no_template_contains_a_php_open_tag(): void
    {
        $bad = [];
        $dir = dirname(__DIR__, 2).'/resources/views';
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir)) as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php')
                && preg_match('/<\?(php|=)/', file_get_contents($file->getPathname()))) {
                $bad[] = substr($file->getPathname(), strlen($dir) + 1);
            }
        }
        $this->assertSame([], $bad);
    }
}
