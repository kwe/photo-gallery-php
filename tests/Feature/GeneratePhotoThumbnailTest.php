<?php

namespace Tests\Feature;

use App\Jobs\GeneratePhotoThumbnail;
use App\Models\Photo;
use GdImage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Image\ImageException;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GeneratePhotoThumbnailTest extends TestCase
{
    use RefreshDatabase;

    private const int RED = 0xFF0000;

    private const int GREEN = 0x00FF00;

    private const int BLUE = 0x0000FF;

    private const int WHITE = 0xFFFFFF;

    private Filesystem $disk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->disk = Storage::fake();
    }

    public function test_it_stores_a_small_jpeg_and_records_the_dimensions(): void
    {
        [$photo, $thumbnail] = $this->generate($this->encode('imagepng', imagecreatetruecolor(1200, 2400)));

        $this->assertSame($photo->thumbnailDestination(), $photo->thumbnail_path);
        $this->assertSame([1200, 2400], [$photo->width, $photo->height]);
        $this->assertSame([400, 800], [imagesx($thumbnail), imagesy($thumbnail)]);
        $this->assertSame(IMAGETYPE_JPEG, getimagesizefromstring($this->disk->get($photo->thumbnail_path))[2]);
    }

    public function test_it_keeps_small_images_at_their_own_size(): void
    {
        [, $thumbnail] = $this->generate($this->encode('imagepng', $this->quadrants()));

        $this->assertSame([60, 40], [imagesx($thumbnail), imagesy($thumbnail)]);
    }

    #[DataProvider('formats')]
    public function test_it_reads_every_accepted_format(string $encoder): void
    {
        [$photo] = $this->generate($this->encode($encoder, $this->quadrants()));

        $this->assertSame([60, 40], [$photo->width, $photo->height]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function formats(): array
    {
        return [
            'jpeg' => ['imagejpeg'],
            'png' => ['imagepng'],
            'gif' => ['imagegif'],
            'webp' => ['imagewebp'],
            'bmp' => ['imagebmp'],
        ];
    }

    public function test_it_puts_transparent_images_on_white(): void
    {
        $image = imagecreatetruecolor(60, 40);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));

        [, $thumbnail] = $this->generate($this->encode('imagepng', $image));

        $this->assertColor(self::WHITE, $thumbnail, 30, 20);
    }

    #[DataProvider('orientations')]
    public function test_it_turns_photos_upright(int $orientation, int $topLeft, int $topRight, bool $sideways): void
    {
        [$photo, $thumbnail] = $this->generate($this->jpegWithOrientation($orientation));

        $size = $sideways ? [40, 60] : [60, 40];
        $this->assertSame($size, [$photo->width, $photo->height]);
        $this->assertSame($size, [imagesx($thumbnail), imagesy($thumbnail)]);
        $this->assertColor($topLeft, $thumbnail, 5, 5);
        $this->assertColor($topRight, $thumbnail, $size[0] - 6, 5);
    }

    /**
     * The stored image is red and green on top, blue and white below.
     *
     * @return array<int, array{int, int, int, bool}>
     */
    public static function orientations(): array
    {
        return [
            1 => [1, self::RED, self::GREEN, false],
            2 => [2, self::GREEN, self::RED, false],
            3 => [3, self::WHITE, self::BLUE, false],
            4 => [4, self::BLUE, self::WHITE, false],
            5 => [5, self::RED, self::BLUE, true],
            6 => [6, self::BLUE, self::RED, true],
            7 => [7, self::WHITE, self::GREEN, true],
            8 => [8, self::GREEN, self::WHITE, true],
        ];
    }

    public function test_it_fails_when_the_file_is_not_a_readable_image(): void
    {
        $this->expectException(ImageException::class);

        $this->generate('definitely not a png');
    }

    public function test_it_refuses_to_decode_enormous_images(): void
    {
        $png = $this->encode('imagepng', $this->quadrants());
        $header = 'IHDR'.pack('NN', 50_000, 50_000).substr($png, 24, 5);
        $png = substr_replace($png, $header.pack('N', crc32($header)), 12, 21);

        $this->expectExceptionMessage('too large to decode');

        $this->generate($png);
    }

    public function test_a_photo_is_marked_when_its_thumbnail_fails(): void
    {
        $photo = Photo::factory()->create();

        (new GeneratePhotoThumbnail($photo))->failed();

        $this->assertTrue($photo->refresh()->thumbnail_failed);
        $this->assertNull($photo->thumbnail_path);
    }

    /**
     * @return array{Photo, GdImage}
     */
    private function generate(string $source): array
    {
        $photo = Photo::factory()->create();
        $this->disk->put($photo->path, $source);

        GeneratePhotoThumbnail::dispatchSync($photo);

        return [$photo->refresh(), imagecreatefromstring($this->disk->get($photo->thumbnailDestination()))];
    }

    private function quadrants(): GdImage
    {
        $image = imagecreatetruecolor(60, 40);
        imagefilledrectangle($image, 0, 0, 29, 19, self::RED);
        imagefilledrectangle($image, 30, 0, 59, 19, self::GREEN);
        imagefilledrectangle($image, 0, 20, 29, 39, self::BLUE);
        imagefilledrectangle($image, 30, 20, 59, 39, self::WHITE);

        return $image;
    }

    private function encode(string $encoder, GdImage $image): string
    {
        ob_start();
        $encoder($image);

        return ob_get_clean();
    }

    private function jpegWithOrientation(int $orientation): string
    {
        $jpeg = $this->encode('imagejpeg', $this->quadrants());
        $exif = "Exif\0\0MM\0*".pack('NnnnNnnN', 8, 1, 0x0112, 3, 1, $orientation, 0, 0);

        return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
    }

    private function assertColor(int $expected, GdImage $image, int $x, int $y): void
    {
        $actual = imagecolorat($image, $x, $y);

        foreach ([16, 8, 0] as $shift) {
            $this->assertEqualsWithDelta(
                $expected >> $shift & 0xFF,
                $actual >> $shift & 0xFF,
                40,
                sprintf('The pixel at %d, %d is #%06x instead of #%06x.', $x, $y, $actual, $expected),
            );
        }
    }
}
