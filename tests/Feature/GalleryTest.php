<?php

namespace Tests\Feature;

use App\Models\Gallery;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GalleryTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $gallery = Gallery::factory()->create();

        $this->get('/galleries')->assertRedirect('/login');
        $this->get("/galleries/{$gallery->id}")->assertRedirect('/login');
        $this->post('/galleries', ['name' => 'Holiday'])->assertRedirect('/login');

        $this->assertDatabaseCount('galleries', 1);
    }

    public function test_users_only_see_their_own_galleries(): void
    {
        $user = User::factory()->create();
        Gallery::factory()->for($user)->create(['name' => 'Mine']);
        Gallery::factory()->create(['name' => "Someone else's"]);

        $this->actingAs($user)->get('/galleries')->assertInertia(fn (Assert $page) => $page
            ->component('Galleries/Index')
            ->has('galleries', 1)
            ->where('galleries.0.name', 'Mine')
            ->where('galleries.0.photos', [])
            ->where('galleries.0.photos_count', 0)
            ->where('auth.user.id', $user->id)
            ->missing('auth.user.password'));
    }

    public function test_gallery_cards_show_the_cover_and_the_newest_photo(): void
    {
        $gallery = Gallery::factory()->create();
        $photos = Photo::factory(3)->for($gallery)->create();
        $gallery->update(['cover_photo_id' => $photos[0]->id]);

        $this->actingAs($gallery->user)->get('/galleries')->assertInertia(fn (Assert $page) => $page
            ->has('galleries.0.photos', 1)
            ->where('galleries.0.photos.0.id', $photos[2]->id)
            ->where('galleries.0.cover_photo.id', $photos[0]->id)
            ->where('galleries.0.photos_count', 3));
    }

    public function test_users_can_create_a_gallery(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->post('/galleries', ['name' => 'Lisbon', 'description' => 'Tiles and trams.']);

        $gallery = $user->galleries()->sole();
        $response->assertRedirect("/galleries/{$gallery->id}")->assertInertiaFlash('toast', 'Gallery created.');
        $this->assertSame(['Lisbon', 'Tiles and trams.'], [$gallery->name, $gallery->description]);
    }

    public function test_a_gallery_needs_a_name(): void
    {
        $this->actingAs(User::factory()->create())->post('/galleries', ['name' => ''])->assertInvalid('name');

        $this->assertDatabaseEmpty('galleries');
    }

    public function test_owners_can_view_a_gallery_with_its_photos(): void
    {
        $gallery = Gallery::factory()->has(Photo::factory(2))->create();

        $this->actingAs($gallery->user)->get("/galleries/{$gallery->id}")->assertInertia(fn (Assert $page) => $page
            ->component('Galleries/Show')
            ->where('gallery.id', $gallery->id)
            ->where('photo_count', 2)
            ->has('photos.data', 2)
            ->where('photos.data.0.width', null)
            ->where('photos.data.0.thumbnail_failed', false)
            ->missing('photos.data.0.path')
            ->missing('photos.data.0.thumbnail_path')
            ->missing('photo_updates'));
    }

    public function test_a_gallery_loads_its_photos_a_page_at_a_time(): void
    {
        $gallery = Gallery::factory()->create();
        $photos = Photo::factory(50)->for($gallery)->create();

        $first = $this->actingAs($gallery->user)->get("/galleries/{$gallery->id}");
        $first->assertInertia(fn (Assert $page) => $page
            ->has('photos.data', 48)
            ->where('photo_count', 50)
            ->where('photos.data.0.id', $photos[49]->id));

        $query = http_build_query(['cursor' => $first->inertiaProps('photos.next_cursor')]);

        $this->get("/galleries/{$gallery->id}?{$query}")->assertInertia(fn (Assert $page) => $page
            ->has('photos.data', 2)
            ->where('photos.data.1.id', $photos[0]->id)
            ->where('photos.next_cursor', null));
    }

    public function test_photo_updates_return_new_photos_and_the_ones_asked_about(): void
    {
        $gallery = Gallery::factory()->create();
        [$watched, $unchanged, $uploaded] = Photo::factory(3)->for($gallery)->create();
        $elsewhere = Photo::factory()->create();

        $this->actingAs($gallery->user)
            ->get("/galleries/{$gallery->id}?after={$unchanged->id}&ids={$watched->id},{$elsewhere->id},nonsense")
            ->assertInertia(fn (Assert $page) => $page->reloadOnly('photo_updates', fn (Assert $reload) => $reload
                ->has('photo_updates', 2)
                ->where('photo_updates.0.id', $uploaded->id)
                ->where('photo_updates.1.id', $watched->id)
                ->missing('photos')));
    }

    public function test_other_users_cannot_see_or_change_a_gallery(): void
    {
        $gallery = Gallery::factory()->create(['name' => 'Private']);
        $this->actingAs(User::factory()->create());

        $this->get("/galleries/{$gallery->id}")->assertNotFound();
        $this->patch("/galleries/{$gallery->id}", ['name' => 'Hijacked'])->assertNotFound();
        $this->patch("/galleries/{$gallery->id}", ['name' => ''])->assertNotFound();
        $this->delete("/galleries/{$gallery->id}")->assertNotFound();

        $this->assertDatabaseHas('galleries', ['id' => $gallery->id, 'name' => 'Private']);
    }

    public function test_owners_can_rename_a_gallery(): void
    {
        $gallery = Gallery::factory()->create(['description' => 'Keep me']);

        $this->actingAs($gallery->user)
            ->from("/galleries/{$gallery->id}")
            ->patch("/galleries/{$gallery->id}", ['name' => 'Renamed'])
            ->assertRedirect("/galleries/{$gallery->id}");

        $this->assertDatabaseHas('galleries', ['id' => $gallery->id, 'name' => 'Renamed', 'description' => 'Keep me']);
    }

    public function test_owners_can_choose_a_cover_photo_from_the_gallery(): void
    {
        $gallery = Gallery::factory()->create();
        $photo = Photo::factory()->for($gallery)->create();
        $this->actingAs($gallery->user);

        $this->patch("/galleries/{$gallery->id}", ['cover_photo_id' => $photo->id])->assertValid();
        $this->assertDatabaseHas('galleries', ['id' => $gallery->id, 'cover_photo_id' => $photo->id]);

        $this->patch("/galleries/{$gallery->id}", ['cover_photo_id' => null])->assertValid();
        $this->assertDatabaseHas('galleries', ['id' => $gallery->id, 'cover_photo_id' => null]);
    }

    public function test_a_cover_photo_must_belong_to_the_gallery(): void
    {
        $gallery = Gallery::factory()->create();
        $photo = Photo::factory()->for(Gallery::factory()->for($gallery->user))->create();

        $this->actingAs($gallery->user)
            ->patch("/galleries/{$gallery->id}", ['cover_photo_id' => $photo->id])
            ->assertInvalid('cover_photo_id');
    }

    public function test_deleting_a_gallery_removes_its_photos_and_files(): void
    {
        $disk = Storage::fake();
        $gallery = Gallery::factory()->create();
        $original = "{$gallery->directory()}/beach.jpg";
        $thumbnail = "{$gallery->directory()}/thumbnails/1.jpg";
        $disk->put($original, 'original');
        $disk->put($thumbnail, 'thumbnail');
        $photo = Photo::factory()->for($gallery)->create(['path' => $original]);
        $gallery->update(['cover_photo_id' => $photo->id]);

        $this->actingAs($gallery->user)->delete("/galleries/{$gallery->id}")->assertRedirect('/galleries');

        $this->assertModelMissing($gallery);
        $this->assertModelMissing($photo);
        $disk->assertMissing([$original, $thumbnail]);
    }
}
