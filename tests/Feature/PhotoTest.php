<?php

namespace Tests\Feature;

use App\Jobs\GeneratePhotoThumbnail;
use App\Models\Gallery;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PhotoTest extends TestCase
{
    use RefreshDatabase;

    public function test_owners_can_upload_a_photo(): void
    {
        $disk = Storage::fake();
        Queue::fake();
        $gallery = Gallery::factory()->create();

        $this->actingAs($gallery->user)
            ->from("/galleries/{$gallery->id}")
            ->post("/galleries/{$gallery->id}/photos", ['photo' => UploadedFile::fake()->image('sunset.png', 640, 480)])
            ->assertRedirect("/galleries/{$gallery->id}");

        $photo = $gallery->photos()->sole();
        $this->assertSame('sunset.png', $photo->original_name);
        $this->assertMatchesRegularExpression("#^galleries/{$gallery->id}/\w+\.png$#", $photo->path);
        $disk->assertExists($photo->path);
        Queue::assertPushed(fn (GeneratePhotoThumbnail $job) => $job->photo->is($photo));
    }

    public function test_uploaded_photos_get_a_thumbnail(): void
    {
        $disk = Storage::fake();
        $gallery = Gallery::factory()->create();

        $this->actingAs($gallery->user)
            ->post("/galleries/{$gallery->id}/photos", ['photo' => UploadedFile::fake()->image('wide.png', 1600, 900)])
            ->assertRedirect();

        $photo = $gallery->photos()->sole();
        $this->assertSame([1600, 900], [$photo->width, $photo->height]);
        $disk->assertExists($photo->thumbnailDestination());
    }

    public function test_only_images_may_be_uploaded(): void
    {
        Storage::fake();
        $gallery = Gallery::factory()->create();
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"/>';

        foreach (['notes.png' => 'not an image', 'drawing.svg' => $svg, 'drawing.png' => $svg] as $name => $contents) {
            $this->actingAs($gallery->user)
                ->post("/galleries/{$gallery->id}/photos", ['photo' => $this->upload($name, $contents)])
                ->assertInvalid('photo');
        }

        $this->assertDatabaseEmpty('photos');
    }

    public function test_photos_may_be_up_to_20_megabytes(): void
    {
        Storage::fake();
        Queue::fake();
        $gallery = Gallery::factory()->create();
        $this->actingAs($gallery->user);

        $this->post("/galleries/{$gallery->id}/photos", ['photo' => UploadedFile::fake()->image('large.png')->size(20480)])
            ->assertValid();
        $this->post("/galleries/{$gallery->id}/photos", ['photo' => UploadedFile::fake()->image('larger.png')->size(20481)])
            ->assertInvalid('photo');

        $this->assertDatabaseCount('photos', 1);
    }

    public function test_nobody_else_can_upload_to_a_gallery(): void
    {
        Storage::fake();
        $gallery = Gallery::factory()->create();
        $upload = ['photo' => UploadedFile::fake()->image('a.png')];

        $this->post("/galleries/{$gallery->id}/photos", $upload)->assertRedirect('/login');
        $this->actingAs(User::factory()->create())
            ->post("/galleries/{$gallery->id}/photos", $upload)
            ->assertNotFound();

        $this->assertDatabaseEmpty('photos');
    }

    public function test_owners_can_caption_a_photo(): void
    {
        $photo = Photo::factory()->create();
        $this->actingAs($photo->gallery->user);

        $this->patch($this->url($photo), ['caption' => 'Golden hour'])->assertValid();
        $this->assertDatabaseHas('photos', ['id' => $photo->id, 'caption' => 'Golden hour']);

        $this->patch($this->url($photo), ['caption' => ''])->assertValid();
        $this->assertDatabaseHas('photos', ['id' => $photo->id, 'caption' => null]);
    }

    public function test_other_users_cannot_caption_or_delete_a_photo(): void
    {
        $photo = Photo::factory()->create();
        $this->actingAs(User::factory()->create());

        $this->patch($this->url($photo), ['caption' => 'Mine now'])->assertNotFound();
        $this->delete($this->url($photo))->assertNotFound();

        $this->assertDatabaseHas('photos', ['id' => $photo->id, 'caption' => null]);
    }

    public function test_a_photo_is_only_found_through_its_own_gallery(): void
    {
        $ownGallery = Gallery::factory()->create();
        $someoneElses = Photo::factory()->create();
        $url = "/galleries/{$ownGallery->id}/photos/{$someoneElses->id}";
        $this->actingAs($ownGallery->user);

        $this->get("{$url}/file")->assertNotFound();
        $this->get("{$url}/thumbnail")->assertNotFound();
        $this->patch($url, ['caption' => 'Mine now'])->assertNotFound();
        $this->delete($url)->assertNotFound();

        $this->assertDatabaseHas('photos', ['id' => $someoneElses->id, 'caption' => null]);
    }

    public function test_deleting_a_photo_removes_its_files(): void
    {
        $disk = Storage::fake();
        $photo = Photo::factory()->create(['path' => 'galleries/original.jpg', 'thumbnail_path' => 'galleries/thumbnail.jpg']);
        $photo->gallery->update(['cover_photo_id' => $photo->id]);
        $disk->put($photo->path, 'original');
        $disk->put($photo->thumbnail_path, 'thumbnail');

        $this->actingAs($photo->gallery->user)->delete($this->url($photo))->assertRedirect();

        $this->assertModelMissing($photo);
        $disk->assertMissing([$photo->path, $photo->thumbnail_path]);
        $this->assertDatabaseHas('galleries', ['id' => $photo->gallery_id, 'cover_photo_id' => null]);
    }

    public function test_owners_can_view_a_photo_and_its_thumbnail(): void
    {
        $disk = Storage::fake();
        $photo = Photo::factory()->create(['path' => 'galleries/original.jpg', 'thumbnail_path' => 'galleries/thumbnail.jpg']);
        $disk->put($photo->path, 'original bytes');
        $disk->put($photo->thumbnail_path, 'thumbnail bytes');
        $this->actingAs($photo->gallery->user);

        $this->get($this->url($photo).'/file')->assertOk()->assertStreamedContent('original bytes');
        $this->get($this->url($photo).'/thumbnail')->assertOk()->assertStreamedContent('thumbnail bytes');
    }

    public function test_the_thumbnail_falls_back_to_the_original_until_it_is_ready(): void
    {
        $disk = Storage::fake();
        $photo = Photo::factory()->create();
        $disk->put($photo->path, 'original bytes');

        $this->actingAs($photo->gallery->user)
            ->get($this->url($photo).'/thumbnail')
            ->assertStreamedContent('original bytes');
    }

    public function test_browsers_may_keep_photos_privately(): void
    {
        $disk = Storage::fake();
        $photo = Photo::factory()->create();
        $intruder = User::factory()->create();
        $disk->put($photo->path, 'original bytes');

        foreach (['/file', '/thumbnail'] as $image) {
            $this->actingAs($photo->gallery->user)
                ->get($this->url($photo).$image)
                ->assertHeader('Cache-Control', 'immutable, max-age=31536000, private');

            $denied = $this->actingAs($intruder)->get($this->url($photo).$image)->assertNotFound();
            $this->assertStringNotContainsString('immutable', $denied->headers->get('Cache-Control'));
        }
    }

    public function test_photo_files_are_private(): void
    {
        $disk = Storage::fake();
        $photo = Photo::factory()->create();
        $disk->put($photo->path, 'original bytes');

        foreach (['/file', '/thumbnail'] as $image) {
            $this->get($this->url($photo).$image)->assertRedirect('/login');
        }

        $this->actingAs(User::factory()->create());

        foreach (['/file', '/thumbnail'] as $image) {
            $this->get($this->url($photo).$image)->assertNotFound();
        }
    }

    /**
     * Laravel's fake uploads report their type from the name, so use a real file...
     */
    private function upload(string $name, string $contents): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'upload');
        file_put_contents($path, $contents);

        return new UploadedFile($path, $name, test: true);
    }

    private function url(Photo $photo): string
    {
        return "/galleries/{$photo->gallery_id}/photos/{$photo->id}";
    }
}
