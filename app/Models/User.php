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
use Laravel\Sanctum\HasApiTokens;

/**
 * @property int $id
 * @property int $workshop_id
 * @property WorkshopRole $role
 * @property string $name
 * @property string|null $username sign-in alternative to the e-mail; unique without regard to case
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property Carbon|null $deactivated_at
 * @property string $password
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Workshop $workshop
 *
 * API tokens belong to the owner who issued them and die with that role: demoting
 * or deactivating the owner revokes every token they issued.
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use Auditable, HasApiTokens, HasFactory, Notifiable;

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

        static::updated(function (User $user): void {
            $demoted = $user->wasChanged('role') && $user->role !== WorkshopRole::Owner;
            $deactivated = $user->wasChanged('deactivated_at') && $user->deactivated_at !== null;

            if ($demoted || $deactivated) {
                $user->tokens()->delete();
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
