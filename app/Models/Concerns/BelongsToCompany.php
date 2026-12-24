<?php

namespace App\Models\Concerns;

use App\Models\Company;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope('company', function (Builder $builder): void {
            $context = app(TenantContext::class);

            if ($context->hasCompany()) {
                $builder->where(
                    $builder->qualifyColumn('company_id'),
                    $context->id(),
                );

                return;
            }

            $builder->whereRaw('1 = 0');
        });

        static::creating(function (Model $model): void {
            $context = app(TenantContext::class);

            if (! $context->hasCompany()) {
                throw new LogicException('Não é possível criar um registro de empresa sem contexto de tenant ativo.');
            }

            $companyId = $model->getAttribute('company_id');

            if ($companyId !== null && (int) $companyId !== $context->id()) {
                throw new LogicException('Não é possível criar um registro em uma empresa diferente do contexto ativo.');
            }

            $model->setAttribute('company_id', $context->id());
        });

        static::updating(function (Model $model): void {
            $context = app(TenantContext::class);

            if (! $context->hasCompany()) {
                throw new LogicException('Não é possível atualizar um registro de empresa sem contexto de tenant ativo.');
            }

            $originalCompanyId = (int) $model->getOriginal('company_id');
            $currentCompanyId = $model->getAttribute('company_id');

            if ($originalCompanyId !== $context->id()
                || ($currentCompanyId !== null && (int) $currentCompanyId !== $context->id())) {
                throw new LogicException('Não é possível alterar a empresa de um registro existente.');
            }

            $model->setAttribute('company_id', $context->id());
        });
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Primitiva administrativa: ignora o escopo global. Use somente após
     * autorização explícita (ex.: Policy) ou em código interno confiável.
     *
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeForCompany(Builder $query, Company|int $company): Builder
    {
        $companyId = $company instanceof Company ? $company->getKey() : $company;

        return $query->withoutGlobalScope('company')
            ->where($query->qualifyColumn('company_id'), $companyId);
    }
}
