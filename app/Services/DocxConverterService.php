<?php

declare(strict_types=1);

namespace App\Services;

use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\Settings;
use Throwable;

class DocxConverterService
{
    public function convert(string $tempPath): string
    {
        if (! file_exists($tempPath)) {
            return '';
        }

        try {
            Settings::setOutputEscapingEnabled(true);

            $headingAlignments = $this->readHeadingAlignments($tempPath);

            $phpWord = IOFactory::load($tempPath, 'Word2007');
            $htmlWriter = IOFactory::createWriter($phpWord, 'HTML');

            $tempHtmlPath = tempnam(sys_get_temp_dir(), 'docx_html_').'.html';
            $htmlWriter->save($tempHtmlPath);

            $rawHtml = file_get_contents($tempHtmlPath);
            unlink($tempHtmlPath);

            return $this->extractBody($rawHtml, $headingAlignments);
        } catch (Throwable $e) {
            logger()->error('DocxConverter failed', [
                'path'    => $tempPath,
                'exists'  => file_exists($tempPath),
                'error'   => $e->getMessage(),
                'class'   => $e::class,
            ]);

            return '';
        }
    }

    private function extractBody(string $rawHtml, array $headingAlignments = []): string
    {
        if (preg_match('/<body[^>]*>(.*?)<\/body>/is', $rawHtml, $matches)) {
            $body = $matches[1];
        } else {
            $body = $rawHtml;
        }

        $docStyles = $this->extractDocStyles($rawHtml);
        $body = $this->cleanPhpofficeHtml($body, $headingAlignments, $docStyles);

        return trim($this->purify($body));
    }

    /**
     * Parse the phpoffice HTML <style> block to extract default body font
     * and per-heading font sizes so we can inject them inline on elements.
     * TinyMCE ignores external <style> blocks; only inline styles take effect.
     *
     * Returns: ['body' => ['font-family' => ..., 'font-size' => ...], 'headings' => ['1' => '24pt', ...]]
     */
    private function extractDocStyles(string $rawHtml): array
    {
        if (! preg_match('/<style[^>]*>(.*?)<\/style>/is', $rawHtml, $m)) {
            return [];
        }

        $css = $m[1];
        $styles = ['body' => [], 'headings' => []];

        if (preg_match('/\bbody\s*\{([^}]+)\}/i', $css, $bm)) {
            $decl = $bm[1];
            if (preg_match('/font-family\s*:\s*([^;]+)/i', $decl, $fm)) {
                $styles['body']['font-family'] = trim($fm[1]);
            }
            if (preg_match('/font-size\s*:\s*([^;]+)/i', $decl, $sm)) {
                $styles['body']['font-size'] = trim($sm[1]);
            }
        }

        preg_match_all('/\bh([1-6])\s*\{([^}]+)\}/i', $css, $hm, PREG_SET_ORDER);
        foreach ($hm as $hMatch) {
            $level = $hMatch[1];
            if (preg_match('/font-size\s*:\s*([^;]+)/i', $hMatch[2], $fsm)) {
                $styles['headings'][$level] = trim($fsm[1]);
            }
        }

        return $styles;
    }

    /**
     * Read heading paragraph alignments directly from DOCX XML.
     * phpoffice's HTML writer maps Word heading styles to <h1>-<h6> but drops
     * the paragraph alignment (jc). We read it ourselves so we can inject
     * style="text-align:center" on the correct headings.
     *
     * Returns an ordered list of alignments matching the sequence of heading
     * paragraphs in the document (same order phpoffice emits <h*> tags).
     */
    private function readHeadingAlignments(string $docxPath): array
    {
        $zip = new \ZipArchive();
        if ($zip->open($docxPath) !== true) {
            return [];
        }

        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        if (! $xml) {
            return [];
        }

        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadXML($xml);
        libxml_clear_errors();

        $ns  = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
        $alignments = [];

        foreach ($dom->getElementsByTagNameNS($ns, 'p') as $p) {
            $pPr = null;
            foreach ($p->childNodes as $child) {
                if ($child->localName === 'pPr') {
                    $pPr = $child;
                    break;
                }
            }
            if (! $pPr) {
                continue;
            }

            $styleName = null;
            $jcVal     = null;

            foreach ($pPr->childNodes as $child) {
                if ($child->localName === 'pStyle') {
                    $styleName = $child->getAttributeNS($ns, 'val');
                }
                if ($child->localName === 'jc') {
                    $jcVal = $child->getAttributeNS($ns, 'val');
                }
            }

            // Only care about heading paragraphs (Heading1 … Heading6)
            if ($styleName && preg_match('/^Heading\d$/i', $styleName)) {
                $alignments[] = $jcVal ?? 'left';
            }
        }

        return $alignments;
    }

