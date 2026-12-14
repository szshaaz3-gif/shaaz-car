<?php
/**
 * Download high-res photography for Swift and Mustang
 */

$targetDir = __DIR__ . '/../assets/images/cars';

function fetchUrlImage($url, $destination) {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36');
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    $data = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode === 200 && !empty($data)) {
        file_put_contents($destination, $data);
        return true;
    }
    return false;
}

// 1. Red Hatchback for Maruti Swift
$swiftCandidates = [
    'https://images.unsplash.com/photo-1541899481282-d53bffe3c35d?w=900&auto=format&fit=crop&q=80',
    'https://images.unsplash.com/photo-1590362891991-f776e747a588?w=900&auto=format&fit=crop&q=80',
    'https://images.unsplash.com/photo-1503376780353-7e6692767b70?w=900&auto=format&fit=crop&q=80'
];

foreach ($swiftCandidates as $url) {
    if (fetchUrlImage($url, $targetDir . '/swift.jpg')) {
        echo "[SUCCESS] Downloaded real car photo for Swift -> assets/images/cars/swift.jpg\n";
        copy($targetDir . '/swift.jpg', $targetDir . '/swift_1.jpg');
        break;
    }
}

// 2. High-performance Mustang GT Sports Coupe
$mustangCandidates = [
    'https://images.unsplash.com/photo-1584345604476-8ec5e12e42dd?w=900&auto=format&fit=crop&q=80',
    'https://images.unsplash.com/photo-1552519507-da3b142c6e3d?w=900&auto=format&fit=crop&q=80',
    'https://images.unsplash.com/photo-1494976388531-d1058494cdd8?w=900&auto=format&fit=crop&q=80'
];

foreach ($mustangCandidates as $url) {
    if (fetchUrlImage($url, $targetDir . '/mustang.jpg')) {
        echo "[SUCCESS] Downloaded real car photo for Mustang -> assets/images/cars/mustang.jpg\n";
        copy($targetDir . '/mustang.jpg', $targetDir . '/mustang_1.jpg');
        break;
    }
}
