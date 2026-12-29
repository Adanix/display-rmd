<?php

namespace App\Http\Controllers\Tv;

use App\Http\Controllers\Controller;
use App\Models\MediaAsset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TvMediaController extends Controller
{
    public function show(Request $request, MediaAsset $media, string $variant = 'tv'): StreamedResponse
    {
        // Never allow public/TV access to private finance receipts
        if ($media->kind === 'receipt') {
            $user = $request->user();
            if ($user === null || ! $user->hasPermission('finance.manage', $media->mosque_id)) {
                abort(403);
            }
        } elseif (! $request->hasValidSignature()) {
            $user = $request->user();
            if ($user === null || ! $user->is_active || ! $user->mosques()->where('mosques.id', $media->mosque_id)->exists()) {
                abort(403);
            }
        }

        return $this->streamMedia($media, $variant, allowOriginal: $request->user() !== null);
    }

    public function showSigned(Request $request, MediaAsset $media, string $variant = 'tv'): StreamedResponse
    {
        if ($media->kind === 'receipt' || ! $request->hasValidSignature()) {
            abort(403);
        }

        return $this->streamMedia($media, $variant, allowOriginal: false);
    }

    private function streamMedia(MediaAsset $media, string $variant, bool $allowOriginal): StreamedResponse
    {
        $key = match ($variant) {
            'thumb' => $media->derivative_thumb_key ?: $media->derivative_tv_key ?: $media->object_key,
            'original' => $allowOriginal ? $media->object_key : ($media->derivative_tv_key ?: $media->object_key),
            default => $media->derivative_tv_key ?: $media->object_key,
        };

        $disk = Storage::disk($media->storage_disk);

        if (! $disk->exists($key)) {
            abort(404);
        }

        $mime = match (pathinfo($key, PATHINFO_EXTENSION)) {
            'webp' => 'image/webp',
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'svg' => 'image/svg+xml',
            'mp4' => 'video/mp4',
            default => $media->mime_type,
        };

        $headers = [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if ($mime === 'image/svg+xml') {
            $headers['Content-Security-Policy'] = "default-src 'none'; sandbox";
            $headers['Content-Disposition'] = 'attachment; filename="'.basename($key).'"';
        }

        return $disk->response($key, basename($key), $headers);
    }
}
