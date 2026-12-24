<?php

namespace Database\Seeders;

use App\Enums\CompanyRole;
use App\Enums\PaymentMethod;
use App\Enums\ServiceOrderStatus;
use App\Models\Appointment;
use App\Models\Barber;
use App\Models\CommissionRule;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Services\AppointmentService;
use App\Services\CommissionService;
use App\Services\ServiceOrderService;
use App\Support\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $company = Company::query()->firstOrCreate(
            ['slug' => 'barbearia-demo'],
            [
                'name' => 'Barbearia Demo',
                'email' => 'contato@barbearia-demo.test',
                'phone' => '(11) 99999-1234',
                'timezone' => 'America/Sao_Paulo',
            ],
        );

        $owner = User::query()->firstOrCreate(
            ['email' => 'demo@barberhub.test'],
            [
                'name' => 'Proprietário Demo',
                'password' => Hash::make('Demo@Barbearia#2026'),
            ],
        );

        if (! $owner->belongsToCompany($company)) {
            $company->memberships()->create([
                'user_id' => $owner->getKey(),
                'role' => CompanyRole::Owner,
            ]);
        }

        $barberUser = User::query()->firstOrCreate(
            ['email' => 'barbeiro@barberhub.test'],
            [
                'name' => 'Carlos Barbeiro',
                'password' => Hash::make('Barbeiro@123456'),
            ],
        );

        $company->memberships()->firstOrCreate(
            ['user_id' => $barberUser->getKey()],
            ['role' => CompanyRole::Barber],
        );

        app(TenantContext::class)->run($company, function () use ($company, $barberUser): void {
            $rafael = Barber::query()->firstOrCreate(
                ['company_id' => $company->getKey(), 'name' => 'Rafael Almeida'],
                ['email' => 'rafael@barbearia-demo.test', 'phone' => '(11) 98888-1111', 'is_active' => true],
            );

            if ($rafael->user_id === null && $barberUser->barberIn($company) === null) {
                $rafael->forceFill(['user_id' => $barberUser->getKey()])->save();
            }

            $bruno = Barber::query()->firstOrCreate(
                ['company_id' => $company->getKey(), 'name' => 'Bruno Costa'],
                ['email' => 'bruno@barbearia-demo.test', 'phone' => '(11) 98888-2222', 'is_active' => true],
            );

            $lucas = Customer::query()->firstOrCreate(
                ['company_id' => $company->getKey(), 'name' => 'Lucas Pereira'],
                ['phone' => '(11) 97777-1111', 'email' => 'lucas@example.com', 'notes' => 'Cliente de demonstração.', 'is_active' => true],
            );

            $mariana = Customer::query()->firstOrCreate(
                ['company_id' => $company->getKey(), 'name' => 'Mariana Lima'],
                ['phone' => '(11) 97777-2222', 'email' => 'mariana@example.com', 'notes' => null, 'is_active' => true],
            );

            $pedro = Customer::query()->firstOrCreate(
                ['company_id' => $company->getKey(), 'name' => 'Pedro Santos'],
                ['phone' => '(11) 97777-3333', 'email' => null, 'notes' => 'Prefere atendimento no fim da tarde.', 'is_active' => true],
            );

            $corte = Service::query()->firstOrCreate(
                ['company_id' => $company->getKey(), 'name' => 'Corte Clássico'],
                ['description' => 'Corte na tesoura ou máquina com finalização.', 'price' => '45.00', 'duration_minutes' => 30, 'is_active' => true],
            );

            $barba = Service::query()->firstOrCreate(
                ['company_id' => $company->getKey(), 'name' => 'Barba Completa'],
                ['description' => 'Barba desenhada com toalha quente.', 'price' => '35.00', 'duration_minutes' => 30, 'is_active' => true],
            );

            $combo = Service::query()->firstOrCreate(
                ['company_id' => $company->getKey(), 'name' => 'Corte + Barba'],
                ['description' => 'Combo completo de corte e barba.', 'price' => '70.00', 'duration_minutes' => 60, 'is_active' => true],
            );

            CommissionRule::query()->firstOrCreate(
                ['barber_id' => null],
                ['percentage' => '40.00', 'is_active' => true],
            );

            CommissionRule::query()->firstOrCreate(
                ['barber_id' => $rafael->getKey()],
                ['percentage' => '50.00', 'is_active' => true],
            );

            if (! Appointment::query()->exists()) {
                $timezone = $company->timezone ?: (string) config('app.timezone');
                $appointments = app(AppointmentService::class);

                // Agendamento futuro próximo (pronto para concluir no Caixa).
                $appointments->create([
                    'barber_id' => $rafael->getKey(),
                    'customer_id' => $pedro->getKey(),
                    'service_id' => $combo->getKey(),
                    'starts_at' => now($timezone)->addMinutes(30)->format('Y-m-d\TH:i'),
                    'notes' => 'Agendamento de demonstração pronto para conclusão no Caixa.',
                ]);

                // Agendamentos futuros para a Agenda/Dashboard.
                $appointments->create([
                    'barber_id' => $rafael->getKey(),
                    'customer_id' => $lucas->getKey(),
                    'service_id' => $corte->getKey(),
                    'starts_at' => now($timezone)->addDay()->setTime(10, 0)->format('Y-m-d\TH:i'),
                    'notes' => null,
                ]);

                $appointments->create([
                    'barber_id' => $bruno->getKey(),
                    'customer_id' => $mariana->getKey(),
                    'service_id' => $barba->getKey(),
                    'starts_at' => now($timezone)->addDay()->setTime(14, 0)->format('Y-m-d\TH:i'),
                    'notes' => null,
                ]);
            }

            if (! ServiceOrder::query()->exists()) {
                $orders = app(ServiceOrderService::class);

                $orders->createWalkIn([
                    'barber_id' => $rafael->getKey(),
                    'customer_id' => $lucas->getKey(),
                    'service_id' => $corte->getKey(),
                    'payments' => [['method' => PaymentMethod::Pix->value, 'amount' => '45.00']],
                    'notes' => 'Pagamento via Pix (demonstração).',
                ]);

                $orders->createWalkIn([
                    'barber_id' => $bruno->getKey(),
                    'customer_id' => $mariana->getKey(),
                    'service_id' => $barba->getKey(),
                    'payments' => [['method' => PaymentMethod::Cash->value, 'amount' => '35.00']],
                    'notes' => 'Pagamento em dinheiro (demonstração).',
                ]);

                $orders->createWalkIn([
                    'barber_id' => $rafael->getKey(),
                    'customer_id' => $pedro->getKey(),
                    'service_id' => $combo->getKey(),
                    'payments' => [
                        ['method' => PaymentMethod::CreditCard->value, 'amount' => '40.00'],
                        ['method' => PaymentMethod::DebitCard->value, 'amount' => '30.00'],
                    ],
                    'notes' => 'Pagamento dividido entre crédito e débito (demonstração).',
                ]);
            }

            // Garante comissões de demonstração para atendimentos existentes (idempotente).
            $commissionService = app(CommissionService::class);
            foreach (ServiceOrder::query()->where('status', ServiceOrderStatus::Paid)->with('items')->get() as $order) {
                $commissionService->generateForOrder($order);
            }
        });
    }
}
