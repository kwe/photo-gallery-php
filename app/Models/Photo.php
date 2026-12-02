<?php

namespace App\Models;

use Database\Factories\PhotoFactory;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

// The browser caches thumbnails by updated_at, so it needs to change even within the same second...
#[Fillable(['path', 'thumbnail_path', 'original_name', 'caption', 'width', 'height', 'size', 'thumbnail_failed'])]
#[Hidden(['path', 'thumbnail_path'])]
#[DateFormat('Y-m-d H:i:s.u')]
class Photo extends Model
{
    /** @use HasFactory<PhotoFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'thumbnail_failed' => 'boolean',
        ];
    }

    /**
     * Keep the microseconds when a date becomes a string, or pagination cursors skip photos from the same second.
     */
    protected function asDateTime($value): Carbon
    {
        return parent::asDateTime($value)->settings(['toStringFormat' => $this->getDateFormat()]);
    }

    /**
     * @return BelongsTo<Gallery, $this>
     */
    public function gallery(): BelongsTo
    {
        return $this->belongsTo(Gallery::class);
    }

    /**
     * @param  Builder<Photo>  $query
     */
    #[Scope]
    protected function newestFirst(Builder $query): void
    {
        $query->latest()->latest('id');
    }

    public function thumbnailDestination(): string
    {
        return "galleries/{$this->gallery_id}/thumbnails/{$this->id}.jpg";
    }
}
