<?php

namespace App\Models;

use App\Enums\BarberInvitationStatus;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BarberInvitation extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'barber_id',
        'email',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'pending',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => BarberInvitationStatus::class,
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Barber, $this>
     */
    public function barber(): BelongsTo
    {
        return $this->belongsTo(Barber::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function invitedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function isExpired(): bool
    {
        return $this->status === BarberInvitationStatus::Pending
            && $this->expires_at !== null
            && $this->expires_at->isPast();
    }

    public function statusLabel(): string
    {
        if ($this->isExpired()) {
            return 'Expirado';
        }

        return $this->status->label();
    }
}
