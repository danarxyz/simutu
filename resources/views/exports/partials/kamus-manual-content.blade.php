{{--
    Partial: kamus-manual-content
    Merender konten HTML dari TinyEditor dengan styling yang identik dengan
    public/css/tinymce-kamus.css — sehingga tampilan di editor = tampilan di PDF.

    Usage: @include('exports.partials.kamus-manual-content', ['html' => $konten])
--}}
<div style="
    font-family: Arial, Helvetica, sans-serif;
    font-size: 11px;
    line-height: 1.8;
    color: #000;
">
    <style>
        /* Scoped ke div ini — cermin dari public/css/tinymce-kamus.css */
        .kamus-manual p                     { margin: 0 0 6px 0; }
        .kamus-manual h1                    { font-size: 14px; font-weight: bold; text-align: center; text-transform: uppercase; letter-spacing: 0.5px; margin: 0 0 16px 0; padding: 8px; border: 1.5px solid #000; background: #f5f5f5; }
        .kamus-manual h2                    { font-size: 12px; font-weight: bold; margin: 12px 0 6px 0; }
        .kamus-manual h3                    { font-size: 11px; font-weight: bold; margin: 8px 0 4px 0; }
        .kamus-manual ul, .kamus-manual ol  { padding-left: 18px; margin: 4px 0 6px 0; }
        .kamus-manual li                    { margin-bottom: 2px; line-height: 1.6; }
        .kamus-manual table                 { border-collapse: collapse; width: 100%; font-size: 10.5px; margin: 8px 0 12px 0; }
        .kamus-manual td, .kamus-manual th  { border: 1px solid #000; padding: 5px 7px; vertical-align: top; line-height: 1.45; }
        .kamus-manual th                    { background: #f9f9f9; font-weight: bold; width: 38%; }
        .kamus-manual blockquote            { border-left: 3px solid #000; margin: 8px 0 8px 8px; padding: 4px 10px; font-style: italic; color: #333; }
        .kamus-manual hr                    { border: none; border-top: 1.5px solid #000; margin: 14px 0; }
        .kamus-manual .ttd-area             { margin-top: 24px; text-align: right; font-size: 11px; }
        .kamus-manual .pasal                { font-weight: bold; margin: 12px 0 4px 0; }
        .kamus-manual .ayat                 { padding-left: 24px; margin: 2px 0; }
    </style>
    <div class="kamus-manual">
        {!! $html !!}
    </div>
</div>
