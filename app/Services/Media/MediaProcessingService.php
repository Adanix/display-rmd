<?php

namespace App\Services\Media;

use App\Models\MediaAsset;
use App\Models\MediaAssetUsage;
use App\Models\Mosque;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use finfo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

class MediaProcessingService
{
    public function __construct(private readonly AuditLogService $audit) {}

    public function upload(
        Mosque $mosque,
        UploadedFile $file,
        string $title,
        string $kind,
        User $actor,
        string $cropMode = 'contain',
        bool $showInGallery = false,
    ): MediaAsset {
        $realPath = $file->getRealPath();

        if (! is_string($realPath) || ! is_file($realPath)) {
            throw new InvalidArgumentException(__('masjid.messages.upload_failed'));
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detectedMime = (string) $finfo->file($realPath);
        $sizeBytes = (int) filesize($realPath);

        $this->validateFileContract($kind, $detectedMime, $sizeBytes, $realPath);

        $disk = (string) config('masjid.media.disk', 'local');
        $ulid = Str::ulid()->toBase32();
        $baseDir = "mosques/{$mosque->id}/media/{$ulid}";
        $ext = $this->extensionForMime($detectedMime);
        $originalFilename = "original.{$ext}";
        $originalKey = "{$baseDir}/{$originalFilename}";

        $width = null;
        $height = null;
        $isRasterImage = in_array($detectedMime, ['image/jpeg', 'image/png', 'image/webp'], true);

        if ($isRasterImage) {
            $imageInfo = @getimagesize($realPath);
            if ($imageInfo === false) {
                throw new InvalidArgumentException(__('masjid.messages.upload_failed'));
            }

            $width = (int) $imageInfo[0];
            $height = (int) $imageInfo[1];
            $maxDimension = (int) config('masjid.media.max_image_dimension', 4096);
            $maxPixels = (int) config('masjid.media.max_image_pixels', 16_777_216);

            if (
                $width > $maxDimension
                || $height > $maxDimension
                || ($width * $height) > $maxPixels
                || $width < 16
                || $height < 16
            ) {
                throw new InvalidArgumentException(__('masjid.messages.upload_failed'));
            }
        }

        $writtenKeys = [];
        $storage = Storage::disk($disk);

        try {
            $storedPath = $storage->putFileAs($baseDir, $file, $originalFilename);
            if (! is_string($storedPath) || $storedPath === '') {
                throw new RuntimeException('Gagal menyimpan berkas media ke penyimpanan.');
            }
            $writtenKeys[] = $originalKey;

            $checksum = hash_file('sha256', $realPath);
            if (! is_string($checksum) || $checksum === '') {
                throw new RuntimeException('Gagal menghitung checksum media.');
            }

            if ($isRasterImage) {
                $derivatives = $this->generateImageDerivatives($realPath, $detectedMime, $disk, $baseDir);
                $tvKey = $derivatives['tv'];
                $thumbKey = $derivatives['thumb'];
                if ($tvKey !== $originalKey) {
                    $writtenKeys[] = $tvKey;
                }
                if ($thumbKey !== $originalKey && $thumbKey !== $tvKey) {
                    $writtenKeys[] = $thumbKey;
                }
                if (isset($derivatives['width'], $derivatives['height'])) {
                    $width = $derivatives['width'];
                    $height = $derivatives['height'];
                }
            } else {
                $tvKey = $originalKey;
                $thumbKey = $originalKey;
            }

            $autoApprove = $actor->hasPermission('media.approve', $mosque->id);

            $asset = MediaAsset::query()->create([
                'mosque_id' => $mosque->id,
                'title' => trim($title),
                'kind' => $kind,
                'storage_disk' => $disk,
                'object_key' => $originalKey,
                'derivative_tv_key' => $tvKey,
                'derivative_thumb_key' => $thumbKey,
                'mime_type' => $detectedMime,
                'size_bytes' => $sizeBytes,
                'width' => $width,
                'height' => $height,
                'checksum' => $checksum,
                'crop_mode' => in_array($cropMode, ['contain', 'cover', 'original'], true) ? $cropMode : 'contain',
                'status' => $autoApprove ? 'approved' : 'pending_approval',
                'show_in_gallery' => $showInGallery,
                'uploaded_by' => $actor->id,
                'approved_by' => $autoApprove ? $actor->id : null,
                'processed_at' => now()->utc(),
                'metadata' => [
                    'exif_stripped' => $isRasterImage && extension_loaded('gd'),
                    'original_name' => Str::limit($file->getClientOriginalName(), 120, ''),
                ],
            ]);
        } catch (Throwable $e) {
            if ($writtenKeys !== []) {
                try {
                    $storage->delete($writtenKeys);
                } catch (Throwable) {
                    // Best-effort cleanup of orphaned files
                }
            }

            throw $e;
        }

        $this->audit->record(
            action: 'media.uploaded',
            mosqueId: $mosque->id,
            actorUser: $actor,
            target: $asset,
            after: [
                'title' => $asset->title,
                'kind' => $asset->kind,
                'mime_type' => $asset->mime_type,
                'size_bytes' => $asset->size_bytes,
                'status' => $asset->status,
            ],
        );

        return $asset;
    }

    public function syncUsage(?string $mediaAssetId, string $usableType, string $usableId, string $fieldName = 'poster'): void
    {
        MediaAssetUsage::query()
            ->where('usable_type', $usableType)
            ->where('usable_id', $usableId)
            ->where('field_name', $fieldName)
            ->delete();

        if ($mediaAssetId !== null && $mediaAssetId !== '') {
            MediaAssetUsage::query()->firstOrCreate([
                'media_asset_id' => $mediaAssetId,
                'usable_type' => $usableType,
                'usable_id' => $usableId,
                'field_name' => $fieldName,
            ]);
        }
    }

    public function deleteIfUnused(MediaAsset $asset, User $actor): void
    {
        if ($asset->usages()->exists()) {
            throw new ConflictHttpException('Media sedang digunakan oleh konten atau pengaturan aktif. Ganti atau tarik publikasi terlebih dahulu sebelum menghapus.');
        }

        $keysToDelete = array_values(array_unique(array_filter([
            $asset->object_key,
            $asset->derivative_tv_key,
            $asset->derivative_thumb_key,
        ])));
        $disk = $asset->storage_disk;

        $asset->delete();

        if ($keysToDelete !== []) {
            try {
                Storage::disk($disk)->delete($keysToDelete);
            } catch (Throwable) {
                // Physical file removal is best-effort after soft-delete
            }
        }

        $this->audit->record(
            action: 'media.deleted',
            mosqueId: $asset->mosque_id,
            actorUser: $actor,
            target: $asset,
            before: ['title' => $asset->title, 'kind' => $asset->kind],
        );
    }

    public function signedTvUrl(MediaAsset $asset, string $variant = 'tv'): string
    {
        $ttlMinutes = max(120, (int) config('masjid.media.signed_url_ttl_minutes', 120));
        $bucketSeconds = 3600;
        $bucketStart = (int) (floor(now()->timestamp / $bucketSeconds) * $bucketSeconds);
        $expiresAt = now()->setTimestamp($bucketStart + (($ttlMinutes + 60) * 60));

        return URL::temporarySignedRoute(
            'display.media.show',
            $expiresAt,
            ['media' => $asset->id, 'variant' => $variant]
        );
    }

    private function validateFileContract(string $kind, string $mime, int $sizeBytes, string $path): void
    {
        if ($kind === 'video') {
            $allowed = config('masjid.media.allowed_video_mimes', ['video/mp4']);
            $maxBytes = (int) config('masjid.media.max_video_bytes', 100 * 1024 * 1024);

            if (! in_array($mime, $allowed, true) || $sizeBytes > $maxBytes || $sizeBytes === 0) {
                throw new InvalidArgumentException(__('masjid.messages.upload_failed'));
            }

            $header = (string) file_get_contents($path, false, null, 0, 16);
            if (! str_contains($header, 'ftyp')) {
                throw new InvalidArgumentException(__('masjid.messages.upload_failed'));
            }

            return;
        }

        $allowed = $kind === 'logo'
            ? config('masjid.media.allowed_logo_mimes', ['image/png', 'image/webp'])
            : config('masjid.media.allowed_image_mimes', ['image/jpeg', 'image/png', 'image/webp']);
        $maxBytes = (int) config('masjid.media.max_image_bytes', 10 * 1024 * 1024);

        if (! in_array($mime, $allowed, true) || $sizeBytes > $maxBytes || $sizeBytes === 0) {
            throw new InvalidArgumentException(__('masjid.messages.upload_failed'));
        }
    }

    /**
     * @return array{tv: string, thumb: string, width?: int, height?: int}
     */
    private function generateImageDerivatives(string $path, string $mime, string $disk, string $baseDir): array
    {
        if (! extension_loaded('gd')) {
            $ext = $this->extensionForMime($mime);

            return [
                'tv' => "{$baseDir}/original.{$ext}",
                'thumb' => "{$baseDir}/original.{$ext}",
            ];
        }

        $source = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            default => false,
        };

        if ($source === false) {
            throw new InvalidArgumentException(__('masjid.messages.upload_failed'));
        }

        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $source = $this->normalizeJpegOrientation($source, $path);
        }

