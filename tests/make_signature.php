<?php
declare(strict_types=1);
// Synthetic test scribble, never presented as a real person's signature.
$image = imagecreatetruecolor(400, 100);
imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
$ink = imagecolorallocate($image, 10, 40, 60);
imagesetthickness($image, 3);
for ($i = 10; $i < 380; $i++) {
    imageline($image, $i, (int) (50 + 24 * sin($i / 12)), $i + 1, (int) (50 + 24 * sin(($i + 1) / 12)), $ink);
}
ob_start(); imagepng($image); echo base64_encode(ob_get_clean()); imagedestroy($image);
