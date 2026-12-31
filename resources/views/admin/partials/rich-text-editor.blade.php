{{-- Rich text editor for the textareas matching $selector. Without the CDN they stay plain textareas. --}}
@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/tinymce@6/tinymce.min.js" referrerpolicy="origin"></script>
<script>
tinymce.init({
    selector: @js($selector),
    height: 460,
    menubar: false,
    plugins: [
        'advlist', 'autolink', 'lists', 'link', 'image', 'charmap', 'preview',
        'anchor', 'searchreplace', 'visualblocks', 'code', 'fullscreen',
        'insertdatetime', 'media', 'table', 'wordcount'
    ],
    toolbar:
        'undo redo | table | blocks | bold italic underline | ' +
        'bullist numlist | alignleft aligncenter alignright | ' +
        'link | removeformat | preview code fullscreen',
    // Every button stays visible on narrow screens instead of hiding behind "…".
    toolbar_mode: 'wrap',
    block_formats: 'Paragraph=p; Heading=h2; Subheading=h3',
    // Same typefaces as the public page: Abyssinica SIL for Amharic, sans for Latin.
    content_style: "@font-face { font-family: 'Abyssinica SIL'; src: url('{{ asset('fonts/abyssinica/AbyssinicaSIL-Regular.woff2') }}') format('woff2'); font-weight: 400 800; unicode-range: U+1200-137F, U+1380-139F, U+2D80-2DDF, U+AB00-AB2F; } "
        + "body { font-family: 'Abyssinica SIL', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; font-size: 15px; line-height: 1.65; max-width: 760px; margin: 16px auto; padding: 0 12px; } "
        // Tables as on the public page.
        + "table { width: 100%; border-collapse: collapse; } th, td { border: 1px solid #9ca3af; padding: .4rem .65rem; } :is(th, td) > p { margin: 0; }",
    // Word adds hidden markup to every table cell, several times the size of the text itself.
    paste_postprocess: function (editor, args) {
        args.node.querySelectorAll('*').forEach(function (el) {
            ['class', 'lang', 'valign'].forEach(function (name) { el.removeAttribute(name); });
        });
        args.node.querySelectorAll('td > p:only-child, th > p:only-child').forEach(function (p) {
            const alone = Array.from(p.parentNode.childNodes).every(function (node) { return node === p || !node.textContent.trim(); });
            if (alone && !p.attributes.length) { p.parentNode.replaceChildren(...p.childNodes); }
        });
    },
    branding: false,
    promotion: false,
    // Sync editor content back to the textarea as the user types.
    setup: function (editor) {
        editor.on('change input undo redo', function () { editor.save(); });
    },
});

// Flush TinyMCE into the textarea when *this* form submits (the page has other forms,
// e.g. the top-bar search, so never use document.querySelector('form')).
document.querySelectorAll(@js($selector)).forEach(function (textarea) {
    textarea.form?.addEventListener('submit', function () {
        if (typeof tinymce !== 'undefined') {
            tinymce.triggerSave();
        }
    });
});
</script>
@endpush
