<?php
$dir = __DIR__ . '/../assets/images/cars';
if (!is_dir($dir)) {
    mkdir($dir, 0777, true);
}

// Create a 800x500 sleek vehicle placeholder image
$width = 800;
$height = 500;
$img = imagecreatetruecolor($width, $height);

// Gradient background
for ($y = 0; $y < $height; $y++) {
    $ratio = $y / $height;
    $r = (int)(15 * (1 - $ratio) + 6 * $ratio);
    $g = (int)(23 * (1 - $ratio) + 26 * $ratio);
    $b = (int)(42 * (1 - $ratio) + 18 * $ratio);
    $color = imagecolorallocate($img, $r, $g, $b);
    imageline($img, 0, $y, $width, $y, $color);
}

// Border
$borderColor = imagecolorallocate($img, 16, 185, 129);
imagerectangle($img, 10, 10, $width - 11, $height - 11, $borderColor);

// Text
$textColor = imagecolorallocate($img, 52, 211, 153);
$subColor = imagecolorallocate($img, 203, 213, 225);
$accentColor = imagecolorallocate($img, 251, 191, 36);

imagestring($img, 5, 300, 210, "DRIVEMATE FLEET", $textColor);
imagestring($img, 4, 280, 240, "Premium Vehicle Imagery", $subColor);
imagestring($img, 3, 310, 270, "[ Certified Clean ]", $accentColor);

imagejpeg($img, $dir . '/default-car.jpg', 92);
imagedestroy($img);
echo "Created default car image at: " . $dir . "/default-car.jpg\n";
