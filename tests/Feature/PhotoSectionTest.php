<?php

namespace Tests\Feature;

use App\Models\Photo;
use App\Services\AlbumScreen;
use App\Services\AlbumSections;
use App\Services\ExportManifest;
use App\Zip\ZipPlanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Nuotrauka, perkelta į kitą skyrių (photos.section): kur ji rodoma ir kaip vadinasi, nors original_name lieka.
 */
class PhotoSectionTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpGallery();
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();

        parent::tearDown();
    }

    /** @param  string|null  $moved  null – neperkelta */
    #[TestWith(['A/1.jpg', null, 'A', 'A/1.jpg'])]
    #[TestWith(['1.jpg', null, '', '1.jpg'])]
    #[TestWith(['A/1.jpg', 'B', 'B', 'B/1.jpg'])]
    #[TestWith(['A/detales/1.jpg', 'B', 'B', 'B/detales/1.jpg'])]
    #[TestWith(['A/detales/1.jpg', '', '', '1.jpg'])]
    #[TestWith(['1.jpg', 'B', 'B', 'B/1.jpg'])]
    #[TestWith(['A/1.jpg', '0', '0', '0/1.jpg'])]
    public function test_the_section_and_the_path_follow_the_move(string $name, ?string $moved, string $section, string $path): void
    {
        $photo = new Photo;
        $photo->original_name = $name;
        if ($moved !== null) {
            $photo->moveToSection($moved);
        }

        $this->assertSame([$name, $moved, $section, $path], [$photo->original_name, $photo->section, $photo->sectionName(), $photo->placedName()]);
        $this->assertSame(str_replace('/', '_', $path), $photo->downloadName());

        $photo->moveToSection(str_contains($name, '/') ? 'A' : '');
        $this->assertNull($photo->section);
    }

    public function test_every_screen_and_file_shows_the_photo_in_its_new_section(): void
    {
        $first = $this->ready('Ceremonija/b.jpg');
        $moved = $this->moved('Ceremonija/a.jpg', 'Pobūvis');
        $party = $this->ready('Pobūvis/c.jpg');

        $this->get($this->urlOf($this->album))->assertOk()
            ->assertSeeInOrder(['id="s-ceremonija"', 'id="'.$first->id.'"', 'id="s-pobuvis"', 'id="'.$moved->id.'"', 'id="'.$party->id.'"'], false);

        $this->assertSame(['Ceremonija' => 1, 'Pobūvis' => 2], app(AlbumScreen::class)->numbers($this->album)['sections']);
        $this->assertSame(['Ceremonija', 'Pobūvis'], app(AlbumSections::class)->names($this->album));
        $this->assertSame(['Ceremonija/b.jpg', 'Pobūvis/a.jpg', 'Pobūvis/c.jpg'], $this->zipNames());

        $list = $this->getJson($this->urlOf($this->album).'/selection?scope=section&section='.rawurlencode('Pobūvis').'&size=original');
        $list->assertOk()->assertJsonPath('files.*.name', ['Pobūvis_a.jpg', 'Pobūvis_c.jpg']);
    }

    public function test_sorting_by_name_goes_by_the_section_the_photo_is_shown_in(): void
    {
        $this->album->forceFill(['sort_mode' => 'name'])->save();
        $last = $this->moved('A/9.jpg', 'B');
        $first = $this->ready('B/1.jpg');

        $this->get($this->urlOf($this->album))->assertSeeInOrder(['id="'.$first->id.'"', 'id="'.$last->id.'"'], false);
    }

    public function test_two_files_that_meet_in_one_section_both_stay_in_the_zip(): void
    {
        $this->ready('B/1.jpg');
        $this->moved('A/1.jpg', 'B');

        $this->assertSame(['B/1.jpg', 'B/1 (2).jpg'], $this->zipNames());
    }

    public function test_a_replaced_file_stays_in_the_section_the_old_one_was_moved_to(): void
    {
        $old = $this->moved('A/1.jpg', 'B');

        $new = $this->ready('A/1.jpg');

        $this->assertNotNull($old->refresh()->deleted_at);
        $this->assertSame('B', $new->refresh()->sectionName());
        $this->assertSame(['B/1.jpg'], $this->zipNames());
    }

    public function test_renaming_a_section_takes_the_moved_photos_and_leaves_those_moved_away(): void
    {
        $here = $this->moved('A/1.jpg', 'B');
        $away = $this->moved('B/2.jpg', 'C');
        $own = $this->ready('B/3.jpg');
        $trashed = $this->moved('A/4.jpg', 'B');
        $trashed->forceFill(['deleted_at' => now()])->save();

        $this->assertSame(AlbumSections::RENAMED, app(AlbumSections::class)->rename($this->album, 'B', 'Vakaras'));

        $this->assertSame([['A/1.jpg', 'Vakaras'], ['B/2.jpg', 'C'], ['Vakaras/3.jpg', null], ['A/4.jpg', 'Vakaras']], array_map(
            fn (Photo $photo) => [$photo->refresh()->original_name, $photo->section], [$here, $away, $own, $trashed],
        ));
    }

    public function test_a_photo_moved_in_gets_the_number_and_not_the_one_that_was_there(): void
    {
        $moved = $this->moved('A/1.jpg', 'B');
        $own = $this->ready('B/1.jpg');

        $this->assertSame([$moved->id => 'B/1 (2).jpg', $own->id => 'B/1.jpg'], $this->zipNamesById());
    }

    /** Dvi gyvos tuo pačiu original_name: ZIP faile viena dingtų, o įkėlus dar kartą abi būtų ištrintos kaip pakeistos. */
    public function test_renaming_to_a_folder_whose_photos_were_moved_away_never_repeats_a_file_name(): void
    {
        $moved = $this->moved('A/1.jpg', 'B');
        $own = $this->ready('B/1.jpg');
        $free = $this->ready('B/2.jpg');

        $this->assertSame(AlbumSections::RENAMED, app(AlbumSections::class)->rename($this->album, 'B', 'A'));

        $this->assertSame(['A/1.jpg', 'B/1.jpg', 'A/2.jpg'], [$moved->refresh()->original_name, $own->refresh()->original_name, $free->refresh()->original_name]);
        $this->assertSame(['A' => 3], app(AlbumScreen::class)->numbers($this->album)['sections']);
        $this->assertCount(3, array_unique($this->zipNames()));

        $this->ready('A/1.jpg');
        $this->assertNotNull($moved->refresh()->deleted_at);
        $this->assertNull($own->refresh()->deleted_at);
    }

    public function test_the_trash_names_the_section_the_photo_returns_to(): void
    {
        $photo = $this->moved('A/1.jpg', 'B');
        $this->transitions->delete($this->album, [$photo->id]);

        $this->asDevice($this->ownerDevice)->get(route('app.albums.trash', ['album' => $this->album->id]))->assertSee('B/1.jpg')->assertDontSee('A/1.jpg');
    }

    public function test_the_export_names_the_section_the_photo_is_in(): void
    {
        $moved = $this->moved('A/1.jpg', 'B');
        $file = tmpfile();
        $this->assertIsResource($file);

        app(ExportManifest::class)->write($this->album->account()->firstOrFail(), $file);
        rewind($file);
        $data = json_decode((string) stream_get_contents($file), true, flags: JSON_THROW_ON_ERROR);

        $photo = $data['albums'][0]['photos'][0];
        $this->assertSame([$moved->id, 'B', 'A/1.jpg', 'B/1.jpg'], [$photo['id'], $photo['section'], $photo['name'], $photo['zip']['name']]);
    }

    private function moved(string $name, string $section): Photo
    {
        $photo = $this->ready($name);
        $photo->moveToSection($section);
        $photo->save();

        return $photo;
    }

    /** @return list<string> */
    private function zipNames(): array
    {
        return array_values($this->zipNamesById());
    }

    /** @return array<string, string> */
    private function zipNamesById(): array
    {
        $names = [];
        foreach (app(ZipPlanner::class)->plan($this->album->refresh()) as $part) {
            foreach ($part->files as $file) {
                $names[$file->photoId] = $file->name;
            }
        }

        return $names;
    }
}
