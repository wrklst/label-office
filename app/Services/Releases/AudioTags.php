<?php

namespace App\Services\Releases;

use App\Models\Release;
use App\Models\Track;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Normalizer;
use Throwable;

/**
 * Writes what the catalog knows about a track into a copy of its audio
 * file, so that a file taken out of a package still says what it is.
 * The stored master is never changed.
 *
 * ffmpeg copies the audio as it is and writes the tags the way each
 * format keeps them: ID3 in MP3 and AIFF, comments in FLAC, the INFO
 * list in WAV. That list has no place for half of the fields and no
 * agreed character set, so a WAV gets an ID3 block as well, which says
 * how its text is encoded.
 *
 * ponytail: ffmpeg rewrites the file around the audio, so what a master carries besides audio and tags (a cover picture, the broadcast and cue blocks of a WAV, the seek table of a FLAC) is not in the copy; carry those over when a store asks for them.
 */
class AudioTags
{
    /** What ffmpeg calls each format that can be tagged, by file ending. */
    private const array FORMATS = ['wav' => 'wav', 'aif' => 'aiff', 'aiff' => 'aiff', 'flac' => 'flac', 'mp3' => 'mp3'];

    /** The ID3 frame of each field. The date and the fields missing here are written by {@see self::appendId3()}. */
    private const array FRAMES = [
        'title' => 'TIT2', 'artist' => 'TPE1', 'album' => 'TALB', 'album_artist' => 'TPE2', 'track' => 'TRCK', 'disc' => 'TPOS',
        'genre' => 'TCON', 'copyright' => 'TCOP', 'composer' => 'TCOM', 'label' => 'TPUB', 'isrc' => 'TSRC',
    ];

    /**
     * The tags of a track on a release, by field. Empty fields are left
     * out. Letters with accents are written as one character each: a
     * title typed on a Mac may hold "u" and its dots as two.
     *
     * @param  int  $number  The number the track is filed under in the package.
     * @return array<string, string>
     */
    public static function of(Release $release, Track $track, int $number): array
    {
        $disc = $track->disc_number ?? 1;
        $discs = $release->tracks->map(fn (Track $other): int => $other->disc_number ?? 1)->unique()->count();
        $onDisc = $release->tracks->filter(fn (Track $other): bool => ($other->disc_number ?? 1) === $disc)->count();

        $tags = [
            'title' => $track->name.($track->version ? " ({$track->version})" : ''),
            'artist' => ArtistCredits::display($track) ?? ArtistCredits::display($release),
            'album' => $release->name.($release->version ? " ({$release->version})" : ''),
            'album_artist' => ArtistCredits::display($release),
            'track' => "{$number}/{$onDisc}",
            'disc' => $discs > 1 ? "{$disc}/{$discs}" : null,
            'date' => $release->released_on?->toDateString(),
            'genre' => $track->genre ?? $release->genre,
            'copyright' => $track->p_line ?? $release->p_line ?? $release->c_line,
            'composer' => implode(', ', $track->credits['composers'] ?? []),
            'label' => $release->label->name,
            'isrc' => $track->isrc,
            'catalog_number' => $release->catalog_number,
            'barcode' => $release->upc,
        ];

        return array_filter(array_map(
            fn (?string $value): string => trim((string) preg_replace('/\s+/u', ' ', Normalizer::normalize((string) $value, Normalizer::FORM_C) ?: (string) $value)),
            $tags,
        ), fn (string $value): bool => $value !== '');
    }

    /**
     * A tagged copy of an audio file as a temporary file, which the
     * caller removes. Null when there is nothing to write, the format
     * cannot be tagged or ffmpeg fails: the file is then sent as it is.
     *
     * @param  array<string, string>  $tags
     */
    public static function copy(string $source, string $extension, array $tags): ?string
    {
        $format = self::FORMATS[strtolower($extension)] ?? null;
        $target = $format === null || $tags === [] ? false : tempnam(sys_get_temp_dir(), 'tagged-');

        if ($format === null || $target === false) {
            return null;
        }

        try {
            $result = Process::timeout((int) config('royalties.audio.timeout'))->run(self::command($source, $target, $format, $tags));
            clearstatcache(true, $target);
            $failure = $result->successful() && filesize($target) > 0 ? null : (trim($result->errorOutput()) ?: 'ffmpeg wrote no file.');
        } catch (Throwable $exception) {
            $failure = $exception->getMessage();
        }

        if ($failure !== null) {
            @unlink($target);
            Log::warning('An audio file goes into its package without tags.', ['file' => $source, 'reason' => $failure]);

            return null;
        }

        if ($format === 'wav') {
            self::appendId3($target, $tags);
        }

        return $target;
    }

