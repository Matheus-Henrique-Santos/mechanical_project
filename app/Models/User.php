<?php

namespace App\Models;

use App\Audit\Auditable;
use App\Enums\WorkshopRole;
use App\Tenancy\Exceptions\TenancyViolation;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $workshop_id
 * @property WorkshopRole $role
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property Carbon|null $deactivated_at
 * @property string $password
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Workshop $workshop
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use Auditable, HasFactory, Notifiable;

    /** workshop_id and role are never taken from user input: they are set by the code that creates the user. */
    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    /**
     * Mirrors the column default, so a freshly created user answers isActive() without a reload.
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['deactivated_at' => null];

    protected static function booted(): void
    {
        static::updating(function (User $user): void {
            if ($user->isDirty('workshop_id')) {
                throw TenancyViolation::tenantChange(User::class);
            }
        });
    }

    /**
     * @return BelongsTo<Workshop, $this>
     */
    public function workshop(): BelongsTo
    {
        return $this->belongsTo(Workshop::class);
    }

    public function isActive(): bool
    {
        return $this->deactivated_at === null;
    }

    public function isOwner(): bool
    {
        return $this->role === WorkshopRole::Owner;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'password' => 'hashed',
            'role' => WorkshopRole::class,
        ];
    }
}
