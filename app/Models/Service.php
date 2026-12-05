<?php

namespace App\Models;

use App\Audit\Auditable;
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
 * @property int|null $warranty_days
 * @property int|null $warranty_km
 * @property int|null $revision_months
 * @property int|null $revision_km
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Service extends Model
{
    /** @use HasFactory<ServiceFactory> */
    use Auditable, BelongsToWorkshop, HasFactory;

    protected $fillable = ['name', 'price', 'standard_minutes', 'active', 'warranty_days', 'warranty_km', 'revision_months', 'revision_km'];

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

    /** "90 dias ou 5.000 km", whichever comes first; null without warranty. */
    public function warrantyTerms(): ?string
    {
        return self::either(
            $this->warranty_days !== null ? $this->warranty_days.' '.($this->warranty_days === 1 ? 'dia' : 'dias') : null,
            $this->warranty_km,
        );
    }

    /** "6 meses ou 10.000 km"; null when the service has no revision interval. */
    public function revisionTerms(): ?string
    {
        return self::either(
            $this->revision_months !== null ? $this->revision_months.' '.($this->revision_months === 1 ? 'mês' : 'meses') : null,
            $this->revision_km,
        );
    }

    public function hasRevisionInterval(): bool
    {
        return $this->revision_months !== null || $this->revision_km !== null;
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
            'warranty_days' => 'integer',
            'warranty_km' => 'integer',
            'revision_months' => 'integer',
            'revision_km' => 'integer',
        ];
    }

    private static function either(?string $time, ?int $km): ?string
    {
        $parts = array_filter([$time, $km !== null ? number_format($km, 0, ',', '.').' km' : null]);

        return $parts === [] ? null : implode(' ou ', $parts);
    }
}
