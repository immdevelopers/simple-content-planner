<?php

namespace App\Services;

use App\Models\ContentImage;
use App\Models\ContentPlan;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\Log;
use Throwable;

class ContentPlanPdfService
{
    public function __construct(private readonly MediaStorageService $mediaStorage) {}

    public function render(ContentPlan $contentPlan): string
    {
        $contentPlan->loadMissing('brand.contentTypes', 'images');

        $options = new Options;
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml(view('contents.pdf', [
            'contentPlan' => $contentPlan,
            'logoDataUri' => $this->localImageDataUri(public_path('images/imm-logo-on-light.png')),
            'brandLogoDataUri' => $this->brandLogoDataUri($contentPlan),
            'pdfImages' => $contentPlan->images
                ->map(fn (ContentImage $image): array => [
                    'name' => $image->original_name,
                    'src' => $this->storedImageDataUri($image->file_path, $image->mime_type),
                ])
                ->values(),
        ])->render());
        $dompdf->setPaper('a4', 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }

    private function brandLogoDataUri(ContentPlan $contentPlan): ?string
    {
        if (! $contentPlan->brand->logo_path) {
            return null;
        }

        return $this->storedImageDataUri($contentPlan->brand->logo_path);
    }

    private function storedImageDataUri(string $objectKey, ?string $mimeType = null): ?string
    {
        try {
            $stream = $this->mediaStorage->readStream($objectKey);
            if (! is_resource($stream)) {
                return null;
            }

            try {
                $contents = stream_get_contents($stream, 8 * 1024 * 1024 + 1);
            } finally {
                fclose($stream);
            }

            if ($contents === false || $contents === '' || strlen($contents) > 8 * 1024 * 1024) {
                return null;
            }

            $mimeType ??= $this->mimeTypeFromPath($objectKey);
            if ($mimeType === 'image/svg+xml') {
                return $this->dataUri($contents, $mimeType);
            }
            $info = @getimagesizefromstring($contents);
            if (! $info || $info[0] * $info[1] > 18000000) {
                return null;
            }
            $source = @imagecreatefromstring($contents);
            if (! $source) {
                return null;
            }
            $ratio = min(1, 1050 / max($info[0], $info[1]));
            $width = max(1, (int) round($info[0] * $ratio));
            $height = max(1, (int) round($info[1] * $ratio));
            $target = imagecreatetruecolor($width, $height);
            imagealphablending($target, false);
            imagesavealpha($target, true);
            imagecopyresampled($target, $source, 0, 0, 0, 0, $width, $height, $info[0], $info[1]);
            $jpeg = $info['mime'] === 'image/jpeg';
            ob_start();
            try {
                $encoded = $jpeg ? imagejpeg($target, null, 83) : imagepng($target, null, 6);

                return $encoded ? $this->dataUri(ob_get_contents(), $jpeg ? 'image/jpeg' : 'image/png') : null;
            } finally {
                ob_end_clean();
            }
        } catch (Throwable $exception) {
            Log::warning('Media could not be embedded in content plan PDF.', [
                'object_key' => $objectKey,
                'exception' => $exception::class,
            ]);

            return null;
        }
    }

    private function localImageDataUri(string $path): ?string
    {
        if (! is_file($path)) {
            return null;
        }

        $contents = file_get_contents($path);

        return $contents === false ? null : $this->dataUri($contents, $this->mimeTypeFromPath($path));
    }

    private function dataUri(string $contents, string $mimeType): string
    {
        return 'data:'.$mimeType.';base64,'.base64_encode($contents);
    }

    private function mimeTypeFromPath(string $path): string
    {
        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            default => 'image/png',
        };
    }
}
