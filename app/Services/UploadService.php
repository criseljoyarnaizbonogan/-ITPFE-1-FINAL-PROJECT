<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\HttpException;

/** Validates and stores product images (MIME sniffing + size limit + random file name). */
final class UploadService
{
    private const MAX_BYTES = 3 * 1024 * 1024;
    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public static function productImage(?array $file): ?string
    {
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw HttpException::validation(['image' => 'Image upload failed (code ' . (int) $file['error'] . ')']);
        }
        if ($file['size'] > self::MAX_BYTES) {
            throw HttpException::validation(['image' => 'Image must be 3 MB or smaller']);
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!isset(self::TYPES[$mime]) || @getimagesize($file['tmp_name']) === false) {
            throw HttpException::validation(['image' => 'Image must be a JPG, PNG or WebP file']);
        }
        $name = bin2hex(random_bytes(12)) . '.' . self::TYPES[$mime];
        $dir = BASE_PATH . '/public/uploads/products';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $target = "$dir/$name";
        $moved = is_uploaded_file($file['tmp_name']) ? move_uploaded_file($file['tmp_name'], $target) : rename($file['tmp_name'], $target);
        if (!$moved) {
            throw new HttpException(500, 'Could not save the uploaded image');
        }
        return 'uploads/products/' . $name;
    }
}
