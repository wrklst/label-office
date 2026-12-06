{{--
    The public page of a release: its cover and where it is heard and bought,
    and for a listening link its tracks to play.
    It is drawn here and needs no stylesheet of the application and no script
    to work, so it opens at once on a phone, also inside the browser of another
    app, and a service that shows a preview of its address reads everything
    from this one answer. It loads nothing from anywhere else and sets no cookie.
    Only the player of a listening link needs its script, which is written
    out at the foot of this page.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    {{-- Reached by its address, not by a search: a search should find the label's own site. --}}
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="{{ $page->color }}">
    <link rel="canonical" href="{{ $url }}">
    <meta property="og:type" content="music.album">
    <meta property="og:site_name" content="{{ $release->label->name }}">
    <meta property="og:title" content="{{ $title }}">
    <meta property="og:url" content="{{ $url }}">
    @if ($summary !== null)
        <meta name="description" content="{{ $summary }}">
        <meta property="og:description" content="{{ $summary }}">
    @endif
    {{-- The square cover beside the title, as the music services show theirs. --}}
    <meta name="twitter:card" content="summary">
    @if ($cover !== null)
        <meta property="og:image" content="{{ $cover }}">
        <meta property="og:image:type" content="image/jpeg">
        <meta property="og:image:alt" content="Cover of {{ $title }}">
        <link rel="icon" href="{{ $cover }}">
        <link rel="apple-touch-icon" href="{{ $cover }}">
    @else
        <link rel="icon" href="/favicon.ico" sizes="any">
    @endif
    <style>
        * { box-sizing: border-box; margin: 0; }
        html {
            background: {{ $page->color }};
            color: {{ $page->isDark() ? '#fff' : '#111' }};
            font-family: system-ui, -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', sans-serif;
            -webkit-text-size-adjust: 100%;
            -webkit-font-smoothing: antialiased;
        }
        body { display: flex; justify-content: center; min-height: 100vh; min-height: 100svh; padding: clamp(1.25rem, 6vw, 3.5rem) 1.25rem 2rem; }
        main { display: flex; flex-direction: column; width: 100%; max-width: 26rem; }
        .cover { display: block; width: 100%; height: auto; aspect-ratio: 1; object-fit: cover; border-radius: .75rem; box-shadow: 0 1.5rem 3rem -1.25rem rgb(0 0 0 / .5); }
        .facts { margin-top: 1.5rem; font-size: .75rem; font-weight: 500; letter-spacing: .08em; text-transform: uppercase; opacity: .7; }
        .cover + .facts, .cover + h1 { margin-top: 1.75rem; }
        h1 { margin-top: .375rem; font-size: 1.75rem; font-weight: 650; line-height: 1.15; letter-spacing: -.015em; overflow-wrap: anywhere; text-wrap: balance; }
        .artist { margin-top: .25rem; font-size: 1.125rem; opacity: .85; overflow-wrap: anywhere; }
        .description { margin-top: 1rem; line-height: 1.5; white-space: pre-line; opacity: .85; overflow-wrap: anywhere; }
        ul { display: grid; gap: .625rem; margin-top: 1.75rem; padding: 0; list-style: none; }
        .link {
            display: flex; align-items: center; gap: .875rem; min-height: 3.5rem; padding: .75rem 1rem;
            border: 1px solid rgb(127 127 127 / .3); border-radius: .875rem; background: rgb(127 127 127 / .14);
            border-color: color-mix(in srgb, currentColor 18%, transparent); background: color-mix(in srgb, currentColor 9%, transparent);
            color: inherit; font-size: 1.0625rem; font-weight: 550; text-decoration: none;
            transition: background-color .15s;
        }
        .link:hover, .link:focus-visible { background: color-mix(in srgb, currentColor 18%, transparent); }
        .link:focus-visible { outline: 2px solid currentColor; outline-offset: 2px; }
        .mark { flex: none; width: 1.5rem; height: 1.5rem; }
        .letter { display: inline-flex; align-items: center; justify-content: center; border: 1.5px solid currentColor; border-radius: 50%; font-size: .75rem; font-weight: 600; line-height: 1; text-transform: uppercase; }
        .name { flex: 1; min-width: 0; overflow-wrap: anywhere; }
        .go { flex: none; width: 1.125rem; height: 1.125rem; opacity: .5; }
        ol { display: grid; gap: 1.125rem; margin-top: 1.75rem; padding: 0; list-style: none; counter-reset: track; }
        ol li { counter-increment: track; }
        .track { display: flex; gap: .5rem; align-items: baseline; font-weight: 550; overflow-wrap: anywhere; }
        .track::before { content: counter(track); flex: none; min-width: 1.25rem; font-size: .8125rem; font-variant-numeric: tabular-nums; opacity: .6; }
        .by { font-weight: 400; opacity: .7; }
        .player { display: flex; align-items: center; gap: .75rem; }
        .play {
            display: inline-flex; flex: none; align-items: center; justify-content: center; width: 2.75rem; height: 2.75rem; padding: 0;
            border: 1px solid rgb(127 127 127 / .3); border-radius: 50%; background: rgb(127 127 127 / .14);
            border-color: color-mix(in srgb, currentColor 18%, transparent); background: color-mix(in srgb, currentColor 9%, transparent);
            color: inherit; cursor: pointer; transition: background-color .15s;
        }
        .play:hover, .play:focus-visible { background: color-mix(in srgb, currentColor 18%, transparent); }
        .play:focus-visible { outline: 2px solid currentColor; outline-offset: 2px; }
        .play svg { width: 1.25rem; height: 1.25rem; }
        .pause, .playing .start { display: none; }
        .playing .pause { display: block; }
        .about { flex: 1; min-width: 0; }
        .seek { display: block; width: 100%; height: 1rem; margin: .375rem 0 0; accent-color: currentColor; }
        .seek:disabled { opacity: .35; }
        .time { flex: none; align-self: flex-end; font-size: .8125rem; font-variant-numeric: tabular-nums; opacity: .7; }
        .failed, .needs-script { margin-top: .375rem; font-size: .8125rem; opacity: .8; }
        .download { display: inline-block; margin-top: .25rem; color: inherit; font-size: .8125rem; text-underline-offset: .2em; opacity: .8; }
        footer { margin-top: auto; padding-top: 2.5rem; font-size: .8125rem; text-align: center; opacity: .7; }
        footer a { color: inherit; text-underline-offset: .2em; }
    </style>
</head>
<body>
    <main>
        @if ($cover !== null)
            <img class="cover" src="{{ $cover }}" srcset="{{ $cover }} 600w, {{ $coverLarge }} 1200w" sizes="(min-width: 30rem) 26rem, 90vw" width="600" height="600" alt="Cover of {{ $title }}">
        @endif
        @if ($facts !== [])
            <p class="facts">{{ implode(' · ', $facts) }}</p>
        @endif
        <h1>{{ $release->name.(filled($release->version) ? " ({$release->version})" : '') }}</h1>
        @if ($artist !== null)
            <p class="artist">{{ $artist }}</p>
        @endif
        @if (filled($page->description))
            <p class="description">{{ $page->description }}</p>
        @endif
        @if ($tracks !== [])
            {{--
                A listening link: each track with a button and a bar of the page's own player. Nothing is
                loaded before a track is started, and the page holds no player of the browser, which would
                offer the file to keep in its menu. A track is kept only where the label allows it, by the link below it.
            --}}
            <noscript><p class="needs-script">Playing the tracks needs JavaScript.</p></noscript>
            <ol>
                @foreach ($tracks as $track)
                    <li data-track data-src="{{ $track['url'] }}" @if ($track['stream'] !== null) data-stream="{{ $track['stream'] }}" @endif>
                        <div class="player">
                            <button type="button" class="play" data-title="{{ $track['title'] }}" aria-label="Play {{ $track['title'] }}">
                                <svg class="start" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M8 5.5v13l11-6.5z"/></svg>
                                <svg class="pause" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M7 5h4v14H7zm6 0h4v14h-4z"/></svg>
                            </button>
                            <div class="about">
                                <p class="track">
                                    <span>{{ $track['title'] }}@if ($track['artist'] !== null && $track['artist'] !== $artist) <span class="by">· {{ $track['artist'] }}</span>@endif</span>
                                </p>
                                <input class="seek" type="range" min="0" max="1000" value="0" disabled aria-label="Position in {{ $track['title'] }}">
                            </div>
                            <span class="time" data-length="{{ (int) $track['length'] }}">{{ $track['length'] ? sprintf('%d:%02d', intdiv((int) $track['length'], 60), (int) $track['length'] % 60) : '' }}</span>
                        </div>
                        <p class="failed" hidden>This track could not be played.</p>
                        @if ($track['download'] !== null)
                            <a class="download" href="{{ $track['download'] }}" download>Download MP3</a>
                        @endif
                    </li>
                @endforeach
            </ol>
        @endif
        @if ($links !== [])
            <ul>
                @foreach ($links as $link)
                    <li>
                        <a class="link" href="{{ $link['url'] }}" @if ($counts) data-click="{{ route('link-pages.click', [$page->code, $loop->index], false) }}" @endif>
                            @if ($link['mark'] !== null)
                                <svg class="mark" viewBox="{{ $link['mark']['box'] }}" fill="currentColor" aria-hidden="true">
                                    @foreach ($link['mark']['paths'] as $path)
                                        <path d="{{ $path }}"/>
                                    @endforeach
                                </svg>
                            @elseif ($link['platform'] === 'qobuz')
                                {{-- Qobuz's record with its handle, cut out of one colour; the same drawing as in platform-icon.tsx. --}}
                                <svg class="mark" viewBox="0 0 31.08 31.12" aria-hidden="true">
                                    <mask id="qobuz-{{ $loop->index }}">
                                        <path fill="#fff" d="M27.8,24.64c1.92-2.57,3.07-5.75,3.07-9.21C30.86,6.91,23.96,0,15.43,0,6.91,0,0,6.91,0,15.43s6.91,15.43,15.43,15.43c3.44,0,6.61-1.14,9.18-3.05l-.05.06,3.15,3.25,3.37-3.25-3.28-3.23Z"/>
                                        <circle cx="15.43" cy="15.43" r="14.26" fill="#000"/>
                                        <path fill="#fff" fill-rule="evenodd" d="M15.43,3.95c-6.34,0-11.48,5.14-11.48,11.48s5.14,11.48,11.48,11.48,11.48-5.14,11.48-11.48S21.77,3.95,15.43,3.95ZM15.43,19.95c-2.49,0-4.52-2.02-4.52-4.52s2.02-4.52,4.52-4.52,4.52,2.02,4.52,4.52-2.02,4.52-4.52,4.52Z"/>
                                        <circle cx="15.43" cy="15.43" r=".98" fill="#fff"/>
                                        <path fill="#000" d="M29.53,27.9l-7.69-7.71c-.23-.3-.59-.5-.99-.5-.69,0-1.24.56-1.24,1.24,0,.33.13.64.35.86h0s.03.03.05.04l7.84,7.66,1.69-1.61Z"/>
                                    </mask>
                                    <rect width="31.08" height="31.12" fill="currentColor" mask="url(#qobuz-{{ $loop->index }})"/>
                                </svg>
                            @else
                                <span class="mark letter" aria-hidden="true">{{ mb_substr($link['name'], 0, 1) }}</span>
                            @endif
                            <span class="name">{{ $link['name'] }}</span>
                            <svg class="go" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7M8 7h9v9"/></svg>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
        <footer>
            {{ $release->label->name }}
            @if ($imprint !== null)
                · <a href="{{ $imprint }}">Imprint</a>
            @endif
            @if ($privacy !== null)
                · <a href="{{ $privacy }}">Privacy</a>
            @endif
        </footer>
    </main>
    @if ($tracks !== [])
        {{--
            The player of a listening link. One player for the whole page, made by the script and never
            part of the page: there is no element to open a menu on or to save from, and its address is
            written nowhere a visitor clicks. It plays the WebM copy of a track where there is one and
            the browser plays it, the MP3 otherwise, and goes on with the next track when one ends.
        --}}
        <script>
            (function () {
                var audio = new Audio();
                var items = [].slice.call(document.querySelectorAll('[data-track]'));
                var webm = audio.canPlayType('audio/webm; codecs="opus"') !== '';
                var current = null;

                audio.preload = 'none';

                function part(item, name) {
                    return item.querySelector(name);
                }

                function clock(seconds) {
                    seconds = Math.max(0, Math.floor(seconds || 0));

                    return Math.floor(seconds / 60) + ':' + ('0' + seconds % 60).slice(-2);
                }

                function show(item, playing) {
                    var button = part(item, '.play');

                    item.classList.toggle('playing', playing);
                    button.setAttribute('aria-label', (playing ? 'Pause ' : 'Play ') + button.dataset.title);
                }

                // A track as it stands before it is played.
                function rest(item) {
                    var length = Number(part(item, '.time').dataset.length);

                    show(item, false);
                    part(item, '.seek').value = 0;
                    part(item, '.seek').disabled = true;
                    part(item, '.time').textContent = length > 0 ? clock(length) : '';
                }

                function play() {
                    var started = audio.play();

                    // A play that is cut short by the next one, or refused, is no error of the page.
                    if (started) {
                        started.catch(function () {});
                    }
                }

                function start(item) {
                    if (current !== item) {
                        if (current) {
                            rest(current);
                        }

                        current = item;
                        part(item, '.failed').hidden = true;
                        audio.src = (webm && item.dataset.stream) || item.dataset.src;
                    }

                    play();
                }

                items.forEach(function (item) {
                    part(item, '.play').addEventListener('click', function () {
                        if (current === item && !audio.paused) {
                            audio.pause();
                        } else {
                            start(item);
                        }
                    });
                    part(item, '.seek').addEventListener('input', function () {
                        if (current === item && isFinite(audio.duration)) {
                            audio.currentTime = this.value / 1000 * audio.duration;
                        }
                    });
                });

                audio.addEventListener('play', function () {
                    if (current) {
                        show(current, true);
                        part(current, '.seek').disabled = false;
                    }
                });
                audio.addEventListener('pause', function () {
                    if (current) {
                        show(current, false);
                    }
                });
                audio.addEventListener('timeupdate', function () {
                    if (!current) {
                        return;
                    }

                    var length = isFinite(audio.duration) ? audio.duration : Number(part(current, '.time').dataset.length);

                    if (length > 0) {
                        part(current, '.seek').value = audio.currentTime / length * 1000;
                    }

                    part(current, '.time').textContent = clock(audio.currentTime) + (length > 0 ? ' / ' + clock(length) : '');
                });
                audio.addEventListener('ended', function () {
                    var next = items[items.indexOf(current) + 1];

                    rest(current);
                    current = null;

                    if (next) {
                        start(next);
                    }
                });
                audio.addEventListener('error', function () {
                    if (!current) {
                        return;
                    }

                    // A browser that said it plays WebM and does not: the MP3 from here on.
                    if (webm && current.dataset.stream) {
                        webm = false;
                        audio.src = current.dataset.src;
                        play();

                        return;
                    }

                    part(current, '.failed').hidden = false;
                    rest(current);
                    current = null;
                });
            })();
        </script>
    @endif
    @if ($counts)
        {{-- A followed link is counted, by its place, as the visitor leaves. The page works without it. --}}
        <script>
            document.addEventListener('click', function (event) {
                var link = event.target.closest('a[data-click]');

                if (link && navigator.sendBeacon) {
                    navigator.sendBeacon(link.dataset.click);
                }
            });
        </script>
    @endif
</body>
</html>
