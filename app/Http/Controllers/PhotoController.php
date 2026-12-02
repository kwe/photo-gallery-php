<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePhotoRequest;
use App\Http\Requests\UpdatePhotoRequest;
use App\Jobs\GeneratePhotoThumbnail;
use App\Models\Gallery;
use App\Models\Photo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class PhotoController extends Controller
{
    public function store(StorePhotoRequest $request, Gallery $gallery): RedirectResponse
    {
        $upload = $request->file('photo');

        $photo = $gallery->photos()->create([
            'path' => $upload->store($gallery->directory()),
            'original_name' => mb_substr($upload->getClientOriginalName(), 0, 255),
            'size' => $upload->getSize(),
        ]);

        GeneratePhotoThumbnail::dispatch($photo);

        return back();
    }

    public function update(UpdatePhotoRequest $request, Gallery $gallery, Photo $photo): RedirectResponse
    {
        $photo->update($request->validated());

        return back();
    }

    public function destroy(Gallery $gallery, Photo $photo): RedirectResponse
    {
        Gate::authorize('update', $gallery);

        $photo->delete();

        Storage::delete(array_filter([$photo->path, $photo->thumbnail_path]));

        return back();
    }
}
