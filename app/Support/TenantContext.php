<?php

namespace App\Support;

use App\Models\Company;
use Closure;

class TenantContext
{
    private ?Company $company = null;

    /**
     * Uso interno/confiável apenas (middleware/policy devem validar membership).
     * Para execução pontual, prefira run().
     */
    public function setCompany(?Company $company): void
    {
        $this->company = $company;
    }

    public function company(): ?Company
    {
        return $this->company;
    }

    public function id(): ?int
    {
        return $this->company?->getKey();
    }

    public function hasCompany(): bool
    {
        return $this->company !== null;
    }

    public function clear(): void
    {
        $this->company = null;
    }

    /**
     * Run a callback inside the given tenant context.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public function run(Company $company, Closure $callback): mixed
    {
        $previous = $this->company;
        $this->company = $company;

        try {
            return $callback();
        } finally {
            $this->company = $previous;
        }
    }
}
