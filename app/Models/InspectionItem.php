<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One line of the paper page-3 lists: the 15 mechanical and safety checks (group "check")
 * and the 14 condition areas (group "condition"). Editable in Settings; seeded from paper.
 *
 * @property int $id
 * @property string $group
 * @property string $key
 * @property string $label
 * @property int $sort
 * @property bool $is_active
 */
class InspectionItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort' => 'integer'];
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeChecks(Builder $query): Builder
    {
        return $query->where('group', 'check')->where('is_active', true)->orderBy('sort');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeConditions(Builder $query): Builder
    {
        return $query->where('group', 'condition')->where('is_active', true)->orderBy('sort');
    }
}
