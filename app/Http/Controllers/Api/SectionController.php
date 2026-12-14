<?php

namespace App\Http\Controllers\Api;

use App\Http\Api\ApiError;
use App\Http\Controllers\Controller;
use App\Models\Album;
use App\Services\AlbumSections;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SectionController extends Controller
{
    public function __construct(private readonly AlbumSections $sections) {}

    public function store(Request $request, Album $album): JsonResponse
    {
        $data = $request->validate(['name' => $this->nameRules()]);
        $added = $this->sections->add($album, $data['name']);

        return $this->listed($album, $added ? 201 : 200);
    }

    public function rename(Request $request, Album $album): JsonResponse
    {
        $data = $request->validate(['from' => ['required', 'string'], 'to' => $this->nameRules()]);
        $result = $this->sections->rename($album, $data['from'], $data['to']);

        if ($result !== AlbumSections::RENAMED) {
            throw new ApiError($result, match ($result) {
                AlbumSections::NOT_FOUND => 404,
                AlbumSections::EXISTS => 409,
                default => 422,
            });
        }

        return $this->listed($album);
    }

    public function order(Request $request, Album $album): JsonResponse
    {
        $data = $request->validate([
            'names' => ['required', 'array'],
            'names.*' => ['string', 'distinct', Rule::in($this->sections->names($album))],
        ]);
        $this->sections->reorder($album, array_values($data['names']));

        return $this->listed($album);
    }

    private function listed(Album $album, int $status = 200): JsonResponse
    {
        return response()->json(['sections' => $this->sections->names($album->refresh())], $status);
    }

    /**
     * Skyrius – aplankas vardo pradžioje, todėl be skyriklių, valdymo ženklų ir „.“ / „..“.
     *
     * @return list<mixed>
     */
    private function nameRules(): array
    {
        return ['required', 'string', 'max:'.AlbumSections::NAME_LENGTH, 'not_regex:#[/\\\\\x00-\x1F\x7F]|^\.\.?$#'];
    }
}
