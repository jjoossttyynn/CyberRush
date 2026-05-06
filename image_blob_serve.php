<?php
// En-tete: logique commune pour servir des images BLOB (alignée sur legend_image.php).

/**
 * @param array<string,mixed> $row
 * @return array<string,mixed>
 */
function cyberrush_assoc_lc(array $row): array
{
    $out = [];
    foreach ($row as $k => $v) {
        $out[strtolower((string)$k)] = $v;
    }
    return $out;
}

function cyberrush_is_image_magic(string $blob): bool
{
    if (strlen($blob) < 3) {
        return false;
    }
    if (strncmp($blob, "\xFF\xD8\xFF", 3) === 0) {
        return true;
    }
    if (strlen($blob) >= 8 && strncmp($blob, "\x89PNG\x0D\x0A\x1A\x0A", 8) === 0) {
        return true;
    }
    if (strncmp($blob, 'GIF87a', 6) === 0 || strncmp($blob, 'GIF89a', 6) === 0) {
        return true;
    }
    return strlen($blob) > 12 && strncmp($blob, 'RIFF', 4) === 0 && substr($blob, 8, 4) === 'WEBP';
}

function cyberrush_detect_image_mime_from_blob(string $blob): string
{
    if (strncmp($blob, "\xFF\xD8\xFF", 3) === 0) {
        return 'image/jpeg';
    }
    if (strncmp($blob, "\x89PNG\x0D\x0A\x1A\x0A", 8) === 0) {
        return 'image/png';
    }
    if (strncmp($blob, 'GIF87a', 6) === 0 || strncmp($blob, 'GIF89a', 6) === 0) {
        return 'image/gif';
    }
    if (strncmp($blob, 'RIFF', 4) === 0 && strlen($blob) > 12 && substr($blob, 8, 4) === 'WEBP') {
        return 'image/webp';
    }
    return 'application/octet-stream';
}

/**
 * @param resource|string|null $raw
 */
function cyberrush_blob_raw_to_string($raw): ?string
{
    if ($raw === null) {
        return null;
    }
    if (is_resource($raw)) {
        $raw = stream_get_contents($raw);
    }
    if (!is_string($raw) || $raw === '') {
        return null;
    }
    if (cyberrush_is_image_magic($raw)) {
        return $raw;
    }
    $trim = preg_replace('/\s+/', '', $raw);
    if ($trim === '' || strlen($trim) < 32) {
        return $raw;
    }
    $bin = @base64_decode($trim, true);
    if (is_string($bin) && $bin !== '' && cyberrush_is_image_magic($bin)) {
        return $bin;
    }
    return $raw;
}

function cyberrush_final_mime_for_blob(string $blob, string $mimeFromDb): string
{
    $mime = trim($mimeFromDb);
    if ($mime === '' || strtolower($mime) === 'none') {
        $detected = cyberrush_detect_image_mime_from_blob($blob);
        if (function_exists('finfo_buffer')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $finfoDetected = (string)finfo_buffer($finfo, $blob);
                finfo_close($finfo);
                if (strpos($finfoDetected, 'image/') === 0) {
                    $detected = $finfoDetected;
                }
            }
        }
        return (strpos($detected, 'image/') === 0) ? $detected : 'image/jpeg';
    }
    return $mime;
}

/**
 * Envoie le BLOB avec les mêmes en-têtes que l’historique legend_image.php (no-store + Content-Length).
 *
 * @param resource|string|null $rawBlob
 */
function cyberrush_send_image_blob_legend_headers($rawBlob, string $mimeFromDb): bool
{
    $blob = cyberrush_blob_raw_to_string($rawBlob);
    if ($blob === null || $blob === '') {
        return false;
    }
    $mime = cyberrush_final_mime_for_blob($blob, $mimeFromDb);
    header('Content-Type: ' . $mime);
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
    header('Content-Length: ' . (string)strlen($blob));
    echo $blob;
    return true;
}
