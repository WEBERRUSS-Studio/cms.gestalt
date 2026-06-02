<?php

declare(strict_types=1);

namespace gestalt;

class Str
{
    public static function slug(string $string): string
    {
        if (function_exists('transliterator_transliterate')) {
            $string = transliterator_transliterate('Any-Latin; Latin-ASCII', $string);
        }
        $string = str_replace(['ä','ö','ü','Ä','Ö','Ü','ß'], ['ae','oe','ue','Ae','Oe','Ue','ss'], $string);
        $string = strtolower($string);
        $string = preg_replace('/[^a-z0-9]+/', '-', $string);
        return trim($string, '-');
    }

    public static function markdown(string $content): string
    {
        $lines = explode("\n", trim($content));
        $p = [];
        $c = '';
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                if ($c !== '') { $p[] = $c; $c = ''; }
            } else {
                if (preg_match('/^#{1,6}\s+(.*)$/', $line, $m)) {
                    if ($c) { $p[] = '<p>'.$c.'</p>'; $c = ''; }
                    $level = strlen(preg_replace('/^(#{1,6})\s+.*/', '$1', $line));
                    $p[] = "<h{$level}>".self::parseInlineMarkdown($m[1])."</h{$level}>";
                    continue;
                }
                if (preg_match('/^(---|\*\*\*|___)$/', $line)) {
                    if ($c) { $p[] = '<p>'.$c.'</p>'; $c = ''; }
                    $p[] = '<hr>';
                    continue;
                }
                if (preg_match('/^\-\s+(.*)$/', $line, $m)) {
                    if ($c) { $p[] = '<p>'.$c.'</p>'; $c = ''; }
                    $p[] = '<li>'.self::parseInlineMarkdown($m[1]).'</li>';
                    continue;
                }
                $c .= self::parseInlineMarkdown($line) . ' ';
            }
        }
        if ($c !== '') { $p[] = '<p>'.trim($c).'</p>'; }
        return implode("\n", $p);
    }

    private static function parseInlineMarkdown(string $text): string
    {
        $text = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $text);
        $text = preg_replace('/__(.+?)__/', '<strong>$1</strong>', $text);
        $text = preg_replace('/\*(.+?)\*/', '<em>$1</em>', $text);
        $text = preg_replace('/_(.+?)_/', '<em>$1</em>', $text);
        $text = preg_replace('/~~(.+?)~~/', '<del>$1</del>', $text);
        $text = preg_replace('/`(.+?)`/', '<code>$1</code>', $text);
        $text = preg_replace_callback('/\[(.+?)\]\((.+?)\)/', function($m) {
            $href = trim($m[2]);
            if (stripos($href, 'javascript:') === 0 || stripos($href, 'data:text/html') === 0) {
                return htmlspecialchars($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
            // Prepend BASE_URL to root-relative links (starting with /)
            if (strlen($href) > 0 && $href[0] === '/' && defined('BASE_URL') && BASE_URL !== '') {
                $href = BASE_URL . $href;
            }
            return '<a href="'.htmlspecialchars($href, ENT_QUOTES | ENT_HTML5, 'UTF-8').'">'.htmlspecialchars($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8').'</a>';
        }, $text);
        $text = preg_replace_callback('/!\[(.+?)\]\((.+?)\)/', function($m) {
            $src = trim($m[2]);
            // Prepend BASE_URL to root-relative image paths (starting with /)
            if (strlen($src) > 0 && $src[0] === '/' && defined('BASE_URL') && BASE_URL !== '') {
                $src = BASE_URL . $src;
            }
            return '<img src="'.htmlspecialchars($src, ENT_QUOTES | ENT_HTML5, 'UTF-8').'" alt="'.htmlspecialchars($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8').'">';
        }, $text);
        return $text;
    }

    public static function truncate(string $string, int $length = 100, string $suffix = '...'): string
    {
        return mb_strlen($string, 'UTF-8') <= $length ? $string : mb_substr($string, 0, $length, 'UTF-8') . $suffix;
    }

    public static function singular(string $word): string
    {
        $lower = strtolower($word);
        if (in_array($lower, ['news','series','species','fish','sheep','moose','deer'])) {
            return $word;
        }
        if (str_ends_with($lower, 's') && !str_ends_with($lower, 'ss')) {
            return substr($word, 0, -1);
        }
        return $word;
    }
}
