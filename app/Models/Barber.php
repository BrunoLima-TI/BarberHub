<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Database\Factories\BarberFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Barber extends Model
{
    /** @use HasFactory<BarberFactory> */
    use BelongsToCompany, HasFactory;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'is_active',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<BarberInvitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(BarberInvitation::class);
    }

    /**
     * @return HasOne<BarberInvitation, $this>
     */
    public function latestInvitation(): HasOne
    {
        return $this->hasOne(BarberInvitation::class)->latestOfMany('id');
    }
}
