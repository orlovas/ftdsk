<?php

namespace App\Models;

use App\Enums\ReportCategory;
use App\Enums\ReportStatus;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Pranešimas apie neteisėtą turinį (DSA 16 str., D-273, D-304). Kuria tik ReportController::store().
 *
 * @property string $id
 * @property string $url
 * @property string|null $album_id
 * @property string|null $photo_id
 * @property ReportCategory $category
 * @property string $explanation
 * @property string|null $reporter_name
 * @property string|null $reporter_email
 * @property Carbon $good_faith_at
 * @property ReportStatus $status
 * @property Carbon|null $decided_at
 * @property string|null $decided_by_admin_id
 * @property string|null $decision_note
 * @property Carbon $created_at
 * @property-read Album|null $album
 * @property-read Photo|null $photo
 */
class ContentReport extends Model
{
    use HasUlids;

    protected $fillable = [
        'url',
        'album_id',
        'photo_id',
        'category',
        'explanation',
        'reporter_name',
        'reporter_email',
        'good_faith_at',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => ReportCategory::class,
            'status' => ReportStatus::class,
            'good_faith_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Album, $this>
     */
    public function album(): BelongsTo
    {
        return $this->belongsTo(Album::class);
    }

    /**
     * @return BelongsTo<Photo, $this>
     */
    public function photo(): BelongsTo
    {
        return $this->belongsTo(Photo::class);
    }
}
