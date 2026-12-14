<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\CurrentApiToken;
use App\Models\Album;
use App\Models\Photo;
use App\Services\AlbumCreator;
use App\Services\AlbumSections;
use App\Support\GalleryLinks;
use App\Support\PhotoOrder;
use App\Support\Sections;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AlbumController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $albums = CurrentApiToken::of($request)->account->albums()
            ->whereNull('trashed_at')
            ->withCount(['photos' => fn ($photos) => $photos->whereNull('deleted_at')])
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'albums' => $albums->map(fn (Album $album) => $this->summary($album) + ['photo_count' => (int) $album->getAttribute('photos_count')]),
        ]);
    }

    public function store(Request $request, AlbumCreator $creator): JsonResponse
    {
        $data = $this->titled($request);

        return response()->json($this->summary($creator->createDraft(CurrentApiToken::of($request)->account, $data['title'])), 201);
    }

    public function show(Album $album, AlbumSections $sections): JsonResponse
    {
        $photos = PhotoOrder::sort($album->photos()->whereNull('deleted_at')->get(), $album->sort_mode)
            ->map(fn (Photo $photo) => [
                'id' => $photo->id,
                'name' => $photo->original_name,
                'section' => Sections::of($photo->original_name),
                'size' => $photo->bytes_declared,
                'sha256' => $photo->sha256,
                'state' => $photo->status->value,
            ]);

        return response()->json($this->summary($album) + [
            'sections' => $sections->names($album),
            'photos' => Sections::sort($photos, $album->section_order ?? []),
        ]);
    }

    /** Keičiamas tik pavadinimas: adresas lieka, išsiųsta nuoroda veikia (D-138). */
    public function update(Request $request, Album $album): JsonResponse
    {
        $album->title = $this->titled($request)['title'];
        $album->save();

        return response()->json($this->summary($album));
    }

    /**
     * @return array{title: string}
     */
    private function titled(Request $request): array
    {
        /** @var array{title: string} */
        return $request->validate(['title' => ['required', 'string', 'max:'.Album::TITLE_LENGTH]]);
    }

    /**
     * @return array{id: string, title: string, url: string|null, published: bool}
     */
    private function summary(Album $album): array
    {
        $slug = $album->account->slug;

        return [
            'id' => $album->id,
            'title' => $album->title,
            'url' => $slug === null ? null : GalleryLinks::shared($slug, $album->slug),
            'published' => $album->published_at !== null,
        ];
    }
}
