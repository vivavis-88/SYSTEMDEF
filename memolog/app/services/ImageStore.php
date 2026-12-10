<?php

declare(strict_types=1);

/**
 * Stores store / product photos inside PostgreSQL (media_assets) so they survive redeploys on
 * platforms with an ephemeral disk. Uploads are validated, downscaled and re-encoded as JPEG.
 */
class ImageStore
{
    public const MAX_UPLOAD_BYTES = 6 * 1024 * 1024;
    public const MAX_EDGE_PX = 900;
    private const MEDIA_URL_PREFIX = 'index.php?page=media&id=';
    private const ALLOWED_MIME = ['image/jpeg', 'image/png', 'image/webp'];

    public static function urlFor(int $assetId): string
    {
        return self::MEDIA_URL_PREFIX . $assetId;
    }

    /** Returns the asset id when the URL points at one of our stored photos, otherwise null. */
    public static function assetIdFromUrl(?string $url): ?int
    {
        if ($url !== null && preg_match('/^index\.php\?page=media&id=(\d+)$/', $url, $m)) {
            return (int) $m[1];
        }
        return null;
    }

    /** Accepts only http(s) links or our own media URLs. Returns null for anything else. */
    public static function sanitizeUrl(?string $raw): ?string
    {
        $url = trim((string) $raw);
        if ($url === '' || mb_strlen($url) > 800) {
            return null;
        }
        if (self::assetIdFromUrl($url) !== null) {
            return $url;
        }
        return preg_match('#^https?://[^\s<>"\']+$#i', $url) === 1 ? $url : null;
    }

    /**
     * Handles an <input type="file" name="$field"> upload.
     * @return string|null the new image URL, or null when no file was sent
     * @throws RuntimeException with a user-friendly message when the file is rejected
     */
    public static function saveUpload(string $field, int $actorUserId): ?string
    {
        $file = $_FILES[$field] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if (($file['error'] ?? 0) !== UPLOAD_ERR_OK) {
            throw new RuntimeException(
                in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                    ? 'That photo is too large. Please choose one under 6 MB.'
                    : 'The photo upload failed. Please try again.'
            );
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if (!is_uploaded_file($tmp)) {
            throw new RuntimeException('The photo upload failed. Please try again.');
        }
        if ((int) ($file['size'] ?? 0) > self::MAX_UPLOAD_BYTES) {
            throw new RuntimeException('That photo is too large. Please choose one under 6 MB.');
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: '';
        if (!in_array($mime, self::ALLOWED_MIME, true)) {
            throw new RuntimeException('Photos must be JPG, PNG or WebP images.');
        }
        $info = @getimagesize($tmp);
        if ($info === false || $info[0] < 16 || $info[1] < 16 || $info[0] * $info[1] > 40_000_000) {
            throw new RuntimeException('That image could not be read. Try a different photo.');
        }

        [$bytes, $outMime] = self::normalize($tmp, $mime, (int) $info[0], (int) $info[1]);

        $assetId = (new MediaAsset())->create($outMime, $bytes, $actorUserId);

        return self::urlFor($assetId);
    }

    /** Removes a stored photo when nothing references it any more. External URLs are ignored. */
    public static function deleteIfUnused(?string $url): void
    {
        $id = self::assetIdFromUrl($url);
        if ($id === null) {
            return;
        }
        $assets = new MediaAsset();
        if (!$assets->isReferenced((string) $url)) {
            $assets->remove($id);
        }
    }

    public static function fetch(int $assetId): ?array
    {
        return (new MediaAsset())->fetchData($assetId);
    }

    /** @return array{0:string,1:string} [bytes, mime] */
    private static function normalize(string $path, string $mime, int $w, int $h): array
    {
        if (!function_exists('imagecreatetruecolor')) {
            // No GD: keep the original (already validated, size-limited) file.
            return [(string) file_get_contents($path), $mime];
        }
        $src = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            default => false,
        };
        if (!$src) {
            return [(string) file_get_contents($path), $mime];
        }

        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data($path);
            $rot = match ((int) ($exif['Orientation'] ?? 1)) { 3 => 180, 6 => -90, 8 => 90, default => 0 };
            if ($rot !== 0) {
                $rotated = imagerotate($src, $rot, 0);
                if ($rotated) {
                    $src = $rotated;
                    $w = imagesx($src);
                    $h = imagesy($src);
                }
            }
        }

        $scale = min(1.0, self::MAX_EDGE_PX / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255)); // flatten transparency
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

        ob_start();
        imagejpeg($dst, null, 84);
        $out = (string) ob_get_clean();
        return [$out, 'image/jpeg'];
    }
}
