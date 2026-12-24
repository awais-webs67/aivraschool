<?php

namespace App\Support;

use Illuminate\Support\Str;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Cleans HTML written in the question editor before it is saved. Only what the editor makes is kept:
 * text formatting, lists, tables, maths (data-latex), text direction and alignment, and pictures uploaded
 * to this site. Scripts, event handlers, styles other than text-align and outside links are removed,
 * so a paper can be opened safely by the principal and printed.
 */
class RichText
{
    protected static ?HtmlSanitizer $sanitizer = null;

    public static function clean(?string $html): string
    {
        $html = trim((string) $html);
        if ($html === '' || $html === '<p></p>') {
            return '';
        }

        $clean = (self::$sanitizer ??= self::make())->sanitize($html);

        // A picture whose address was removed (not from this site) leaves nothing to show.
        return trim(preg_replace('#<img(?![^>]*\ssrc=)[^>]*/?>#', '', $clean));
    }

    /** Plain words, for search and previews. */
    public static function text(?string $html, int $limit = 0): string
    {
        $text = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(str_replace(['</p>', '<br>', '</li>'], ' ', (string) $html)))));

        return $limit > 0 ? Str::limit($text, $limit) : $text;
    }

    protected static function make(): HtmlSanitizer
    {
        $block = ['dir', 'style'];
        $config = (new HtmlSanitizerConfig)
            ->allowElement('p', $block)
            ->allowElement('h3', $block)
            ->allowElement('h4', $block)
            ->allowElement('blockquote', $block)
            ->allowElement('ul', ['dir'])
            ->allowElement('ol', ['dir', 'start', 'type'])
            ->allowElement('li', $block)
            ->allowElement('br')
            ->allowElement('hr')
            ->allowElement('strong')
            ->allowElement('b')
            ->allowElement('em')
            ->allowElement('i')
            ->allowElement('u')
            ->allowElement('s')
            ->allowElement('sub')
            ->allowElement('sup')
            ->allowElement('table')
            ->allowElement('colgroup')
            ->allowElement('col')
            ->allowElement('tbody')
            ->allowElement('thead')
            ->allowElement('tr')
            ->allowElement('th', ['colspan', 'rowspan', 'colwidth', 'style'])
            ->allowElement('td', ['colspan', 'rowspan', 'colwidth', 'style'])
            ->allowElement('img', ['src', 'alt', 'width', 'height', 'title'])
            ->allowElement('span', ['data-type', 'data-latex', 'dir'])
            ->allowElement('div', ['data-type', 'data-latex', 'dir'])
            // Pasted from Word or a website: drop these tags but keep the words inside them.
            ->blockElement('a')
            ->blockElement('font')
            ->blockElement('section')
            ->blockElement('article')
            ->blockElement('small')
            ->blockElement('mark')
            ->blockElement('label')
            ->blockElement('code')
            ->blockElement('h1')
            ->blockElement('h2')
            ->blockElement('h5')
            ->blockElement('h6')
            ->allowRelativeMedias()
            ->allowMediaSchemes([]) // pictures only from this site (checked below)
            ->withAttributeSanitizer(new class implements AttributeSanitizerInterface
            {
                public function getSupportedElements(): ?array
                {
                    return null;
                }

                public function getSupportedAttributes(): ?array
                {
                    return ['style', 'src', 'dir', 'data-type', 'width', 'height', 'colwidth'];
                }

                public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
                {
                    return match ($attribute) {
                        // Only alignment survives from inline styles.
                        'style' => preg_match('/^\s*text-align:\s*(left|center|right|justify)\s*;?\s*$/i', $value, $m) ? 'text-align: '.strtolower($m[1]) : null,
                        // Only pictures uploaded through the paper editor (…/exams/paper-images/{id}).
                        'src' => preg_match('#^(/[A-Za-z0-9._-]+)*/[a-z0-9-]+/exams/paper-images/\d+$#', $value) ? $value : null,
                        'dir' => in_array($value, ['ltr', 'rtl', 'auto'], true) ? $value : null,
                        'data-type' => in_array($value, ['inline-math', 'block-math'], true) ? $value : null,
                        'width', 'height', 'colwidth' => preg_match('/^\d{1,4}(,\d{1,4})*$/', $value) ? $value : null,
                        default => $value,
                    };
                }
            })
            ->withMaxInputLength(300_000);

        return new HtmlSanitizer($config);
    }
}
