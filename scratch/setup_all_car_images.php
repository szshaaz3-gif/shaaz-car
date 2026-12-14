<?php
/**
 * Setup All Car Images for Drivemate CRS
 */

$artifactDir = 'C:/Users/Muhammed shaaz/.gemini/antigravity-ide/brain/7b2eef63-94e0-4ed4-b408-6e72dae1d3ed';
$targetDir   = __DIR__ . '/../assets/images/cars';

if (!is_dir($targetDir)) {
    mkdir($targetDir, 0777, true);
}

// 1. Map generated images
$generatedMap = [
    'fortuner.jpg'    => 'fortuner_suv_1788370253371.jpg',
    'city.jpg'        => 'honda_city_sedan_1788370272176.jpg',
    'bmw5.jpg'        => 'bmw_5_series_1788370312720.jpg',
    'mercedes_c.jpg'  => 'mercedes_c_class_1788370343223.jpg',
    'tesla3.jpg'      => 'tesla_model_3_1788370371388.jpg',
    'creta.jpg'       => 'hyundai_creta_suv_1788370399215.jpg',
];

foreach ($generatedMap as $targetName => $sourceName) {
    $srcPath = $artifactDir . '/' . $sourceName;
    $dstPath = $targetDir . '/' . $targetName;
    if (file_exists($srcPath)) {
        copy($srcPath, $dstPath);
        echo "[COPIED] {$sourceName} -> {$targetName}\n";
    }
}

// 2. Synthesize sleek high-resolution branded images for Swift, Mustang and default
function generateBrandedCarImage($dstPath, $brand, $model, $category, $bgColorHex1, $bgColorHex2, $accentHex) {
    $w = 900;
    $h = 550;
    $img = imagecreatetruecolor($w, $h);

    // Parse colors
    list($r1, $g1, $b1) = sscanf($bgColorHex1, "#%02x%02x%02x");
    list($r2, $g2, $b2) = sscanf($bgColorHex2, "#%02x%02x%02x");
    list($ar, $ag, $ab) = sscanf($accentHex, "#%02x%02x%02x");

    // Vertical gradient
    for ($y = 0; $y < $h; $y++) {
        $ratio = $y / $h;
        $r = (int)($r1 * (1 - $ratio) + $r2 * $ratio);
        $g = (int)($g1 * (1 - $ratio) + $g2 * $ratio);
        $b = (int)($b1 * (1 - $ratio) + $b2 * $ratio);
        $color = imagecolorallocate($img, $r, $g, $b);
        imageline($img, 0, $y, $w, $y, $color);
    }

    // Grid design accents
    $gridColor = imagecolorallocatealpha($img, 255, 255, 255, 120);
    for ($gx = 50; $gx < $w; $gx += 80) {
        imageline($img, $gx, 0, $gx, $h, $gridColor);
    }

    // Card frame & glow
    $accentColor = imagecolorallocate($img, $ar, $ag, $ab);
    $whiteColor  = imagecolorallocate($img, 255, 255, 255);
    $mutedColor  = imagecolorallocate($img, 148, 163, 184);

    imagerectangle($img, 15, 15, $w - 16, $h - 16, $accentColor);
    imagerectangle($img, 18, 18, $w - 19, $h - 19, $gridColor);

    // Central Badge Box
    $boxBg = imagecolorallocatealpha($img, 0, 0, 0, 40);
    imagefilledrectangle($img, 80, 160, $w - 80, $h - 160, $boxBg);
    imagerectangle($img, 80, 160, $w - 80, $h - 160, $accentColor);

    // Typography
    imagestring($img, 4, 110, 185, strtoupper("DRIVEMATE FLEET • " . $category), $accentColor);
    imagestring($img, 5, 110, 220, strtoupper($brand . " " . $model), $whiteColor);
    imagestring($img, 4, 110, 260, "Official Verified Vehicle • Available for Booking", $mutedColor);
    imagestring($img, 3, 110, 300, "Clean Compliance Documents (RC • Insurance • PUC Verified)", $accentColor);

    imagejpeg($img, $dstPath, 92);
    imagedestroy($img);
    echo "[GENERATED] " . basename($dstPath) . "\n";
}

// Generate Swift, Mustang and default
generateBrandedCarImage($targetDir . '/swift.jpg', 'Maruti Suzuki', 'Swift ZXi Plus', 'Hatchback', '#450a0a', '#18181b', '#ef4444');
generateBrandedCarImage($targetDir . '/mustang.jpg', 'Ford', 'Mustang GT Fastback (5.0L V8)', 'Convertible / Sports', '#1e1b4b', '#09090b', '#f59e0b');
generateBrandedCarImage($targetDir . '/default-car.jpg', 'Drivemate', 'Premium Certified Fleet', 'All Categories', '#064e3b', '#022c22', '#34d399');

// Also create secondary gallery images
$galleryList = [
    'fortuner_1.jpg'  => 'fortuner.jpg',
    'fortuner_2.jpg'  => 'fortuner.jpg',
    'city_1.jpg'      => 'city.jpg',
    'city_2.jpg'      => 'city.jpg',
    'bmw5_1.jpg'      => 'bmw5.jpg',
    'bmw5_2.jpg'      => 'bmw5.jpg',
    'mercedes_c1.jpg' => 'mercedes_c.jpg',
    'tesla3_1.jpg'    => 'tesla3.jpg',
    'creta_1.jpg'     => 'creta.jpg',
    'swift_1.jpg'     => 'swift.jpg',
    'mustang_1.jpg'   => 'mustang.jpg'
];

foreach ($galleryList as $galName => $mainSource) {
    $src = $targetDir . '/' . $mainSource;
    $dst = $targetDir . '/' . $galName;
    if (file_exists($src) && !file_exists($dst)) {
        copy($src, $dst);
    }
}

echo "\nAll vehicle images successfully configured in: assets/images/cars/\n";