    /**
     * The ffmpeg call, as separate arguments: nothing in it passes
     * through a shell, so a title cannot be read as a command. The file
     * is read as the format its ending names; one that is something
     * else fails and is sent as it is.
     *
     * @param  array<string, string>  $tags
     * @return list<string>
     */
    private static function command(string $source, string $target, string $format, array $tags): array
    {
        $id3 = in_array($format, ['mp3', 'aiff'], true);
        $command = [
            (string) config('royalties.audio.ffmpeg'), '-hide_banner', '-nostdin', '-y',
            // The file may be a playlist dressed up as audio: it reads nothing but local files.
            '-protocol_whitelist', 'file,crypto',
            '-f', $format, '-i', $source,
            // A cover picture inside the file comes along, except in a WAV, which has no place for one.
            '-map', $format === 'wav' ? '0:a' : '0', '-c', 'copy',
            // Without this ffmpeg names itself as the encoder of audio it only copied.
            '-fflags', '+bitexact',
            ...($id3 ? ['-id3v2_version', '3'] : []),
            ...($format === 'aiff' ? ['-write_id3v2', '1'] : []),
        ];

        foreach ($tags as $field => $value) {
            $key = match ($field) {
                'label' => $id3 ? 'publisher' : 'LABEL',
                'isrc' => $id3 ? 'TSRC' : 'ISRC',
                'catalog_number' => 'CATALOGNUMBER',
                'barcode' => 'BARCODE',
                default => $field,
            };

            array_push($command, '-metadata', "{$key}={$value}");
        }

        return [...$command, '-f', $format, $target];
    }

    /**
     * Add the tags to a WAV file as an ID3 block behind the audio,
     * where tagging programs keep them. Every text is UTF-16 with a
     * byte order mark, so umlauts and other scripts read the same in
     * every program. The INFO list ffmpeg wrote holds them as UTF-8,
     * which a program that expects the Windows character set there
     * shows wrongly.
     *
     * @param  array<string, string>  $tags
     */
    private static function appendId3(string $path, array $tags): void
    {
        $text = fn (string $value): string => "\xFF\xFE".mb_convert_encoding($value, 'UTF-16LE', 'UTF-8');
        $frames = '';

        foreach ($tags as $field => $value) {
            $written = match (true) {
                isset(self::FRAMES[$field]) => [self::FRAMES[$field] => "\x01".$text($value)],
                // Version 2.3 keeps the year and the day apart: "2026" and "2411" for 24 November.
                $field === 'date' => ['TYER' => "\x00".substr($value, 0, 4), 'TDAT' => "\x00".substr($value, 8, 2).substr($value, 5, 2)],
                // A text frame with a name of its own, named as MusicBrainz Picard names it: CATALOGNUMBER, BARCODE.
                default => ['TXXX' => "\x01".$text(strtoupper(str_replace('_', '', $field)))."\x00\x00".$text($value)],
            };

            foreach ($written as $frame => $body) {
                $frames .= $frame.pack('N', strlen($body))."\x00\x00".$body;
            }
        }

        $size = strlen($frames);
        $tag = "ID3\x03\x00\x00".chr($size >> 21 & 0x7F).chr($size >> 14 & 0x7F).chr($size >> 7 & 0x7F).chr($size & 0x7F).$frames;
        $block = 'id3 '.pack('V', strlen($tag)).$tag.(strlen($tag) % 2 === 1 ? "\x00" : '');
        $file = fopen($path, 'r+b');

        if ($file === false) {
            return;
        }

        // A file past 4 GB has no room for its length in this place and keeps the INFO list only.
        if (fread($file, 4) === 'RIFF' && filesize($path) + strlen($block) <= 0xFFFFFFFF) {
            fseek($file, 0, SEEK_END);
            fwrite($file, (ftell($file) % 2 === 1 ? "\x00" : '').$block);
            $length = ftell($file);
            fseek($file, 4);
            fwrite($file, pack('V', $length - 8));
        }

        fclose($file);
    }
}
