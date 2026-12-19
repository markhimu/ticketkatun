<?php

namespace App\Services;

use App\Exceptions\ApiException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * §20.4: images only (jpg/png/webp, ≤ 5 MB), re-encoded with GD to WebP (strips metadata and
 * anything hidden in the file), random names. Public disk for event images, private for documents.
 */
final class ImageService
{
    public const MAX_BYTES = 5 * 1024 * 1024;

    public function storePublicImage(UploadedFile $file, string $folder, int $maxWidth = 1920): string
    {
        $webp = $this->reencode($file, $maxWidth);
        $path = trim($folder, '/').'/'.Str::lower((string) Str::ulid()).'.webp';
        Storage::disk('public')->put($path, $webp);

        return $path;
    }

    /** Trade licence etc.: images re-encoded, PDFs stored as-is on the private disk. */
    public function storePrivateDocument(UploadedFile $file, string $folder): string
    {
        if ($file->getSize() > self::MAX_BYTES) {
            throw new ApiException('FILE_TOO_LARGE', 'Files must be 5 MB or smaller.', 422);
        }
        $mime = $file->getMimeType();
        $name = trim($folder, '/').'/'.Str::lower((string) Str::ulid());
        if ($mime === 'application/pdf') {
            $head = (string) file_get_contents($file->getRealPath(), false, null, 0, 5);
            if ($head !== '%PDF-') {
                throw new ApiException('INVALID_FILE', 'Upload a JPG, PNG, WebP or PDF file.', 422);
            }
            Storage::disk('local')->putFileAs(dirname($name), $file, basename($name).'.pdf');

            return $name.'.pdf';
        }
        Storage::disk('local')->put($name.'.webp', $this->reencode($file, 2400));

        return $name.'.webp';
    }

    public function reencode(UploadedFile $file, int $maxWidth): string
    {
        if ($file->getSize() > self::MAX_BYTES) {
            throw new ApiException('FILE_TOO_LARGE', 'Images must be 5 MB or smaller.', 422);
        }
        $info = @getimagesize($file->getRealPath());
        $type = $info[2] ?? null;
        $src = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($file->getRealPath()),
            IMAGETYPE_PNG => @imagecreatefrompng($file->getRealPath()),
            IMAGETYPE_WEBP => @imagecreatefromwebp($file->getRealPath()),
            default => false,
        };
        if (! $src) {
            throw new ApiException('INVALID_IMAGE', 'Upload a JPG, PNG or WebP image.', 422);
        }
        [$w, $h] = [imagesx($src), imagesy($src)];
        if ($w > 8000 || $h > 8000) {
            imagedestroy($src);
            throw new ApiException('INVALID_IMAGE', 'Image dimensions are too large.', 422);
        }
        if ($w > $maxWidth) {
            $nh = (int) round($h * $maxWidth / $w);
            $dst = imagecreatetruecolor($maxWidth, $nh);
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $maxWidth, $nh, $w, $h);
            imagedestroy($src);
            $src = $dst;
        }
        ob_start();
        imagewebp($src, null, 82);
        $out = (string) ob_get_clean();
        imagedestroy($src);

        return $out;
    }

    /** §21.1: 1200×630 OG image from the cover + title when no custom OG image is set. */
    public function generateOgImage(?string $coverPath, string $title, string $accent = '#EE3B24'): string
    {
        $img = imagecreatetruecolor(1200, 630);
        [$r, $g, $b] = sscanf($accent, '#%02x%02x%02x');
        imagefill($img, 0, 0, imagecolorallocate($img, 17, 17, 17));
        if ($coverPath && Storage::disk('public')->exists($coverPath)) {
            $cover = @imagecreatefromstring(Storage::disk('public')->get($coverPath));
            if ($cover) {
                $cw = imagesx($cover);
                $ch = imagesy($cover);
                $scale = max(1200 / $cw, 630 / $ch);
                $sw = (int) (1200 / $scale);
                $sh = (int) (630 / $scale);
                imagecopyresampled($img, $cover, 0, 0, (int) (($cw - $sw) / 2), (int) (($ch - $sh) / 2), 1200, 630, $sw, $sh);
                imagedestroy($cover);
            }
        }
        imagefilledrectangle($img, 0, 430, 1200, 630, imagecolorallocatealpha($img, 0, 0, 0, 30));
        imagefilledrectangle($img, 0, 622, 1200, 630, imagecolorallocate($img, $r, $g, $b));
        $font = resource_path('fonts/NotoSans-Bold.ttf');
        $white = imagecolorallocate($img, 255, 255, 255);
        $line = mb_strimwidth($title, 0, 48, '…');
        imagettftext($img, 44, 0, 50, 530, $white, $font, $line);
        // Official reverse logo (logo pack) under the title.
        $logo = @imagecreatefrompng(resource_path('brand/logo-reverse-600.png'));
        if ($logo) {
            imagealphablending($img, true);
            $lh = 36;
            $lw = (int) round(imagesx($logo) * $lh / imagesy($logo));
            imagecopyresampled($img, $logo, 50, 560, 0, 0, $lw, $lh, imagesx($logo), imagesy($logo));
            imagedestroy($logo);
        } else {
            imagettftext($img, 24, 0, 50, 590, imagecolorallocate($img, $r, $g, $b), $font, 'TicketKatun.com');
        }
        ob_start();
        imagewebp($img, null, 85);
        $out = (string) ob_get_clean();
        imagedestroy($img);
        $path = 'og/'.Str::lower((string) Str::ulid()).'.webp';
        Storage::disk('public')->put($path, $out);

        return $path;
    }
}
