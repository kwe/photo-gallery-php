<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreGalleryRequest;
use App\Http\Requests\UpdateGalleryRequest;
use App\Models\Gallery;
use App\Models\Photo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class GalleryController extends Controller
{
    private const int PHOTOS_PER_PAGE = 48;

    private const int MAX_PHOTO_UPDATES = 200;

    public function index(Request $request): Response
    {
        return Inertia::render('Galleries/Index', [
            'galleries' => $request->user()->galleries()
                ->with(['coverPhoto', 'photos' => fn ($photos) => $photos->newestFirst()->limit(1)])
                ->withCount('photos')
                ->latest()
                ->latest('id')
                ->get(),
        ]);
    }

    public function store(StoreGalleryRequest $request): RedirectResponse
    {
        $gallery = $request->user()->galleries()->create($request->validated());

        Inertia::flash('toast', 'Gallery created.');

        return to_route('galleries.show', $gallery);
    }

    public function show(Request $request, Gallery $gallery): Response
    {
        Gate::authorize('view', $gallery);

        return Inertia::render('Galleries/Show', [
            'gallery' => $gallery,
            'photo_count' => fn () => $gallery->photos()->count(),
            'photos' => Inertia::scroll(
                fn () => $gallery->photos()->newestFirst()->cursorPaginate(self::PHOTOS_PER_PAGE),
            ),
            'photo_updates' => Inertia::optional(fn () => $this->photoUpdates($request, $gallery)),
        ]);
    }

    public function update(UpdateGalleryRequest $request, Gallery $gallery): RedirectResponse
    {
        $gallery->update($request->validated());

        return back();
    }

    public function destroy(Gallery $gallery): RedirectResponse
    {
        Gate::authorize('delete', $gallery);

        $gallery->delete();

        Storage::deleteDirectory($gallery->directory());

        Inertia::flash('toast', 'Gallery deleted.');

        return to_route('galleries.index');
    }

    /**
     * Get the photos uploaded after the newest one the page has, plus the ones it asks about by ID.
     *
     * @return Collection<int, Photo>
     */
    private function photoUpdates(Request $request, Gallery $gallery): Collection
    {
        $ids = $request->string('ids')
            ->explode(',')
            ->map(fn (string $id) => filter_var($id, FILTER_VALIDATE_INT))
            ->filter()
            ->take(self::MAX_PHOTO_UPDATES);

        return $gallery->photos()
            ->where(fn (Builder $photos) => $photos
                ->where('id', '>', $request->integer('after'))
                ->orWhereIn('id', $ids))
            ->newestFirst()
            ->limit(self::MAX_PHOTO_UPDATES)
            ->get();
    }
}
