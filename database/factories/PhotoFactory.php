<?php

namespace Database\Factories;

use App\Models\Gallery;
use App\Models\Photo;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Photo>
 */
class PhotoFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->uuid().'.jpg';

        return [
            'gallery_id' => Gallery::factory(),
            'path' => "galleries/photos/{$name}",
            'original_name' => $name,
            'size' => 1024,
        ];
    }
}
