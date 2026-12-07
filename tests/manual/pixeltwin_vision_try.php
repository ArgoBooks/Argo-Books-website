<?php
// Calls the real Claude API once per photo. Costs a few cents. Run: php tests/manual/pixeltwin_vision_try.php
if (php_sapi_name() !== 'cli') {
    exit(1);
}
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../pixeltwin/lib/vision.php';

foreach (['A', 'B'] as $name) {
    $path = 'C:\\Users\\evand\\Desktop\\Pixel Twin\\photos\\' . $name . '_crop.png';
    $src = imagecreatefrompng($path);
    $dst = imagecreatetruecolor(512, 512);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, 512, 512, imagesx($src), imagesy($src));
    ob_start();
    imagepng($dst);
    $png = (string) ob_get_clean();

    $result = pixeltwin_vision_send($png);
    echo $name, ': ', json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";
    echo $name, ' judge: ', json_encode(pixeltwin_judge($result)), "\n";
}