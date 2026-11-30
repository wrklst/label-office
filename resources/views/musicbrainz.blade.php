<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Opening MusicBrainz</title>
</head>
<body style="font-family: system-ui, sans-serif; margin: 2rem; line-height: 1.5;">
    <form id="musicbrainz" method="post" action="{{ $action }}">
        @foreach ($fields as $name => $value)
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endforeach
        <p>Opening MusicBrainz's release editor with “{{ $title }}” filled in. Check it there and save it; you come back here afterwards.</p>
        <button type="submit">Open MusicBrainz</button>
    </form>
    <script>document.getElementById('musicbrainz').submit();</script>
</body>
</html>
