<?php

namespace App\Http\Controllers;

use App\Enums\ArtistFileKind;
use App\Http\Controllers\Concerns\ServesPrivateFiles;
use App\Models\Artist;
use App\Models\ArtistFile;
use App\Services\Releases\ImageTooLarge;
use App\Services\Releases\ReleaseImageSize;
use App\Services\Releases\ReleaseImageVariants;
use App\Support\IncomingFile;
use App\Support\WorkingCopy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Uploads and serves the files of an artist: press photos, a banner, a
 * rider, documents. Like the files of a release they sit on a private
 * disk or in a private bucket, and this controller is the only way the
 * signed-in label reaches them.
 */
class ArtistFileController extends Controller
{
    use ServesPrivateFiles;

    /**
     * What the artist page needs to list the files.
     *
     * @return list<array<string, mixed>>
     */
    public static function props(Artist $artist): array
    {
        return array_values($artist->files()->orderBy('kind')->orderBy('id')->get()->map(fn (ArtistFile $file): array => [
            ...$file->only(['id', 'original_name', 'mime_type', 'size', 'is_public']),
            'kind' => $file->kind->value,
            'is_image' => $file->isImage(),
            'uploaded_at' => $file->created_at?->toDateString(),
        ])->all());
    }

    public function store(Request $request, Artist $artist): RedirectResponse
    {
        $maxKilobytes = (int) config('royalties.uploads.max_kilobytes');

        $validated = $request->validate([
            'file' => ['nullable', 'required_without:upload', 'file', 'max:'.$maxKilobytes],
            ...IncomingFile::RULES,
            'kind' => ['nullable', Rule::enum(ArtistFileKind::class)],
        ], [
            'file.max' => 'The file is larger than the '.round($maxKilobytes / 1024).' MB this server accepts in one upload.',
            'file.uploaded' => 'The upload did not arrive completely. The file may be larger than the server accepts.',
        ]);

        $upload = IncomingFile::from($request, $artist->label_id, $maxKilobytes);
        $extension = $upload->extension();

        if (in_array(strtolower(pathinfo($upload->name, PATHINFO_EXTENSION)), ReleaseFileController::REFUSED_EXTENSIONS, true)) {
            $upload->discard();

            return back()->withErrors(['file' => 'Files of this type cannot be stored here.']);
        }

        $disk = WorkingCopy::disk();
        $path = $upload->storeAs("artists/{$artist->label_id}/{$artist->id}", Str::uuid()->toString().($extension !== '' ? ".{$extension}" : ''), $disk);

        if ($path === false) {
            return back()->withErrors(['file' => 'The file could not be stored.']);
        }

        try {
            $file = $artist->files()->create([
                'label_id' => $artist->label_id,
                'user_id' => $request->user()?->id,
                'kind' => ArtistFileKind::tryFrom((string) ($validated['kind'] ?? '')) ?? ArtistFileKind::guess($upload->mimeType, $extension),
                'disk' => $disk,
                'path' => $path,
                'original_name' => Str::limit(basename($upload->name), 250, ''),
                'mime_type' => $upload->mimeType,
                'size' => $upload->size,
                'checksum' => $upload->checksum(),
            ]);
        } catch (Throwable $exception) {
            // Without its record nothing would ever remove the stored file.
            Storage::disk($disk)->delete($path);

            throw $exception;
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name uploaded.', ['name' => $file->original_name])]);

        return back();
    }

    /**
     * Send a file to the browser. An image is shown in place, and in a
     * smaller size with ?size=thumb or ?size=medium; anything else, or any
     * file when ?download=1 is given, is sent as a download.
     */
    public function show(Request $request, ArtistFile $artistFile, ReleaseImageVariants $variants): Response
    {
        $validated = $request->validate(['size' => ['nullable', Rule::enum(ReleaseImageSize::class)]]);
        $size = ReleaseImageSize::tryFrom((string) ($validated['size'] ?? ''));

        if ($size !== null && ! $request->boolean('download')) {
            try {
                $variant = $variants->path($artistFile, $size);
            } catch (ImageTooLarge) {
                abort(404);
            }

            // Without a variant (not an image, or one that cannot be read) the original is sent.
            if ($variant !== null) {
                return $this->variant($request, $artistFile->original_name, $variant);
            }
        }

        // Asked only here: a resized image that is kept is sent without a request to the bucket.
        abort_unless(Storage::disk($artistFile->disk)->exists($artistFile->path), 404);

        $inline = ! $request->boolean('download') && $artistFile->isImage();

        return $this->privateFile(
            $artistFile->disk,
            $artistFile->path,
            $inline ? (string) $artistFile->mime_type : 'application/octet-stream',
            $this->disposition($inline, $artistFile->original_name),
        );
    }

    /**
     * Change what a file is, or whether a website may show it.
     */
    public function update(Request $request, ArtistFile $artistFile): RedirectResponse
    {
        $artistFile->update($request->validate([
            'kind' => ['sometimes', 'required', Rule::enum(ArtistFileKind::class)],
            'is_public' => ['sometimes', 'required', 'boolean'],
        ]));

        return back();
    }

    public function destroy(ArtistFile $artistFile): RedirectResponse
    {
        $artistFile->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('File deleted.')]);

        return back();
    }
}
