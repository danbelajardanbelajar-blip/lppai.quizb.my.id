<?php
require_once __DIR__ . '/../includes/auth.php';

$redirectParam = $_GET['redirect'] ?? '';
$safeRedirect = '';
if (is_string($redirectParam) && $redirectParam !== '') {
    $parsed = parse_url($redirectParam);
    if (!isset($parsed['host']) && !isset($parsed['scheme']) && substr($redirectParam, 0, 2) !== '//') {
        $safeRedirect = ltrim($redirectParam, '/');
    }
}

logoutUser($safeRedirect);

