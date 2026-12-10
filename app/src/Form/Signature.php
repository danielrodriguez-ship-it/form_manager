<?php
declare(strict_types=1);
namespace M17\Form;

use M17\Http\HttpError;

final class Signature
{
    public static function sanitize(mixed $input): string
    {
        if (!is_string($input) || strlen($input) > 700000) { throw new HttpError(422, 'Firma inválida o demasiado grande.'); }
        $input = preg_replace('~^data:image/png;base64,~', '', $input);
        $bytes = base64_decode($input, true);
        $info = $bytes === false ? false : @getimagesizefromstring($bytes);
        if (!$info || $info[2] !== IMAGETYPE_PNG || $info[0] < 40 || $info[1] < 20
            || $info[0] > 2000 || $info[1] > 1000) { throw new HttpError(422, 'Se requiere una firma PNG de dimensiones válidas.'); }
        $source = @imagecreatefromstring($bytes);
        if (!$source) { throw new HttpError(422, 'Firma PNG inválida.'); }
        $clean = imagecreatetruecolor($info[0], $info[1]);
        imagefill($clean, 0, 0, imagecolorallocate($clean, 255, 255, 255));
        imagecopy($clean, $source, 0, 0, 0, 0, $info[0], $info[1]);
        imagedestroy($source);
        $ink = 0;
        for ($y = 0; $y < $info[1]; $y++) {
            for ($x = 0; $x < $info[0]; $x++) {
                $rgb = imagecolorat($clean, $x, $y);
                if ((($rgb >> 16) & 255) < 220 && (($rgb >> 8) & 255) < 220 && ($rgb & 255) < 220) { $ink++; }
            }
        }
        if ($ink < 30) { imagedestroy($clean); throw new HttpError(422, 'La firma está vacía.'); }
        ob_start();
        imagepng($clean);
        $png = ob_get_clean();
        imagedestroy($clean);
        return base64_encode($png);
    }
}
