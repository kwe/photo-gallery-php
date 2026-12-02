<?php

namespace App\Http\Controllers;

use App\Models\Gallery;
use App\Models\Photo;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PhotoThumbnailController extends Controller
{
    public function __invoke(Gallery $gallery, Photo $photo): StreamedResponse
    {
        Gate::authorize('view', $gallery);

        return Storage::response($photo->thumbnail_path ?? $photo->path);
    }
}
