<?php

namespace App\Services\Pages;

use App\Services\Forms\FormLinks;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Pictures for pages: ones Martin uploads, and the drawn scenes that come with the app. An upload is redrawn as a WebP of
 * at most 1600 pixels, which keeps pages fast and drops anything hidden in the file, such as where a photo was taken.
 */
class PagePictures
{
    private const MAX_SIDE = 1600;

    /** Uploads are named {workspace}-{random}, so each account only sees its own in the picker. */
    public static function path(string $name): ?string
    {
        return preg_match('/^\d+-[a-z0-9]{20}$/', $name) ? storage_path('app/private/page-pictures/'.$name.'.webp') : null;
    }

    public static function store(UploadedFile $file, int $workspace): ?string
    {
        $image = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if (! $image) {
            return null;
        }
        imagepalettetotruecolor($image);
        // Phone photos are often stored sideways with a note saying which way is up.
        $turn = $file->getMimeType() === 'image/jpeg' && function_exists('exif_read_data') ? (@exif_read_data($file->getRealPath())['Orientation'] ?? 1) : 1;
        if ($angle = [3 => 180, 6 => -90, 8 => 90][$turn] ?? 0) {
            $image = imagerotate($image, $angle, 0);
        }
        $scale = min(1, self::MAX_SIDE / max(imagesx($image), imagesy($image)));
        if ($scale < 1) {
            $image = imagescale($image, (int) round(imagesx($image) * $scale), (int) round(imagesy($image) * $scale), IMG_BICUBIC);
        }
        imagesavealpha($image, true);
        $name = $workspace.'-'.Str::lower(Str::random(20));
        File::ensureDirectoryExists(dirname(self::path($name)));

        return imagewebp($image, self::path($name), 82) ? self::url($name) : null;
    }

    public static function url(string $name): string
    {
        return FormLinks::route('pages.picture', $name);
    }

    /** @return list<string> addresses to choose from: this account's uploads, newest first, then the drawn scenes */
    public static function choices(int $workspace): array
    {
        $uploads = collect(File::glob(storage_path('app/private/page-pictures/'.$workspace.'-*.webp')))
            ->sortByDesc(fn ($p) => filemtime($p))->take(60)->map(fn ($p) => self::url(basename($p, '.webp')));
        $scenes = collect(File::glob(public_path('forms/pictures/*.webp')))->map(fn ($p) => FormLinks::route('forms.picture', basename($p, '.webp')));

        return $uploads->concat($scenes)->values()->all();
    }
}
