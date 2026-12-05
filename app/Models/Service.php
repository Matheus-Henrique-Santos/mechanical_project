<?php

namespace App\Models;

use App\Casts\AsMoney;
use App\Support\Money;
use App\Tenancy\BelongsToWorkshop;
use Database\Factories\ServiceFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Labour the shop sells (alignment, oil change, brake service), priced per job.
 *
 * @property int $id
 * @property int $workshop_id
 * @property string $name
 * @property Money $price
 * @property int $standard_minutes
 * @property bool $active
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Service extends Model
{
    /** @use HasFactory<ServiceFactory> */
    use BelongsToWorkshop, HasFactory;

    protected $fillable = ['name', 'price', 'standard_minutes', 'active'];

    protected $attributes = ['active' => true];

    /** "45 min", "2 h", "1 h 30 min" */
    public function formattedDuration(): string
    {
        $hours = intdiv($this->standard_minutes, 60);
        $minutes = $this->standard_minutes % 60;

        return match (true) {
            $hours === 0 => "{$minutes} min",
            $minutes === 0 => "{$hours} h",
            default => "{$hours} h {$minutes} min",
        };
    }

    /**
     * @param  Builder<Service>  $query
     */
    public function scopeSearch(Builder $query, string $term): void
    {
        $term = trim($term);

        if ($term !== '') {
            $query->whereLike('name', "%{$term}%");
        }
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => AsMoney::class,
            'standard_minutes' => 'integer',
            'active' => 'boolean',
        ];
    }
}
