<?php

namespace App\Models;

use App\Enums\BayKind;
use App\Tenancy\BelongsToWorkshop;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A box or lift in the workshop: what the agenda books. Written through
 * App\Agenda\BayAgenda.
 *
 * @property int $id
 * @property int $workshop_id
 * @property string $name
 * @property BayKind $kind
 * @property bool $active
 * @property string|null $external_resource_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Bay extends Model
{
    use BelongsToWorkshop;

    protected $fillable = ['name', 'kind'];

    protected $attributes = ['active' => true];

    /**
     * @return HasMany<Booking, $this>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'kind' => BayKind::class,
            'active' => 'boolean',
        ];
    }
}
