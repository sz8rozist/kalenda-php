<?php

declare(strict_types=1);

namespace App\Media;

use App\Http\ApiException;

/**
 * A feltöltött kép ellenőrzése és feldolgozása: a tartalom valódi kép-e (nem csak a kiterjesztés), a pixelszám korlátja
 * (dekompressziós bomba ellen), az EXIF-tájolás alkalmazása, átméretezés a megadott dobozba (nagyítás nélkül), majd újrakódolás –
 * ezzel az EXIF (GPS-hely, eszköz) is eltűnik. Átlátszó kép PNG marad, minden más JPEG.
 */
final class ImageProcessor
{
    /** Ennyi pixel felett (kb. 40 megapixel) elutasítjuk a képet. */
    private const MAX_PIXELS = 40_000_000;
    private const SUPPORTED = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];

    /** @return array{bytes: string, extension: string, contentType: string} */
    public function process(string $raw, int $maxWidth, int $maxHeight, string $field): array
    {
        // A méretet a teljes dekódolás ELŐTT kérdezzük le (a fejlécből).
        $info = @getimagesizefromstring($raw);
        if ($info === false || !in_array($info[2], self::SUPPORTED, true)) {
            throw self::invalid($field);
        }
        [$width, $height] = $info;
        if ($width < 1 || $height < 1 || $width * $height > self::MAX_PIXELS) {
            throw ApiException::field($field, 'A kép túl nagy felbontású (legfeljebb 40 megapixel).');
        }

        $image = @imagecreatefromstring($raw);
        if ($image === false) {
            throw self::invalid($field);
        }
        if ($info[2] === IMAGETYPE_JPEG) {
            $image = $this->orient($image, $raw);
        }
        $image = $this->fit($image, $maxWidth, $maxHeight);

        $alpha = $info[2] !== IMAGETYPE_JPEG && $this->hasTransparency($image);
        ob_start();
        if ($alpha) {
            imagesavealpha($image, true);
            imagepng($image, null, 6);
        } else {
            // JPEG-nek nincs átlátszóság: fehér háttérre rajzoljuk.
            $flat = imagecreatetruecolor(imagesx($image), imagesy($image));
            imagefill($flat, 0, 0, (int) imagecolorallocate($flat, 255, 255, 255));
            imagecopy($flat, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));
            imagejpeg($flat, null, 86);
        }
        $bytes = (string) ob_get_clean();

        return ['bytes' => $bytes, 'extension' => $alpha ? 'png' : 'jpg', 'contentType' => $alpha ? 'image/png' : 'image/jpeg'];
    }

    private static function invalid(string $field): ApiException
    {
        return ApiException::field($field, 'A fájl nem érvényes kép (jpg, png vagy webp).');
    }

    /** Az EXIF-tájolás alkalmazása (telefonos fotók). */
    private function orient(\GdImage $image, string $raw): \GdImage
    {
        if (!function_exists('exif_read_data')) {
            return $image;
        }
        $exif = @exif_read_data('data://image/jpeg;base64,' . base64_encode($raw));
        $rotated = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };

        return $rotated === false ? $image : $rotated;
    }

    /** Átméretezés a dobozba, arányosan és nagyítás nélkül. */
    private function fit(\GdImage $image, int $maxWidth, int $maxHeight): \GdImage
    {
        $w = imagesx($image);
        $h = imagesy($image);
        if ($w <= $maxWidth && $h <= $maxHeight) {
            return $image;
        }
        $scale = min($maxWidth / $w, $maxHeight / $h);
        $scaled = imagescale($image, max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)), IMG_BICUBIC);

        return $scaled === false ? $image : $scaled;
    }

    private function hasTransparency(\GdImage $image): bool
    {
        $w = imagesx($image);
        $h = imagesy($image);
        // Rácsmintás mintavétel (a kép már legfeljebb a doboz méretű, de így is gyors marad).
        $stepX = max(1, intdiv($w, 200));
        $stepY = max(1, intdiv($h, 200));
        for ($y = 0; $y < $h; $y += $stepY) {
            for ($x = 0; $x < $w; $x += $stepX) {
                if (((imagecolorat($image, $x, $y) >> 24) & 0x7F) > 0) {
                    return true;
                }
            }
        }

        return false;
    }
}
