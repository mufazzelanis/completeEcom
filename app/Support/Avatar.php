<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Profile photos of customers and staff. Every photo is drawn again as a small square: turned the way
 * the phone held it, without the place and time a phone writes into its pictures, and without
 * anything that is not a picture.
 */
class Avatar
{
    public const SIZE = 400;
    public const RULES = ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:8192'];
    private const MAX_PIXELS = 16_000_000; // more would not fit in the server's memory; the page sends 800 × 800

    /** Saves the new photo and removes the previous one. */
    public static function save(User $user, UploadedFile $file): void
    {
        $path = 'avatars/' . Str::random(40) . '.' . (function_exists('imagewebp') ? 'webp' : 'jpg');
        Storage::disk('public')->put($path, self::draw($file));
        $old = $user->avatar;
        $user->forceFill(['avatar' => $path])->save();
        self::forget($old);
    }

    /** Back to the initial; a photo that came with Google / Facebook sign-in goes too. */
    public static function remove(User $user): void
    {
        $old = $user->avatar;
        $user->forceFill(['avatar' => null, 'avatar_url' => null])->save();
        self::forget($old);
    }

    public static function forget(?string $path): void
    {
        if ($path && str_starts_with($path, 'avatars/')) {
            Storage::disk('public')->delete($path);
        }
    }

    private static function draw(UploadedFile $file): string
    {
        $source = $file->getRealPath();
        [$w, $h] = @getimagesize($source) ?: [0, 0];
        if ($w * $h > self::MAX_PIXELS) {
            throw ValidationException::withMessages(['photo' => 'This picture is too large. Please choose a smaller one.']);
        }
        $image = $w ? @imagecreatefromstring((string) file_get_contents($source)) : false;
        if (! $image) {
            throw ValidationException::withMessages(['photo' => 'This picture could not be read. Please choose a JPG or PNG photo.']);
        }

        $turn = function_exists('exif_read_data') && $file->getMimeType() === 'image/jpeg'
            ? [3 => 180, 6 => -90, 8 => 90][(int) ((@exif_read_data($source) ?: [])['Orientation'] ?? 1)] ?? 0 : 0;
        if ($turn) {
            $image = imagerotate($image, $turn, 0);
        }

        $w = imagesx($image);
        $h = imagesy($image);
        $side = min($w, $h);
        $square = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagefill($square, 0, 0, imagecolorallocate($square, 255, 255, 255));
        // a standing photo keeps more of its top, where the face is
        imagecopyresampled($square, $image, 0, 0, intdiv($w - $side, 2), (int) (($h - $side) * .25), self::SIZE, self::SIZE, $side, $side);

        ob_start();
        function_exists('imagewebp') ? imagewebp($square, null, 84) : imagejpeg($square, null, 85);

        return (string) ob_get_clean();
    }
}
