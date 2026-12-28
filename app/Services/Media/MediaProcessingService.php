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
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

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

        $rawBytes = (string) file_get_contents($realPath);

        if ($detectedMime === 'image/svg+xml') {
            $rawBytes = $this->sanitizeSvg($rawBytes);
        }

        $ext = $this->extensionForMime($detectedMime);
        $originalKey = "{$baseDir}/original.{$ext}";
        Storage::disk($disk)->put($originalKey, $rawBytes);

        $width = null;
        $height = null;
        $tvKey = null;
        $thumbKey = null;

        if (in_array($detectedMime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            $imageInfo = @getimagesize($realPath);
            if ($imageInfo === false) {
                Storage::disk($disk)->delete($originalKey);
                throw new InvalidArgumentException(__('masjid.messages.upload_failed'));
            }
            $width = (int) $imageInfo[0];
            $height = (int) $imageInfo[1];

            if ($width > 8000 || $height > 8000 || $width < 16 || $height < 16) {
                Storage::disk($disk)->delete($originalKey);
                throw new InvalidArgumentException(__('masjid.messages.upload_failed'));
            }

            $derivatives = $this->generateImageDerivatives($realPath, $detectedMime, $disk, $baseDir);
            $tvKey = $derivatives['tv'];
            $thumbKey = $derivatives['thumb'];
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
            'size_bytes' => strlen($rawBytes),
            'width' => $width,
            'height' => $height,
            'checksum' => hash('sha256', $rawBytes),
            'crop_mode' => in_array($cropMode, ['contain', 'cover', 'original'], true) ? $cropMode : 'contain',
            'status' => $autoApprove ? 'approved' : 'pending_approval',
            'show_in_gallery' => $showInGallery,
            'uploaded_by' => $actor->id,
            'approved_by' => $autoApprove ? $actor->id : null,
            'processed_at' => now()->utc(),
            'metadata' => [
                'exif_stripped' => in_array($detectedMime, ['image/jpeg', 'image/png', 'image/webp'], true),
                'original_name' => Str::limit($file->getClientOriginalName(), 120, ''),
            ],
        ]);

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

        $asset->delete();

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
        $ttl = (int) config('masjid.media.signed_url_ttl_minutes', 120);

        return URL::temporarySignedRoute(
            'display.media.show',
            now()->addMinutes($ttl),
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
            ? config('masjid.media.allowed_logo_mimes', ['image/png', 'image/webp', 'image/svg+xml'])
            : config('masjid.media.allowed_image_mimes', ['image/jpeg', 'image/png', 'image/webp']);
        $maxBytes = (int) config('masjid.media.max_image_bytes', 10 * 1024 * 1024);

        if (! in_array($mime, $allowed, true) || $sizeBytes > $maxBytes || $sizeBytes === 0) {
            throw new InvalidArgumentException(__('masjid.messages.upload_failed'));
        }
    }

    private function sanitizeSvg(string $svg): string
    {
        if (preg_match('/<script\b|javascript:|foreignObject|on[a-z]+\s*=/i', $svg) === 1) {
            throw new InvalidArgumentException('Berkas SVG mengandung skrip atau atribut tidak aman.');
        }

        if (! str_contains(strtolower($svg), '<svg')) {
            throw new InvalidArgumentException(__('masjid.messages.upload_failed'));
        }

        return $svg;
    }

    /**
     * @return array{tv: string, thumb: string}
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

        $srcW = imagesx($source);
        $srcH = imagesy($source);
        $isPortrait = $srcH > $srcW;

        $tvMaxW = $isPortrait ? 1440 : 1920;
        $tvMaxH = $isPortrait ? 1920 : 1080;
        $thumbMaxW = 480;
        $thumbMaxH = $isPortrait ? 640 : 360;

        $tvKey = $this->saveResizedDerivative($source, $srcW, $srcH, $tvMaxW, $tvMaxH, $disk, "{$baseDir}/tv", $mime === 'image/png');
        $thumbKey = $this->saveResizedDerivative($source, $srcW, $srcH, $thumbMaxW, $thumbMaxH, $disk, "{$baseDir}/thumb", $mime === 'image/png');

        imagedestroy($source);

        return ['tv' => $tvKey, 'thumb' => $thumbKey];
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

        if ($preserveAlpha) {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
            imagefilledrectangle($canvas, 0, 0, $dstW, $dstH, $transparent);
        }

        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);

        ob_start();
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
        $binary = (string) ob_get_clean();
        imagedestroy($canvas);

        $key = "{$keyPrefix}.{$ext}";
        Storage::disk($disk)->put($key, $binary);

        return $key;
    }

    private function extensionForMime(string $mime): string
    {
        return match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/svg+xml' => 'svg',
            'video/mp4' => 'mp4',
            default => 'bin',
        };
    }
}
