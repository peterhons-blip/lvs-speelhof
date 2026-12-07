<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class SchoolBrand
{
    private static function path(int $school): string
    {
        if ($school<2) throw new \LogicException('Legacy school branding is managed separately.');
        return storage_path('app/private/school-brand/'.$school.'/logo.png');
    }

    public static function hasLogo(int $school): bool
    {
        return $school>1 && is_file(self::path($school)) && !is_link(self::path($school));
    }

    public static function save(int $school,UploadedFile $file): void
    {
        $path=self::path($school);
        $image=@getimagesize($file->getRealPath());
        abort_unless($image && $image[2]===IMAGETYPE_PNG && $image[0]<=2000 && $image[1]<=2000,422,'Upload een geldig PNG-logo.');
        // Decode and re-encode, never serve the original uploaded bytes.
        abort_unless(function_exists('imagecreatefrompng'),503,'PHP GD is vereist voor logo-upload.');
        $decoded=@imagecreatefrompng($file->getRealPath());
        abort_unless($decoded,422,'Ongeldig PNG-bestand.');
        File::ensureDirectoryExists(dirname($path),0700,true);
        $tmp=tempnam(dirname($path),'logo-');
        try {
            imagealphablending($decoded,false);
            imagesavealpha($decoded,true);
            if (!$tmp || !imagepng($decoded,$tmp) || !rename($tmp,$path)) throw new \RuntimeException('Logo kon niet worden opgeslagen.');
        } finally {
            if ($tmp && is_file($tmp)) @unlink($tmp);
            imagedestroy($decoded);
        }
    }

    public static function response(int $school): BinaryFileResponse
    {
        abort_unless(self::hasLogo($school),404);
        return response()->file(self::path($school),['Content-Type'=>'image/png','X-Content-Type-Options'=>'nosniff','Cache-Control'=>'private, no-store']);
    }
}
