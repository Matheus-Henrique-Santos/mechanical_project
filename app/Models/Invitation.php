<?php

namespace App\Models;

use App\Enums\WorkshopRole;
use App\Tenancy\BelongsToWorkshop;
use Database\Factories\InvitationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * An invitation for someone to join a workshop with a given role.
 *
 * The link sent by e-mail is a temporary signed URL (tamper-proof, expires with
 * the invitation); the row is what makes it revocable and single use.
 *
 * @property int $id
 * @property int $workshop_id
 * @property int|null $invited_by_id
 * @property string $email
 * @property WorkshopRole $role
 * @property Carbon $expires_at
 * @property Carbon|null $accepted_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read User|null $invitedBy
 */
class Invitation extends Model
{
    /** @use HasFactory<InvitationFactory> */
    use BelongsToWorkshop, HasFactory;

    public const VALID_FOR_DAYS = 7;

    protected $fillable = ['email', 'role', 'expires_at'];

    /**
     * @return BelongsTo<User, $this>
     */
    public function invitedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by_id');
    }

    public function isPending(): bool
    {
        return $this->accepted_at === null && $this->expires_at->isFuture();
    }

    public function acceptUrl(): string
    {
        return URL::temporarySignedRoute('invitations.accept', $this->expires_at, ['invitation' => $this->id]);
    }

    /**
     * @param  Builder<Invitation>  $query
     */
    public function scopePending(Builder $query): void
    {
        $query->whereNull('accepted_at')->where('expires_at', '>', now());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => WorkshopRole::class,
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }
}
