<?php

namespace App\Providers;

use App\Models\Appointment;
use App\Models\Barber;
use App\Models\Commission;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Policies\AppointmentPolicy;
use App\Policies\BarberPolicy;
use App\Policies\CommissionPolicy;
use App\Policies\CompanyPolicy;
use App\Policies\CustomerPolicy;
use App\Policies\ReportPolicy;
use App\Policies\ServiceOrderPolicy;
use App\Policies\ServicePolicy;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(TenantContext::class, fn (): TenantContext => new TenantContext);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Company::class, CompanyPolicy::class);
        Gate::policy(Barber::class, BarberPolicy::class);
        Gate::policy(Customer::class, CustomerPolicy::class);
        Gate::policy(Service::class, ServicePolicy::class);
        Gate::policy(Appointment::class, AppointmentPolicy::class);
        Gate::policy(ServiceOrder::class, ServiceOrderPolicy::class);
        Gate::policy(Commission::class, CommissionPolicy::class);
        Gate::define('view-reports', [ReportPolicy::class, 'viewAny']);

        if ($this->app->isProduction()) {
            URL::forceScheme('https');
            config(['session.secure' => true]);
        }
    }
}