        $srcW = imagesx($source);
        $srcH = imagesy($source);
        $isPortrait = $srcH > $srcW;

        $tvMaxW = $isPortrait ? 1440 : 1920;
        $tvMaxH = $isPortrait ? 1920 : 1080;
        $thumbMaxW = 480;
        $thumbMaxH = $isPortrait ? 640 : 360;
        $preserveAlpha = in_array($mime, ['image/png', 'image/webp'], true);

        $tvKey = $this->saveResizedDerivative($source, $srcW, $srcH, $tvMaxW, $tvMaxH, $disk, "{$baseDir}/tv", $preserveAlpha);
        $thumbKey = $this->saveResizedDerivative($source, $srcW, $srcH, $thumbMaxW, $thumbMaxH, $disk, "{$baseDir}/thumb", $preserveAlpha);

        return ['tv' => $tvKey, 'thumb' => $thumbKey, 'width' => $srcW, 'height' => $srcH];
    }

    private function normalizeJpegOrientation(\GdImage $image, string $path): \GdImage
    {
        try {
            $exif = @exif_read_data($path);
            $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

            return match ($orientation) {
                3 => imagerotate($image, 180, 0) ?: $image,
                6 => imagerotate($image, -90, 0) ?: $image,
                8 => imagerotate($image, 90, 0) ?: $image,
                default => $image,
            };
        } catch (Throwable) {
            return $image;
        }
    }

    private function saveResizedDerivative(
        \GdImage $source,
        int $srcW,
        int $srcH,
        int $maxW,
        int $maxH,
        string $disk,
        string $keyPrefix,
        bool $preserveAlpha,
    ): string {
        $ratio = min(1.0, $maxW / max(1, $srcW), $maxH / max(1, $srcH));
        $dstW = max(1, (int) round($srcW * $ratio));
        $dstH = max(1, (int) round($srcH * $ratio));

        $canvas = imagecreatetruecolor($dstW, $dstH);
        if ($canvas === false) {
            throw new RuntimeException('Gagal mengalokasikan kanvas gambar.');
        }

        if ($preserveAlpha) {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
            imagefilledrectangle($canvas, 0, 0, $dstW, $dstH, $transparent);
        }

        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);

        ob_start();
        try {
            if (function_exists('imagewebp')) {
                imagewebp($canvas, null, 85);
                $ext = 'webp';
            } elseif ($preserveAlpha) {
                imagepng($canvas, null, 6);
                $ext = 'png';
            } else {
                imagejpeg($canvas, null, 85);
                $ext = 'jpg';
            }
            $binary = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }

        $key = "{$keyPrefix}.{$ext}";
        if (! Storage::disk($disk)->put($key, $binary)) {
            throw new RuntimeException('Gagal menyimpan berkas turunan media.');
        }

        return $key;
    }

    private function extensionForMime(string $mime): string
    {
        return match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'video/mp4' => 'mp4',
            default => 'bin',
        };
    }
}
