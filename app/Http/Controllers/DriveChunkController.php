<?php

namespace App\Http\Controllers;

use App\Http\Requests\DriveChunkRequest;
use App\Http\Requests\DriveRequest;
use App\Models\DrivePackage;
use App\Services\DriveChunkUploadService;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class DriveChunkController extends Controller
{
    public function __invoke(DriveChunkRequest $request, DrivePackage $drivePackage, string $uploadId, DriveChunkUploadService $uploads)
    {
        try {
            $result = $uploads->accept($drivePackage, $request->user(), $uploadId, $request->validated(), $request->file('chunk'));

            return response()->json([...$result, 'message' => $result['complete'] ? 'File tersimpan.' : 'Bagian file tersimpan.'], $result['complete'] ? 201 : 200);
        } catch (ValidationException|HttpExceptionInterface|\Illuminate\Auth\Access\AuthorizationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'Upload belum selesai. Bagian yang sudah diterima tetap tersimpan; coba Upload kembali.'], 503);
        }
    }

    public function destroy(DriveRequest $request, DrivePackage $drivePackage, string $uploadId, DriveChunkUploadService $uploads)
    {
        $uploads->cancel($drivePackage, $request->user(), $uploadId);

        return response()->noContent();
    }
}
