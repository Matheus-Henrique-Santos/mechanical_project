<?php

namespace App\Models;

use App\Audit\Auditable;
use App\Enums\ContactChannel;
use App\Enums\CustomerType;
use App\Support\Cnpj;
use App\Support\Cpf;
use App\Tenancy\BelongsToWorkshop;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $workshop_id
 * @property CustomerType $type
 * @property string $name
 * @property string|null $document normalized CPF or CNPJ
 * @property string|null $phone digits only, with area code
 * @property string|null $email
 * @property ContactChannel $preferred_channel
 * @property string|null $notes
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use Auditable, BelongsToWorkshop, HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = ['preferred_channel' => 'email'];

    protected $fillable = ['type', 'name', 'document', 'phone', 'email', 'preferred_channel', 'notes'];

    /**
     * @return HasMany<Vehicle, $this>
     */
    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }

    public function formattedDocument(): ?string
    {
        if ($this->document === null) {
            return null;
        }

        return $this->type === CustomerType::Individual
            ? Cpf::tryFrom($this->document)?->formatted()
            : Cnpj::tryFrom($this->document)?->formatted();
    }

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
     * Matches name, document or the plate of one of the customer's vehicles, the three
     * things a front desk types when a customer walks in.
     *
     * @param  Builder<Customer>  $query
     */
    public function scopeSearch(Builder $query, string $term): void
    {
        $term = trim($term);

        if ($term === '') {
            return;
        }

        $compact = strtoupper((string) preg_replace('/[\s.\/\-]/', '', $term));

        $query->where(function (Builder $query) use ($term, $compact): void {
            $query->whereLike('name', "%{$term}%");

            if ($compact !== '') {
                $query->orWhereLike('document', "{$compact}%")
                    ->orWhereHas('vehicles', fn (Builder $vehicles) => $vehicles->where(fn (Builder $plates) => $plates
                        ->whereLike('plate', "%{$compact}%")
                        ->orWhereLike('plate_key', "%{$compact}%")));
            }
        });
    }

    /**
     * CPF/CNPJ is personal data: the log says it changed, never its value.
     *
     * @return list<string>
     */
    public function auditRedact(): array
    {
        return ['document'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CustomerType::class,
            'preferred_channel' => ContactChannel::class,
        ];
    }
}