    /**
     * phpoffice/phpword HTML writer renders each text run as its own <p>.
     * Documents from PDF-to-Word converters produce word-by-word line breaks.
     *
     * Uses DOMDocument to walk top-level elements so tables and other block
     * elements are preserved while consecutive short <p> fragments get merged.
     */
    private function cleanPhpofficeHtml(string $html, array $headingAlignments = [], array $docStyles = []): string
    {
        // Remove phpoffice page-wrapper divs (opening + closing).
        // phpoffice uses <div> ONLY for page wrappers, never inside tables or lists,
        // so removing all <div> and </div> is safe and prevents orphaned tags from
        // closing the DOM root prematurely in multi-section documents.
        $html = preg_replace('/<\/?div\b[^>]*>/i', '', $html);

        if (trim($html) === '') {
            return '';
        }

        $dom = new \DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"><div id="__root__">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();

        $root = $dom->getElementById('__root__');
        if (! $root) {
            return $html;
        }

        // Inject font-size, font-family, and alignment on heading elements.
        // TinyMCE uses external content_css which the HTML content cannot rely on —
        // only inline styles are guaranteed to render. phpoffice's heading font-sizes
        // (h1=24pt, h2=18pt, h3=14pt …) would otherwise be overridden by the
        // editor's own heading CSS.
        $hIdx = 0;
        foreach ($root->childNodes as $node) {
            if ($node->nodeType !== XML_ELEMENT_NODE
                || ! preg_match('/^h([1-6])$/i', $node->nodeName, $hm)
            ) {
                continue;
            }

            if (! ($node instanceof \DOMElement)) {
                $hIdx++;
                continue;
            }

            $level   = $hm[1];
            $additions = [];

            $fontSize = $docStyles['headings'][$level] ?? null;
            if ($fontSize) {
                $additions[] = "font-size:{$fontSize}";
            }

            $bodyFont = $docStyles['body']['font-family'] ?? null;
            if ($bodyFont) {
                $additions[] = "font-family:{$bodyFont}";
            }

            if (isset($headingAlignments[$hIdx]) && $headingAlignments[$hIdx] !== 'left') {
                $additions[] = 'text-align:'.$headingAlignments[$hIdx];
            }

            if (! empty($additions)) {
                $existing = $node->getAttribute('style');
                $node->setAttribute('style', rtrim(implode(';', $additions).';'.$existing, ';'));
            }

            $hIdx++;
        }

        $output = $this->buildOutput($root, $dom, false);

        // Reduce multiple consecutive <br> to one
        $output = preg_replace('/(<br\s*\/?>\s*){2,}/i', '<br>', $output);

        return $output ?: $html;
    }

