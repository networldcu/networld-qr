<?php
declare(strict_types=1);
namespace App\Services;

use DomainException;

final class InlineLogo
{
    public static function read(array $upload): ?string
    {
        $error = $upload['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_NO_FILE) return null;
        $path = $upload['tmp_name'] ?? '';
        if ($error !== UPLOAD_ERR_OK || !is_string($path) || !is_uploaded_file($path)) {
            throw new DomainException('No se pudo cargar el logotipo.');
        }
        $bytes = file_get_contents($path, false, null, 0, 204801);
        if ($bytes === false || strlen($bytes) > 204800) {
            throw new DomainException('El logotipo debe pesar como máximo 200 KB.');
        }
        $image = @getimagesizefromstring($bytes);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if (!$image || !in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true) || $image['mime'] !== $mime ||
            min($image[0], $image[1]) < 1 || max($image[0], $image[1]) > 2048) {
            throw new DomainException('Usa un logotipo PNG, JPG o WebP válido de hasta 2048 × 2048 píxeles.');
        }
        return 'data:' . $mime . ';base64,' . base64_encode($bytes);
    }
}
