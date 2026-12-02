<?php

namespace App\Jobs;

use App\Models\Photo;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Image\ImageException;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\Storage;

#[Tries(3)]
class GeneratePhotoThumbnail implements ShouldQueue
{
    use Queueable;

    private const int SIZE = 800;

    private const int QUALITY = 82;

    // A small file can claim enormous dimensions, and decoding it would exhaust the worker's memory...
    private const int MAX_PIXELS = 128 * 1024 * 1024;

    public function __construct(public Photo $photo)
    {
        //
    }

    public function handle(): void
    {
        $original = Storage::image($this->photo->path);

        [$width, $height] = $original->dimensions();

        if ($width * $height > self::MAX_PIXELS) {
            throw new ImageException("The image is too large to decode: {$width} × {$height} pixels.");
        }

        $thumbnail = $original->orient()->scale(self::SIZE, self::SIZE)->toJpeg()->quality(self::QUALITY);

        Storage::put($this->photo->thumbnailDestination(), $thumbnail->toBytes());

        // Orienting a sideways photo swaps its sides...
        if (($width <=> $height) * ($thumbnail->width() <=> $thumbnail->height()) < 0) {
            [$width, $height] = [$height, $width];
        }

        $this->photo->update([
            'thumbnail_path' => $this->photo->thumbnailDestination(),
            'width' => $width,
            'height' => $height,
            'thumbnail_failed' => false,
        ]);
    }

    public function failed(): void
    {
        $this->photo->update(['thumbnail_failed' => true]);
    }
}
