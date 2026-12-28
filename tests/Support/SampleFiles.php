<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Small invented files. An upload is moved away, so every call writes a new one. */
final class SampleFiles
{
    public static function pdf(string $text = 'različica A'): string
    {
        return "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\n% {$text}\ntrailer<</Root 1 0 R>>\n%%EOF\n";
    }

    /**
     * A photo of $width by $height whose top left corner is red, all else blue.
     *
     * @param int $orientation as cameras write it; 6 means "turn it a quarter clockwise to see it upright"
     */
    public static function photo(int $width = 80, int $height = 40, int $orientation = 1, bool $location = true): string
    {
        $image = imagecreatetruecolor(max(1, $width), max(1, $height));
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 0, 0, 255));
        imagefilledrectangle($image, 0, 0, intdiv($width, 2) - 1, intdiv($height, 2) - 1, (int) imagecolorallocate($image, 255, 0, 0));
        ob_start();
        imagejpeg($image, null, 95);
        $jpeg = (string) ob_get_clean();

        $entries = pack('vvVV', 0x0112, 3, 1, $orientation);
        $gps = '';
        if ($location) {
            $entries .= pack('vvVV', 0x8825, 4, 1, 38);
            // 46 degrees 3 minutes 4 seconds north.
            $gps = pack('v', 2).pack('vvV', 1, 2, 2)."N\0\0\0".pack('vvVV', 2, 5, 3, 68).pack('V', 0).pack('V6', 46, 1, 3, 1, 4, 1);
        }
        $exif = "Exif\0\0II*\0\x08\0\0\0".pack('v', $location ? 2 : 1).$entries.pack('V', 0).$gps;

        return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', \strlen($exif) + 2).$exif.substr($jpeg, 2);
    }

    /**
     * Photos of the same kind in HEIC, made with heif-enc from what photo() gives, with an invented colour
     * profile: "turned" is one whose red corner is at the top right when upright, 80 by 160; "tiles" is the
     * same in 128 by 256, cut into tiles as phones do; "two" has an unturned one of 160 by 80 before the turned one.
     */
    public static function heic(string $name = 'turned'): string
    {
        return (string) file_get_contents(__DIR__.'/files/'.$name.'.heic');
    }

    /** Only as much of an app as CUG looks at. */
    public static function apk(string $contents = 'izmišljeno'): string
    {
        return SampleRigs::zip(['AndroidManifest.xml' => "\x03\0\x08\0", 'classes.dex' => $contents]);
    }

    public static function upload(string $name, string $contents): UploadedFile
    {
        $path = \dirname(__DIR__, 2).'/var/test-data'.getenv('TEST_TOKEN').'/uploads/'.bin2hex(random_bytes(8));
        file_put_contents($path, $contents);

        return new UploadedFile($path, $name, test: true);
    }
}
