<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

// If function not yet in functions.php, define test function:
if (!function_exists('validate_and_normalize_email')) {
    function validate_and_normalize_email(?string $rawEmail): array {
        $email = trim((string)($rawEmail ?? ''));

        if (empty($email)) {
            return [
                'valid'      => false,
                'normalized' => '',
                'local'      => '',
                'domain'     => '',
                'error'      => 'Email address is required.'
            ];
        }

        $normalized = strtolower($email);

        if (strlen($normalized) > 254) {
            return [
                'valid'      => false,
                'normalized' => '',
                'local'      => '',
                'domain'     => '',
                'error'      => 'Email address is too long. Maximum allowed length is 254 characters.'
            ];
        }

        if (substr_count($normalized, '@') !== 1) {
            return [
                'valid'      => false,
                'normalized' => '',
                'local'      => '',
                'domain'     => '',
                'error'      => 'Invalid email format. Email must contain exactly one "@" symbol.'
            ];
        }

        list($localPart, $domainPart) = explode('@', $normalized, 2);

        if (empty($localPart) || strlen($localPart) > 64) {
            return [
                'valid'      => false,
                'normalized' => '',
                'local'      => $localPart,
                'domain'     => $domainPart,
                'error'      => 'Invalid email username. The portion before "@" must be between 1 and 64 characters.'
            ];
        }

        if (str_starts_with($localPart, '.') || str_ends_with($localPart, '.') || str_contains($localPart, '..')) {
            return [
                'valid'      => false,
                'normalized' => '',
                'local'      => $localPart,
                'domain'     => $domainPart,
                'error'      => 'Invalid email username. Username cannot start, end with, or contain consecutive dots.'
            ];
        }

        if (empty($domainPart) || strlen($domainPart) > 255 || !str_contains($domainPart, '.')) {
            return [
                'valid'      => false,
                'normalized' => '',
                'local'      => $localPart,
                'domain'     => $domainPart,
                'error'      => 'Invalid email domain. Please provide a complete domain (e.g. name@example.com).'
            ];
        }

        if (!filter_var($normalized, FILTER_VALIDATE_EMAIL)) {
            return [
                'valid'      => false,
                'normalized' => '',
                'local'      => $localPart,
                'domain'     => $domainPart,
                'error'      => 'Invalid email address format. Please enter a valid email address.'
            ];
        }

        $domainLabels = explode('.', $domainPart);
        $tld = end($domainLabels);

        if (count($domainLabels) < 2 || strlen($tld) < 2 || !preg_match('/^[a-z]+$/', $tld)) {
            return [
                'valid'      => false,
                'normalized' => '',
                'local'      => $localPart,
                'domain'     => $domainPart,
                'error'      => "Invalid top-level domain '.{$tld}'. Email domain must end with a valid extension (e.g. .com, .in, .org, .net)."
            ];
        }

        foreach ($domainLabels as $label) {
            if (empty($label) || strlen($label) > 63 || !preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/', $label)) {
                return [
                    'valid'      => false,
                    'normalized' => '',
                    'local'      => $localPart,
                    'domain'     => $domainPart,
                    'error'      => "Invalid domain component '{$label}' in email. Domain parts must be alphanumeric and cannot start or end with hyphens."
                ];
            }
        }

        $typoMap = [
            'gl.com'        => 'gmail.com',
            'gil.com'       => 'gmail.com',
            'gmai.com'      => 'gmail.com',
            'gmal.com'      => 'gmail.com',
            'gmaill.com'    => 'gmail.com',
            'gamil.com'     => 'gmail.com',
            'gmial.com'     => 'gmail.com',
            'gma.com'       => 'gmail.com',
            'gmai.co'       => 'gmail.com',
            'gmaill.co'     => 'gmail.com',
            'gmai.in'       => 'gmail.com',
            'gmai.co.in'    => 'gmail.com',
            'gmai.org'      => 'gmail.com',
            'gmai.net'      => 'gmail.com',
            'yaho.com'      => 'yahoo.com',
            'yahooo.com'    => 'yahoo.com',
            'yhoo.com'      => 'yahoo.com',
            'ymail.co'      => 'yahoo.com',
            'hotmial.com'   => 'hotmail.com',
            'hotmai.com'    => 'hotmail.com',
            'hotmaill.com'  => 'hotmail.com',
            'hotmil.com'    => 'hotmail.com',
            'outlok.com'    => 'outlook.com',
            'outluk.com'    => 'outlook.com',
            'outlokk.com'   => 'outlook.com',
            'icld.com'      => 'icloud.com',
            'iclou.com'     => 'icloud.com'
        ];

        if (isset($typoMap[$domainPart])) {
            $suggested = $typoMap[$domainPart];
            return [
                'valid'      => false,
                'normalized' => '',
                'local'      => $localPart,
                'domain'     => $domainPart,
                'error'      => "Invalid or misspelled domain '@{$domainPart}'. Did you mean '@{$suggested}'? Please enter a valid email address."
            ];
        }

        return [
            'valid'      => true,
            'normalized' => $normalized,
            'local'      => $localPart,
            'domain'     => $domainPart,
            'error'      => null
        ];
    }
}

// Test cases
$tests = [
    'snow@gl.com'             => false, // typo
    'vicky@gmai.com'          => false, // typo
    'vicky@gil.com'           => false, // typo
    'john.snow@gmail.com'     => true,  // valid
    'user@domain.co.in'       => true,  // valid
    'plainaddress'            => false, // invalid
    '@missinglocal.com'       => false, // missing local
    'user@.com'               => false, // missing domain
    'user@domain.c'           => false, // single char tld
    'user@domain.123'         => false, // numeric tld
    '  John.Snow@Gmail.COM '  => true,  // needs trimming and normalization
];

foreach ($tests as $email => $expected) {
    $res = validate_and_normalize_email($email);
    $status = ($res['valid'] === $expected) ? 'PASS' : 'FAIL';
    echo "[{$status}] '{$email}' -> Valid: " . ($res['valid'] ? 'YES' : 'NO') . " | Normalized: '{$res['normalized']}' | Error: " . ($res['error'] ?? 'None') . "\n";
}
