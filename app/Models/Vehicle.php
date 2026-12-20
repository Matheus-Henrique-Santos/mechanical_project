<?php

namespace App\Models;

use App\Audit\Auditable;
use App\Exceptions\MileageWentBackwards;
use App\Support\LicensePlate;
use App\Tenancy\BelongsToWorkshop;
use Database\Factories\VehicleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * @property int $id
 * @property int $workshop_id
 * @property int $customer_id
 * @property string $plate
 * @property string $plate_key
 * @property string $brand
 * @property string $model
 * @property int|null $model_year
 * @property string|null $color
 * @property int|null $mileage
 * @property Carbon|null $mileage_recorded_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Customer $customer
 */
class Vehicle extends Model
{
    /** @use HasFactory<VehicleFactory> */
    use Auditable, BelongsToWorkshop, HasFactory;

    protected $fillable = ['brand', 'model', 'model_year', 'color'];

    protected static function booted(): void
    {
        // plate_key always follows plate: it is what keeps ABC-1234 and ABC1C34 from being registered twice.
        static::saving(function (Vehicle $vehicle): void {
            $vehicle->plate_key = LicensePlate::fromString($vehicle->plate)->toMercosul()->value;
        });
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** Asked again under the workshop lock: the car may have changed owner since it was picked on screen. */
    public function stillBelongsTo(Customer $customer): bool
    {
        return self::withoutWorkshopScope()->whereKey($this->id)
            ->where('workshop_id', $customer->workshop_id)
            ->where('customer_id', $customer->id)
            ->exists();
    }

    public function setPlate(string $plate): void
    {
        $this->plate = LicensePlate::fromString($plate)->value;
    }

    public function licensePlate(): LicensePlate
    {
        return LicensePlate::fromString($this->plate);
    }

    /**
     * Odometers only go forward. A lower reading is almost always a typo, so it needs
     * an explicit confirmation (odometer replaced, previous value typed wrong).
     *
     * @throws MileageWentBackwards
     */
    public function recordMileage(int $mileage, bool $confirmDecrease = false): void
    {
        if ($mileage < 0) {
            throw new InvalidArgumentException('Mileage cannot be negative.');
        }

        if ($this->mileage !== null && $mileage < $this->mileage && ! $confirmDecrease) {
            throw new MileageWentBackwards($this->mileage, $mileage);
        }

        $this->mileage = $mileage;
        $this->mileage_recorded_at = now();
    }

    public function auditLabel(): string
    {
        return "{$this->brand} {$this->model} ({$this->plate})";
    }

    /**
     * @return list<string>
     */
    public function auditExclude(): array
    {
        return ['plate_key', 'mileage_recorded_at'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'model_year' => 'integer',
            'mileage' => 'integer',
            'mileage_recorded_at' => 'datetime',
        ];
    }
}
