{{--
    The imprint or the privacy policy of the label, in its own words, for the
    visitors of its link pages. Like the link page it is drawn here, loads
    nothing from anywhere else and sets no cookie.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $name }} – {{ $label->name }}</title>
    <meta name="robots" content="noindex">
    <meta name="color-scheme" content="light dark">
    <link rel="icon" href="/favicon.ico" sizes="any">
    <style>
        * { box-sizing: border-box; }
        html { font-family: system-ui, -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', sans-serif; line-height: 1.6; -webkit-text-size-adjust: 100%; }
        body { margin: 0; padding: clamp(1.25rem, 6vw, 3.5rem) 1.25rem 3rem; }
        main { max-width: 42rem; margin: 0 auto; overflow-wrap: anywhere; }
        a { color: inherit; text-underline-offset: .2em; }
        .back { margin: 0 0 2rem; font-size: .875rem; opacity: .75; }
        h1 { font-size: 1.75rem; line-height: 1.2; margin: 0 0 1rem; }
        h2 { font-size: 1.125rem; margin: 2rem 0 .5rem; }
        h3 { font-size: 1rem; margin: 1.5rem 0 .5rem; }
        p, ul, ol { margin: 0 0 1rem; }
    </style>
</head>
<body>
    <main>
        <p class="back"><a href="{{ $page->url() }}">← {{ $page->title() }}</a></p>
        {{-- Rendered from the label's text with every piece of markup in it escaped. --}}
        {!! $text !!}
    </main>
</body>
</html>
