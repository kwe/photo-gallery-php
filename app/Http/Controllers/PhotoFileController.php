<?php

namespace App\Http\Controllers;

use App\Models\Gallery;
use App\Models\Photo;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PhotoFileController extends Controller
{
    public function __invoke(Gallery $gallery, Photo $photo): StreamedResponse
    {
        Gate::authorize('view', $gallery);

        return Storage::response($photo->path);
    }
}
