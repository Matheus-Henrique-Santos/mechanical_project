<?php

namespace App\Models;

use App\Support\Cnpj;
use Database\Factories\WorkshopFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * An auto repair shop: the tenant. Every piece of business data belongs to one.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $cnpj 14 normalized characters, see App\Support\Cnpj
 * @property string|null $phone digits only, with area code
 * @property int $last_quote_number last quote number handed out
 * @property int $last_service_order_number last service order number handed out
 * @property string $opens_at "HH:MM" (or "HH:MM:SS" as PostgreSQL returns it), see App\Agenda\OpeningHours
 * @property string $closes_at
 * @property string $working_days ISO days of the week, "1,2,3,4,5,6"
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Workshop extends Model
{
    /** @use HasFactory<WorkshopFactory> */
    use HasFactory;

    protected $fillable = ['name', 'cnpj', 'phone'];

    /** Mirrors the column defaults, so a workshop created in this request already knows its hours. */
    protected $attributes = [
        'opens_at' => '08:00',
        'closes_at' => '18:00',
        'working_days' => '1,2,3,4,5,6',
    ];

    protected static function booted(): void
    {
        static::creating(function (Workshop $workshop): void {
            if (empty($workshop->getAttributes()['slug'] ?? null)) {
                $workshop->slug = static::uniqueSlugFor($workshop->name);
            }
        });
    }

    /**
     * Takes the workshop's row until the transaction ends: whoever hands out a number or
     * changes who owns a car goes one at a time. FOR NO KEY UPDATE, because FOR UPDATE would
     * also hold every new row that only points to the workshop (audit entries, payments).
     */
    public static function hold(int $id): self
    {
        return self::query()->whereKey($id)->lock('for no key update')->firstOrFail();
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function formattedCnpj(): ?string
    {
        return $this->cnpj === null ? null : Cnpj::tryFrom($this->cnpj)?->formatted();
    }

    /** "(11) 98765-4321", as printed for customers. */
    public function formattedPhone(): ?string
    {
        if ($this->phone === null) {
            return null;
        }

        $local = substr($this->phone, 2);
        $split = strlen($local) === 9 ? 5 : 4;

        return sprintf('(%s) %s-%s', substr($this->phone, 0, 2), substr($local, 0, $split), substr($local, $split));
    }

    /**
     * Slugs identify a workshop in URLs and logs, so two shops with the same name get
     * "auto-center", "auto-center-2"... The unique index is the last line of defence.
     */
    public static function uniqueSlugFor(string $name): string
    {
        $base = Str::limit(Str::slug($name) ?: 'oficina', 120, '');
        $slug = $base;

        for ($suffix = 2; static::query()->where('slug', $slug)->exists(); $suffix++) {
            $slug = "{$base}-{$suffix}";
        }

        return $slug;
    }
}
