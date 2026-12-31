<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\MemoryLimit;
use HTMLPurifier;
use HTMLPurifier_Config;
use Illuminate\Support\Facades\Cache;

class SanitizeHtml
{
    /** From this size a text is mostly a big table, which is worth extra care. */
    private const BIG = 50_000;

    private readonly HTMLPurifier $purifier;

    public function __construct()
    {
        $cachePath = storage_path('framework/cache/htmlpurifier');

        if (! is_dir($cachePath)) {
            mkdir($cachePath, 0755, true);
        }

        $config = HTMLPurifier_Config::createDefault();
        $config->set('Cache.SerializerPath', $cachePath);

        // Rich allowlist covering TinyMCE output — HTML 4.01 elements only
        // (HTMLPurifier throws on unknown HTML5 elements like figure/mark)
        $config->set('HTML.Allowed',
            'h1[style],h2[style],h3[style],h4[style],h5[style],h6[style],'.
            'p[style],div[style],blockquote[style],pre,hr,'.
            'br,strong,b,em,i,u,s,del,ins,sub,sup,code,small,'.
            'span[style|class],'.
            'a[href|title|target|rel],'.
            'ul[style],ol[style|type|start],li[style],'.
            'table[style|border|width|cellpadding|cellspacing],'.
            'thead[style],tbody[style],tfoot[style],'.
            // Column widths: TinyMCE writes them on <col>, Word on the cells.
            'colgroup[style|span|width],col[style|span|width],'.
            'tr[style],th[style|colspan|rowspan|scope|width],td[style|colspan|rowspan|width],'.
            'caption,'.
            'img[src|alt|width|height|style|class|title]'
        );

        // CSS properties TinyMCE commonly writes
        $config->set('CSS.AllowedProperties', [
            'color' => true,
            'background-color' => true,
            'background' => true,
            'text-align' => true,
            'text-decoration' => true,
            'text-transform' => true,
            'text-indent' => true,
            'font-size' => true,
            'font-weight' => true,
            'font-style' => true,
            'font-family' => true,
            'line-height' => true,
            'letter-spacing' => true,
            'width' => true,
            'height' => true,
            'max-width' => true,
            'padding' => true,
            'padding-top' => true,
            'padding-right' => true,
            'padding-bottom' => true,
            'padding-left' => true,
            'margin' => true,
            'margin-top' => true,
            'margin-right' => true,
            'margin-bottom' => true,
            'margin-left' => true,
            'border' => true,
            'border-collapse' => true,
            'border-spacing' => true,
            'border-color' => true,
            'border-style' => true,
            'border-width' => true,
            'float' => true,
            'clear' => true,
            'vertical-align' => true,
            'list-style-type' => true,
        ]);

        $config->set('URI.AllowedSchemes', [
            'http' => true,
            'https' => true,
            'mailto' => true,
            'tel' => true,
        ]);
        $config->set('Attr.AllowedFrameTargets', ['_blank']);
        $config->set('HTML.TargetBlank', true);
        $config->set('AutoFormat.RemoveEmpty', true);
        $config->set('Core.Encoding', 'UTF-8');

        $this->purifier = new HTMLPurifier($config);
    }

    public function clean(?string $html): string
    {
        $html ??= '';

        if (strlen($html) >= self::BIG) {
            MemoryLimit::atLeast(384);
            $html = $this->lighten($html);
        }

        return $this->purifier->purify($html);
    }

    /**
     * Drops markup that shows nothing from big tables: Word's attributes, a paragraph around
     * the only text of a cell, and line breaks between cells. The purifier's memory use grows
     * with every tag, and this halves them. It runs before the purifier, so it is not a safety step.
     */
    private function lighten(string $html): string
    {
        $steps = [
            '~(<(?:table|thead|tbody|tr|td|th|p)\b[^<>]*?)\s(?:class|lang|valign)="[^"<>]*"~i' => '$1',
            '~(<t[dh]\b[^<>]*>)\s*<p>([^<]*+(?:<(?!/?(?:p|t[dhr])\b)[^<]*+)*+)</p>\s*(?=</t[dh]>)~i' => '$1$2',
            '~\s+(?=</?(?:table|thead|tbody|tfoot|tr|td|th|colgroup|col)\b)~i' => '',
        ];

        foreach ($steps as $pattern => $replacement) {
            do {
                $html = preg_replace($pattern, $replacement, $before = $html, -1, $count) ?? $before;
            } while ($count > 0 && $replacement === '$1');   // one attribute of a tag at a time
        }

        return $html;
    }

    /** Clean HTML for a public page; each table scrolls sideways when a phone is too narrow for it. */
    public function forDisplay(?string $html): string
    {
        $clean = fn (): string => str_replace(['<table', '</table>'], ['<div class="table-scroll"><table', '</table></div>'], $this->clean($html));

        // Cleaning a table of hundreds of people takes about a second: not on every visit.
        return strlen((string) $html) < self::BIG ? $clean()
            : Cache::remember('clean-html:'.sha1((string) $html), now()->addDay(), $clean);
    }
}