    /**
     * Walk a container node and build an HTML string.
     *
     * $mergeFragments = true  → merge consecutive short <p> runs into one
     *                           (used inside <td>/<th> where phpoffice splits
     *                            each text run into its own <p>)
     * $mergeFragments = false → keep every <p> as-is
     *                           (used at document root so real paragraph
     *                            breaks in Perdir/Kata Pengantar are preserved)
     */
    private function buildOutput(\DOMNode $container, \DOMDocument $dom, bool $mergeFragments = true): string
    {
        $output  = '';
        $pBuffer = [];

        $flushBuffer = function () use (&$pBuffer, &$output): void {
            if (empty($pBuffer)) {
                return;
            }
            $output .= '<p>'.implode(' ', $pBuffer).'</p>';
            $pBuffer = [];
        };

        $recurseContainers = ['table', 'tbody', 'thead', 'tfoot', 'tr', 'ul', 'ol'];
        $recurseCells      = ['td', 'th', 'li'];

        foreach ($container->childNodes as $node) {
            if ($node->nodeType !== XML_ELEMENT_NODE) {
                if ($mergeFragments) {
                    $text = trim($node->nodeValue ?? '');
                    if ($text !== '') {
                        $pBuffer[] = htmlspecialchars($text);
                    }
                }
                continue;
            }

            $tag = strtolower($node->nodeName);

            if ($tag === 'p') {
                $plain = trim($node->textContent);
                if ($plain === '' || $plain === "\u{00A0}") {
                    continue;  // always drop empty paragraphs
                }

                if (! $mergeFragments) {
                    // Root level: keep every paragraph exactly as phpoffice produced it
                    $output .= $dom->saveHTML($node);
                } else {
                    // Inside cell: merge short fragments, keep long/formatted ones
                    $style = ($node instanceof \DOMElement) ? ($node->getAttribute('style') ?? '') : '';
                    $hasFormat = preg_match('/text-align\s*:\s*(?!left)/i', $style)
                        || preg_match('/margin-left\s*:\s*(?!0)/i', $style);

                    if ($hasFormat || mb_strlen($plain) >= 40) {
                        $flushBuffer();
                        $output .= $dom->saveHTML($node);
                    } else {
                        $pBuffer[] = $this->innerHtml($node);
                    }
                }
            } elseif (in_array($tag, $recurseCells, true)) {
                $flushBuffer();
                // Cells always merge fragments (fix word-per-line in indicator tables)
                $inner  = $this->buildOutput($node, $dom, true);
                $output .= "<{$tag}".$this->attrString($node).">{$inner}</{$tag}>";
            } elseif (in_array($tag, $recurseContainers, true)) {
                $flushBuffer();
                $inner  = $this->buildOutput($node, $dom, $mergeFragments);
                $output .= "<{$tag}".$this->attrString($node).">{$inner}</{$tag}>";
            } else {
                $flushBuffer();
                $output .= $dom->saveHTML($node);
            }
        }

        $flushBuffer();

        return $output;
    }

    private function attrString(\DOMElement $node): string
    {
        $attrs = '';
        foreach ($node->attributes as $attr) {
            $attrs .= ' '.htmlspecialchars($attr->name).'="'.htmlspecialchars($attr->value).'"';
        }

        return $attrs;
    }

    private function innerHtml(\DOMNode $node): string
    {
        $html = '';
        foreach ($node->childNodes as $child) {
            $html .= $node->ownerDocument->saveHTML($child);
        }

        return $html;
    }

    private function purify(string $html): string
    {
        $config = \HTMLPurifier_Config::createDefault();

        $cacheDir = storage_path('app/htmlpurifier');
        if (! is_dir($cacheDir)) {
            mkdir($cacheDir, 0775, true);
        }
        $config->set('Cache.SerializerPath', $cacheDir);

        $config->set('HTML.Allowed',
            'p[style],br,strong,b,em,i,u,s,strike,'.
            'h1[style],h2[style],h3[style],h4[style],h5[style],h6[style],'.
            'ul,ol,li[style],'.
            'table[style],thead,tbody,tr,th[style],td[style],'.
            'span[style],div[style]'
        );

        // Allow only safe inline CSS properties
        $config->set('CSS.AllowedProperties', [
            'font-weight', 'font-style', 'font-size', 'text-decoration',
            'text-align', 'color', 'background-color',
            'margin', 'margin-top', 'margin-bottom', 'margin-left', 'margin-right',
            'padding', 'padding-top', 'padding-bottom', 'padding-left', 'padding-right',
            'border', 'border-collapse', 'width', 'vertical-align',
        ]);

        $config->set('URI.AllowedSchemes', []);
        $config->set('HTML.TargetBlank', false);

        $purifier = new \HTMLPurifier($config);

        return $purifier->purify($html);
    }
}
