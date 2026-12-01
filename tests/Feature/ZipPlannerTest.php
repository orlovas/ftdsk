<?php

namespace Tests\Feature;

use App\Enums\ZipPartState;
use App\Models\Photo;
use App\Models\ZipPart;
use App\Zip\ArchiveNames;
use App\Zip\PlannedPart;
use App\Zip\ZipPlanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * B-02, PR 5 (5a): kaip albumas dalijamas į ZIP dalis (D-041).
 */
class ZipPlannerTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    /** Vienas 1000 baitų failas penkių ženklų vardu archyve: 80 baitų antraščių, vardas du kartus ir turinys. */
    private const FILE = 80 + 2 * 5 + 1000;

    public function test_names_keep_folders_and_cannot_leave_the_archive_folder(): void
    {
        $names = new ArchiveNames;

        $this->assertSame('Ceremonija/IMG_1.jpg', $names->nameFor('Ceremonija/IMG_1.jpg'));
        $this->assertSame('etc/passwd', $names->nameFor('../../etc/./passwd'));
        $this->assertSame('a_b_/c_.jpg', $names->nameFor('\\a:b?\\c*.jpg'));
        $this->assertSame('Šventė/_CON.jpg', $names->nameFor('Šventė. /CON.jpg'));
        $this->assertSame('photo', $names->nameFor('../..'));
    }

    public function test_names_the_disk_would_refuse_are_changed(): void
    {
        $names = new ArchiveNames;

        $this->assertSame('_CON .jpg', $names->nameFor('CON .jpg'));
        $this->assertSame('_COM¹.jpg', $names->nameFor('COM¹.jpg'));
        $this->assertSame('_conout$', $names->nameFor('conout$'));
        $this->assertSame('console.jpg', $names->nameFor('console.jpg'));
        // 200 baitų riba; „ą“ – 2 baitai, ir jis neperkerpamas pusiau.
        $this->assertSame(str_repeat('ą', 98).'.jpg', $names->nameFor(str_repeat('ą', 200).'.jpg'));
    }

    public function test_names_that_would_overwrite_each_other_get_a_number(): void
    {
        $names = new ArchiveNames;

        $this->assertSame('Žiedai/IMG.jpg', $names->nameFor('Žiedai/IMG.jpg'));
        // Windows ir macOS didžiųjų raidžių neskiria, o „Ž“ gali ateiti ir kaip „Z“ su ženklu (NFD).
        $this->assertSame('žiedai/img (2).jpg', $names->nameFor('žiedai/img.jpg'));
        $this->assertSame('Žiedai/IMG (3).jpg', $names->nameFor("Z\u{030C}iedai/IMG.jpg"));
        // Priesaga pati gali būti užimta.
        $this->assertSame('a (2).jpg', $names->nameFor('a (2).jpg'));
        $this->assertSame('a.jpg', $names->nameFor('a.jpg'));
        $this->assertSame('A (3).jpg', $names->nameFor('A.jpg'));
        // Tas pats original_name – tas pats vardas: taip būna tik pakeitus failą (D-128).
        $this->assertSame('a.jpg', $names->nameFor('a.jpg'));
        // Vardas iš vieno plėtinio: numeris neturi jo nuvaryti į galą.
        $this->assertSame('.jpg', $names->nameFor('.jpg'));
        $this->assertSame(' (2).JPG', $names->nameFor('.JPG'));
    }

    public function test_a_file_and_a_folder_never_share_a_path(): void
    {
        $names = new ArchiveNames;

        $this->assertSame('x.jpg/y.jpg', $names->nameFor('x.jpg/y.jpg'));
        $this->assertSame('x (2).jpg', $names->nameFor('x.jpg'));
        $this->assertSame('b', $names->nameFor('b'));
        $this->assertSame('b (2)/c.jpg', $names->nameFor('b/c.jpg'));
        $this->assertSame('b (2)/d.jpg', $names->nameFor('b/d.jpg'));
    }

    public function test_a_part_holds_exactly_as_many_bytes_as_the_limit_allows(): void
    {
        $photos = $this->photos(4);
        $two = PlannedPart::END_BYTES + 2 * self::FILE;

        config(['ftdsk.zip.max_part_bytes' => $two]);
        $parts = $this->split($photos);

        $this->assertSame([[1, 2], [3, 4]], $this->seqs($parts));
        $this->assertSame($two, $parts[0]->bytes());
        // Nematomai nuotraukai vieta paliekama: 3-ioji nepersikelia į pirmą dalį.
        $this->assertSame([[1], [3, 4]], $this->seqs($this->split($photos, hidden: [2])));

        config(['ftdsk.zip.max_part_bytes' => $two - 1]);

        $this->assertSame([[1], [2], [3], [4]], $this->seqs($this->split($photos)));
    }

    public function test_a_part_holds_no_more_files_than_the_limit(): void
    {
        config(['ftdsk.zip.max_files' => 3]);

        $parts = $this->split($this->photos(7));

        $this->assertSame([[1, 2, 3], [4, 5, 6], [7]], $this->seqs($parts));
        $this->assertSame([1, 2, 3], array_column($parts, 'number'));
    }

    public function test_real_limits_give_one_part_for_two_gigabytes_and_three_for_eight(): void
    {
        // B-02, PR 5, priėmimas 1.
        $this->assertCount(1, $this->split($this->photos(453, 5 * 1024 * 1024)));
        $this->assertCount(3, $this->split($this->photos(1600, 5 * 1024 * 1024)));
    }

    public function test_a_photo_that_disappears_or_returns_changes_only_its_own_part(): void
    {
        config(['ftdsk.zip.max_files' => 3]);
        $full = $this->split($this->photos(7));
        $without = $this->split($this->photos(7), hidden: [2]);

        $this->assertSame([[1, 3], [4, 5, 6], [7]], $this->seqs($without));
        $this->assertNotSame($full[0]->manifestHash(), $without[0]->manifestHash());
        $this->assertSame($full[1]->manifestHash(), $without[1]->manifestHash());
        $this->assertSame($full[2]->manifestHash(), $without[2]->manifestHash());

        // Naujos – į paskutinę dalį ir į naują.
        $appended = $this->split($this->photos(10));

        $this->assertSame([[1, 2, 3], [4, 5, 6], [7, 8, 9], [10]], $this->seqs($appended));
        $this->assertSame($full[0]->manifestHash(), $appended[0]->manifestHash());
        $this->assertSame($full[1]->manifestHash(), $appended[1]->manifestHash());
    }

    public function test_a_part_with_nothing_to_show_leaves_a_gap_in_numbers(): void
    {
        config(['ftdsk.zip.max_files' => 2]);

        $parts = $this->split($this->photos(6), hidden: [3, 4]);

        $this->assertSame([1, 3], array_column($parts, 'number'));
        $this->assertSame([[1, 2], [5, 6]], $this->seqs($parts));
    }

    public function test_replacing_or_hiding_a_photo_never_renames_the_others(): void
    {
        config(['ftdsk.zip.max_files' => 2]);
        $photos = $this->photos(4);

        foreach (['a.jpg', 'b.jpg', 'A.jpg', 'a.jpg'] as $index => $name) {
            $photos[$index]->original_name = $name;
        }

        // 4-oji pakeičia 1-ąją.
        $before = $this->split($photos, hidden: [4]);
        $after = $this->split($photos, hidden: [1]);

        $this->assertSame(['a.jpg', 'b.jpg'], array_column($before[0]->files, 'name'));
        $this->assertSame(['A (2).jpg'], array_column($before[1]->files, 'name'));
        $this->assertSame(['b.jpg'], array_column($after[0]->files, 'name'));
        $this->assertSame(['A (2).jpg', 'a.jpg'], array_column($after[1]->files, 'name'));
    }

    public function test_the_manifest_hash_follows_names_content_and_order(): void
    {
        $photos = $this->photos(2);
        $hash = $this->split($photos)[0]->manifestHash();

        $this->assertSame($hash, $this->split($photos)[0]->manifestHash());
        $this->assertNotSame($hash, $this->split(array_reverse($photos))[0]->manifestHash());

        $photos[0]->sha256 = hash('sha256', 'kitas turinys');
        $this->assertNotSame($hash, $this->split($photos)[0]->manifestHash());

        $photos[0]->sha256 = hash('sha256', '1');
        $photos[0]->original_name = 'kitas.jpg';
        $this->assertNotSame($hash, $this->split($photos)[0]->manifestHash());
    }

    public function test_an_empty_album_has_no_parts_and_an_oversized_file_is_an_error(): void
    {
        $this->assertSame([], $this->split([]));

        config(['ftdsk.zip.max_part_bytes' => 100]);
        $this->expectException(RuntimeException::class);

        $this->split($this->photos(1));
    }

    public function test_an_album_is_planned_from_its_rows_and_a_part_can_be_stored(): void
    {
        $this->setUpGallery();
        config(['ftdsk.zip.max_files' => 3]);
        $this->album->forceFill(['published_at' => now()->subHour()])->save();
        $first = $this->ready('Ceremonija/b.jpg');
        $this->accepted('apdorojama.jpg');
        $this->ready('a.jpg');
        $replacement = $this->ready('a.jpg');

        $parts = app(ZipPlanner::class)->plan($this->album);

        // Po paskelbimo pakeistos 3-iosios vieta lieka užimta, todėl 4-oji pirmoje dalyje netelpa.
        $this->assertSame([[1], [4]], $this->seqs($parts));
        $this->assertSame(['Ceremonija/b.jpg'], array_column($parts[0]->files, 'name'));
        $this->assertSame(['a.jpg'], array_column($parts[1]->files, 'name'));
        $this->assertSame([$first->original_key, $replacement->original_key], [$parts[0]->files[0]->originalKey, $parts[1]->files[0]->originalKey]);
        $file = $parts[0]->files[0];
        $this->assertSame([str_repeat('ab', 32), '1c291ca3', 1000], [$file->sha256, $file->crc32, $file->bytes]);

        $stored = new ZipPart;
        $stored->album_id = $this->album->id;
        $stored->number = $parts[1]->number;
        $stored->manifest_hash = $parts[1]->manifestHash();
        $stored->key = 'z/test';
        $stored->bytes = $parts[1]->bytes();
        $stored->files = count($parts[1]->files);
        $stored->first_seq = $parts[1]->firstSeq();
        $stored->last_seq = $parts[1]->lastSeq();
        $stored->epoch = 0;
        $stored->state = ZipPartState::Building;
        $stored->save();

        $found = ZipPart::query()->findOrFail($stored->id);

        $this->assertSame(ZipPartState::Building, $found->state);
        $this->assertSame([2, 4, 4, 1], [$found->number, $found->first_seq, $found->last_seq, $found->files]);

        // Jei pakeista dar iki paskelbimo, vietos nelieka.
        $this->album->forceFill(['published_at' => now()->addMinute()])->save();
        $this->assertSame([[1, 4]], $this->seqs(app(ZipPlanner::class)->plan($this->album)));
        $this->tearDownGallery();
    }

    /**
     * Neįrašytos nuotraukos: skirstymui reikia tik laukų. Vardai – 5 ženklų archyve, jei seq < 10.
     *
     * @return list<Photo>
     */
    private function photos(int $count, int $bytes = 1000): array
    {
        $photos = [];

        foreach (range(1, $count) as $seq) {
            $photo = new Photo;
            $photo->id = strtolower((string) Str::ulid());
            $photo->original_name = $seq.'.jpg';
            $photo->original_key = 'o/a/b/'.$seq;
            $photo->bytes = $bytes;
            $photo->sha256 = hash('sha256', (string) $seq);
            $photo->crc32 = '1c291ca3';
            $photo->uploaded_seq = $seq;
            $photos[] = $photo;
        }

        return $photos;
    }

    /**
     * @param  list<Photo>  $photos
     * @param  list<int>  $hidden  uploaded_seq tų, kurių svečias nemato
     * @return list<PlannedPart>
     */
    private function split(array $photos, array $hidden = []): array
    {
        $visible = array_filter($photos, fn (Photo $photo) => ! in_array($photo->uploaded_seq, $hidden, true));

        return app(ZipPlanner::class)->split($photos, array_map(fn (Photo $photo) => $photo->id, $visible));
    }

    /**
     * @param  list<PlannedPart>  $parts
     * @return list<list<int>>
     */
    private function seqs(array $parts): array
    {
        return array_map(fn (PlannedPart $part) => array_column($part->files, 'seq'), $parts);
    }
}
