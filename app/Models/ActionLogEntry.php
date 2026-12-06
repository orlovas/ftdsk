<?php

namespace App\Models;

use App\Enums\ActorType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Viena action_log eilutė (D-205). Kuriama tik per App\Services\ActionLog; sukurta nebekeičiama ir netrinama.
 * Prunable / SoftDeletes čia nededami (tikrina tests/Architecture/ActionLogTest).
 *
 * @property string $id
 * @property ActorType $actor_type
 * @property string|null $actor_id
 * @property string $action
 * @property string|null $target_type
 * @property string|null $target_id
 * @property array<string, int|bool|string|null>|null $meta
 * @property string|null $ip
 * @property string|null $user_agent
 * @property Carbon $created_at
 */
class ActionLogEntry extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    protected $table = 'action_log';

    /**
     * @var list<string>
     */
    protected $guarded = ['*'];

    /**
     * Antra apsauga šalia tests/Architecture/ActionLogTest: save() esamai eilutei, taip pat saveQuietly() (be įvykių)
     * eina per čia, todėl esama eilutė nepakeičiama. Masinius update()/delete() per užklausą tikrina architektūros testas.
     *
     * @param  Builder<static>  $query
     */
    protected function performUpdate(Builder $query): never
    {
        throw new LogicException('action_log rows are append-only.');
    }

    /**
     * delete() ir deleteQuietly() eina per čia.
     */
    protected function performDeleteOnModel(): never
    {
        throw new LogicException('action_log rows are append-only.');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'actor_type' => ActorType::class,
            'meta' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
