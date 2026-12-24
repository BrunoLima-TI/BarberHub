<?php

namespace App\Models;

use App\Enums\CompanyRole;
use Database\Factories\CompanyUserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Vínculo entre usuário e empresa com papel (membership).
 *
 * Não aplica escopo global de tenant porque a resolução da empresa ativa
 * precisa consultar os vínculos do usuário antes de haver contexto. Acesse
 * sempre via relações escopadas (Company::memberships()/User::memberships())
 * e valide o tenant nos módulos que consultarem memberships diretamente.
 */
class CompanyUser extends Model
{
    /** @use HasFactory<CompanyUserFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'role',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => CompanyRole::class,
        ];
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
