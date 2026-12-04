<?php

namespace App\Http\Controllers;

use App\Models\Artist;
use App\Models\ArtistFile;
use App\Services\Releases\ImageTooLarge;
use App\Services\Releases\ReleaseImageSize;
use App\Services\Releases\ReleaseImageVariants;
use App\Support\WorkingCopy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * The picture of an artist, shown wherever the artist is listed. It is
 * stored with the disk it is on, as "disk:path", like the label's logo.
 */
class ArtistImageController extends Controller
{
    /**
     * The address of the artist's picture, or null when there is none.
     * It changes with the file, so browsers may keep what they loaded.
     */
    public static function url(Artist $artist): ?string
    {
        return self::stored($artist) === null ? null : route('artists.image.show', ['artist' => $artist->id, 'v' => substr(md5((string) $artist->image_path), 0, 8)]);
    }

    /** The types a stored file is taken in as it is: those of an upload. No SVG: it can carry scripts. */
    private const array TYPES = ['image/png', 'image/jpeg', 'image/webp'];

    /**
     * Store an uploaded picture and remove the one it replaces. Answers
     * with plain text, as the upload field expects. With `artist_file`
     * in place of an upload, a file that is stored with the artist
     * already becomes the picture, and the answer leads back to the page.
     */
    public function store(Request $request, Artist $artist, ReleaseImageVariants $variants): Response
    {
        $request->validate([
            'file' => ['required_without:artist_file', 'file', 'max:4096', 'mimetypes:image/png,image/jpeg,image/webp'],
            'artist_file' => ['sometimes', 'integer'],
        ], [
            'file.mimetypes' => __('The image has to be a PNG, JPEG or WebP file.'),
            'file.max' => __('The image can be 4 MB at most.'),
        ]);

        if ($request->has('artist_file')) {
            $this->take($artist, $artist->files()->findOrFail($request->integer('artist_file')), $variants);

            Inertia::flash('toast', ['type' => 'success', 'message' => __('Picture set.')]);

            return back();
        }

        $disk = WorkingCopy::disk();
        $file = $request->file('file');
        $path = $file->storeAs("artists/{$artist->label_id}", Str::uuid().'.'.$file->extension(), $disk);

        $this->forget($artist);
        $artist->update(['image_path' => "{$disk}:{$path}"]);

        return response('image', 200, ['Content-Type' => 'text/plain']);
    }

    public function show(Artist $artist): Response
    {
        [$disk, $path] = self::stored($artist) ?? abort(404);

        abort_unless(Storage::disk($disk)->exists($path), 404);

        return Storage::disk($disk)->response($path, null, ['Cache-Control' => 'private, max-age=31536000, immutable', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function destroy(Artist $artist): Response
    {
        $this->forget($artist);
        $artist->update(['image_path' => null]);

        return back();
    }

    /**
     * Where the picture is, as disk and path. A value from before
     * pictures were uploaded here, such as an address, is not one.
     *
     * @return array{string, string}|null
     */
    public static function stored(Artist $artist): ?array
    {
        $parts = explode(':', (string) $artist->image_path, 2);

        return count($parts) === 2 && array_key_exists($parts[0], (array) config('filesystems.disks')) ? [$parts[0], $parts[1]] : null;
    }

    /**
     * Make a file of the artist their picture. The picture is a copy of
     * its own, reduced to what a phone shows sharply: the file can be
     * retyped or deleted afterwards without taking the picture with it,
     * and lists do not load a press photo of several megabytes. Where no
     * reduced copy can be made, the file itself is copied when an upload
     * of it would have been taken.
     */
    private function take(Artist $artist, ArtistFile $file, ReleaseImageVariants $variants): void
    {
        try {
            $reduced = $variants->path($file, ReleaseImageSize::Share);
        } catch (ImageTooLarge) {
            $reduced = null;
        }

        if ($reduced === null && ! in_array($file->mime_type, self::TYPES, true)) {
            throw ValidationException::withMessages(['artist_file' => __('This file cannot be used as a picture. Choose a PNG, JPEG or WebP image.')]);
        }

        $source = Storage::disk($file->disk)->readStream($reduced ?? $file->path);

        if ($source === null) {
            throw ValidationException::withMessages(['artist_file' => __('The file is not in the storage any more.')]);
        }

        $disk = WorkingCopy::disk();
        $path = "artists/{$artist->label_id}/".Str::uuid().'.'.($reduced === null ? pathinfo($file->path, PATHINFO_EXTENSION) : 'jpg');
        Storage::disk($disk)->writeStream($path, $source);

        $this->forget($artist);
        $artist->update(['image_path' => "{$disk}:{$path}"]);
    }

    private function forget(Artist $artist): void
    {
        if ($stored = self::stored($artist)) {
            Storage::disk($stored[0])->delete($stored[1]);
        }
    }
}
