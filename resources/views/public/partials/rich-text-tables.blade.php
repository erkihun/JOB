{{--
    Tables inside .announcement-content, close to how they look in Word: full width, the
    column widths the author set, and compact rows. Written here rather than in app.css
    because the hosting server cannot rebuild the stylesheet.
--}}
<style>
    .announcement-content .table-scroll { overflow-x: auto; margin: 1rem 0; -webkit-overflow-scrolling: touch; }
    .announcement-content .table-scroll > table { display: table; width: 100%; margin: 0; white-space: normal; border-collapse: collapse; }
    .announcement-content table th,
    .announcement-content table td { min-width: 2.75rem; border-color: #9ca3af; padding: .4rem .65rem; line-height: 1.5; }
    .announcement-content table :is(th, td) > * { margin: 0; }
    .announcement-content table :is(th, td) > * + * { margin-top: .25rem; }
    .announcement-content table thead :is(th, td) { background-color: #f3f4f6; font-weight: 700; color: #111827; }
</style>
