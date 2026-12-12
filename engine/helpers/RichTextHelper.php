<?php

/**
 * Rich Text Helper Functions
 * Utilities for working with rich text content
 */

class RichTextHelper
{
    /**
     * Sanitize and display rich text HTML content
     * 
     * @param string|null $html The HTML content to sanitize
     * @param bool $stripImages Remove images from output
     * @return string Safe HTML for display
     */
    public static function display(?string $html, bool $stripImages = false): string
    {
        if (empty($html)) {
            return '';
        }

        // Content written before the rich text editor is Markdown
        if (!self::isHtml($html)) {
            $html = (new Parsedown())->text($html);
        }

        return self::purifier($stripImages)->purify(self::normalizeQuillMarkup($html));
    }

    /** @var array<string, HTMLPurifier> one instance per configuration */
    private static array $purifiers = [];

    /**
     * Allow-list sanitizer: everything not listed (scripts, event handlers, styles,
     * iframes, svg, javascript: and data: URIs...) is removed
     */
    private static function purifier(bool $stripImages): HTMLPurifier
    {
        $key = $stripImages ? 'no-images' : 'default';
        if (isset(self::$purifiers[$key])) {
            return self::$purifiers[$key];
        }

        // style is only kept on inline tags (text colour / highlight) and list items (checklists),
        // and limited to the properties below
        $allowed = 'p,br,span[style],strong[style],b[style],em[style],i[style],u[style],s[style],del,'
            . 'blockquote,pre,code,hr,h1,h2,h3,h4,h5,h6,ul,ol,li[style],a[href|title|style],'
            . 'table,thead,tbody,tr,th,td';
        if (!$stripImages) {
            $allowed .= ',img[src|alt|title|width|height]';
        }

        $config = HTMLPurifier_Config::createDefault();
        $config->set('HTML.Allowed', $allowed);
        $config->set('CSS.AllowedProperties', ['color', 'background-color', 'list-style-type']);
        $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true, 'tel' => true]);
        // Links open in a new tab, with rel="noopener noreferrer"
        $config->set('HTML.TargetBlank', true);
        $config->set('Attr.AllowedFrameTargets', ['_blank']);

        $cache_dir = base_path() . '/database/cache/htmlpurifier';
        if (is_dir($cache_dir) || @mkdir($cache_dir, 0775, true)) {
            $config->set('Cache.SerializerPath', $cache_dir);
        } else {
            $config->set('Cache.DefinitionImpl', null);
        }

        return self::$purifiers[$key] = new HTMLPurifier($config);
    }

    /**
     * Quill 2 stores every list as a flat <ol> whose items carry data-list="ordered|bullet|
     * checked|unchecked" and a ql-indent-N class for nesting, and code blocks as nested <div>s:
     * all of this only renders properly inside the editor, so turn it into standard HTML
     * (nested <ul>/<ol>, checklists as ☐/☑ items) that also works in emails
     */
    private static function normalizeQuillMarkup(string $html): string
    {
        if (!str_contains($html, 'data-list=') && !str_contains($html, 'ql-code-block')) {
            return $html;
        }

        $doc = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="richtext-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($doc);

        foreach (iterator_to_array($xpath->query('//ol[li[@data-list]]')) as $ol) {
            self::rebuildQuillList($doc, $ol);
        }

        // <div class="ql-code-block-container"><div class="ql-code-block">line</div>... -> <pre><code>
        foreach (iterator_to_array($xpath->query('//div[contains(@class, "ql-code-block-container")]')) as $container) {
            $lines = [];
            foreach ($xpath->query('.//div[contains(@class, "ql-code-block")]', $container) as $line) {
                $lines[] = $line->textContent;
            }
            $pre = $doc->createElement('pre');
            $pre->appendChild($doc->createElement('code'))->appendChild($doc->createTextNode(implode("\n", $lines)));
            $container->parentNode->replaceChild($pre, $container);
        }

        $root = $xpath->query('//div[@id="richtext-root"]')->item(0);
        $result = '';
        foreach ($root->childNodes as $child) {
            $result .= $doc->saveHTML($child);
        }
        return $result;
    }

    /**
     * Replace a flat Quill list by nested <ul>/<ol>, a new list starting whenever the type
     * changes at a given level
     */
    private static function rebuildQuillList(DOMDocument $doc, DOMElement $ol): void
    {
        /** @var array<int, array{level: int, type: string, list: DOMElement}> $stack open lists, innermost last */
        $stack = [];
        foreach (iterator_to_array($ol->childNodes) as $li) {
            if (!$li instanceof DOMElement || $li->tagName !== 'li') {
                continue;
            }
            $type = $li->getAttribute('data-list') ?: 'bullet';
            $type = in_array($type, ['checked', 'unchecked']) ? 'check' : $type;
            $level = preg_match('/\bql-indent-(\d+)\b/', $li->getAttribute('class'), $m) ? (int) $m[1] : 0;

            // Close deeper lists, and the list at this level if its type differs
            while ($stack && (end($stack)['level'] > $level
                || (end($stack)['level'] === $level && end($stack)['type'] !== $type))) {
                array_pop($stack);
            }

            if (!$stack || end($stack)['level'] < $level) {
                $list = $doc->createElement($type === 'ordered' ? 'ol' : 'ul');
                if (!$stack) {
                    $ol->parentNode->insertBefore($list, $ol);
                } else {
                    // A sub-list goes inside the last item of its parent list
                    $parent = end($stack)['list'];
                    ($parent->lastChild instanceof DOMElement ? $parent->lastChild : $parent)->appendChild($list);
                }
                $stack[] = ['level' => $level, 'type' => $type, 'list' => $list];
            }

            if ($type === 'check') {
                $li->setAttribute('style', 'list-style-type: none');
                // U+FE0E: plain ☑ glyph instead of the emoji, to match ☐
                $box = $li->getAttribute('data-list') === 'checked' ? "☑\u{FE0E}" : '☐';
                $li->insertBefore($doc->createTextNode($box . ' '), $li->firstChild);
            }
            $li->removeAttribute('data-list');
            $li->removeAttribute('class');
            end($stack)['list']->appendChild($li);
        }
        $ol->parentNode->removeChild($ol);
    }

    /**
     * Whether content comes from the rich text editor, which always wraps it in block tags,
     * rather than being legacy Markdown
     */
    public static function isHtml(?string $content): bool
    {
        return preg_match('/<(p|h[1-6]|ul|ol|blockquote|pre)\b[^>]*>/i', $content ?? '') === 1;
    }

    /**
     * Extract plain text from rich text HTML
     * 
     * @param string|null $html The HTML content
     * @param int $maxLength Maximum length (0 = no limit)
     * @return string Plain text
     */
    public static function toPlainText(?string $html, int $maxLength = 0): string
    {
        if (empty($html)) {
            return '';
        }

        // Convert <br> and <p> to line breaks
        $html = preg_replace('/<br\s*\/?>/i', "\n", $html);
        $html = preg_replace('/<\/p>/i', "\n\n", $html);

        // Strip all HTML tags
        $text = strip_tags($html);

        // Clean up whitespace
        $text = preg_replace('/\n\n+/', "\n\n", $text);
        $text = trim($text);

        // Truncate if needed
        if ($maxLength > 0 && mb_strlen($text) > $maxLength) {
            $text = mb_substr($text, 0, $maxLength) . '...';
        }

        return $text;
    }

    /**
     * Create a preview/excerpt from rich text
     * 
     * @param string|null $html The HTML content
     * @param int $length Length of preview
     * @param bool $preserveFormatting Keep basic formatting
     * @return string Preview text
     */
    public static function preview(?string $html, int $length = 150, bool $preserveFormatting = false): string
    {
        if (empty($html)) {
            return '';
        }

        if ($preserveFormatting) {
            // Keep basic formatting tags
            $text = strip_tags($html, '<strong><em><b><i>');
            $text = self::toPlainText($text, $length);
        } else {
            $text = self::toPlainText($html, $length);
        }

        return $text;
    }

    /**
     * Check if content has embedded images
     * 
     * @param string|null $html The HTML content
     * @return bool True if images found
     */
    public static function hasImages(?string $html): bool
    {
        if (empty($html)) {
            return false;
        }

        return preg_match('/<img[^>]+>/i', $html) === 1;
    }

    /**
     * Extract image URLs from content
     * 
     * @param string|null $html The HTML content
     * @return array Array of image URLs
     */
    public static function extractImageUrls(?string $html): array
    {
        if (empty($html)) {
            return [];
        }

        preg_match_all('/<img[^>]+src=["\']([^"\']+)["\']/i', $html, $matches);

        return $matches[1] ?? [];
    }

    /**
     * Convert markdown to HTML (simple conversion)
     * Useful for migrating existing markdown content
     * 
     * @param string|null $markdown Markdown content
     * @return string HTML content
     */
    public static function markdownToHtml(?string $markdown): string
    {
        if (empty($markdown)) {
            return '';
        }

        // This is a simple conversion, for full markdown use a library like Parsedown
        $html = $markdown;

        // Headers
        $html = preg_replace('/^### (.+)$/m', '<h3>$1</h3>', $html);
        $html = preg_replace('/^## (.+)$/m', '<h2>$1</h2>', $html);
        $html = preg_replace('/^# (.+)$/m', '<h1>$1</h1>', $html);

        // Bold
        $html = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $html);

        // Italic
        $html = preg_replace('/\*(.+?)\*/', '<em>$1</em>', $html);

        // Links
        $html = preg_replace('/\[(.+?)\]\((.+?)\)/', '<a href="$2" target="_blank">$1</a>', $html);

        // Line breaks to paragraphs
        $paragraphs = explode("\n\n", $html);
        $html = '<p>' . implode('</p><p>', $paragraphs) . '</p>';

        return $html;
    }

    /**
     * Estimate reading time for content
     * 
     * @param string|null $html The HTML content
     * @param int $wordsPerMinute Average reading speed
     * @return int Reading time in minutes
     */
    public static function estimateReadingTime(?string $html, int $wordsPerMinute = 200): int
    {
        if (empty($html)) {
            return 0;
        }

        $text = self::toPlainText($html);
        $wordCount = str_word_count($text);

        return max(1, (int) ceil($wordCount / $wordsPerMinute));
    }

    /**
     * Get word count from rich text
     * 
     * @param string|null $html The HTML content
     * @return int Word count
     */
    public static function wordCount(?string $html): int
    {
        if (empty($html)) {
            return 0;
        }

        $text = self::toPlainText($html);
        return str_word_count($text);
    }

    /**
     * Wrap content in a display container with proper styling
     * 
     * @param string|null $html The HTML content
     * @param string $class Additional CSS classes
     * @return string Wrapped HTML
     */
    public static function wrap(?string $html, string $class = ''): string
    {
        if (empty($html)) {
            return '';
        }

        $safeHtml = self::display($html);
        $classes = trim("richtext-content " . $class);

        return "<div class=\"{$classes}\">{$safeHtml}</div>";
    }
}

// Global helper function for convenience
if (!function_exists('richtext')) {
    /**
     * Display rich text content safely
     * 
     * @param string|null $html Rich text HTML content
     * @param bool $stripImages Remove images
     * @return string Safe HTML
     */
    function richtext(?string $html, bool $stripImages = false): string
    {
        return RichTextHelper::display($html, $stripImages);
    }
}

if (!function_exists('richtext_preview')) {
    /**
     * Create a preview from rich text
     * 
     * @param string|null $html Rich text HTML content
     * @param int $length Preview length
     * @return string Preview text
     */
    function richtext_preview(?string $html, int $length = 150): string
    {
        return RichTextHelper::preview($html, $length);
    }
}

if (!function_exists('richtext_plain')) {
    /**
     * Convert rich text to plain text
     * 
     * @param string|null $html Rich text HTML content
     * @param int $maxLength Maximum length
     * @return string Plain text
     */
    function richtext_plain(?string $html, int $maxLength = 0): string
    {
        return RichTextHelper::toPlainText($html, $maxLength);
    }
}
