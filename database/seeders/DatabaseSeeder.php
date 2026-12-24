<?php

namespace Database\Seeders;

use App\Actions\Companies\CreateCompany;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $owner = User::query()->firstOrCreate(
            ['email' => 'owner@barberhub.test'],
            [
                'name' => 'Proprietário Demo',
                'password' => Hash::make('password'),
            ],
        );

        if (! $owner->memberships()->exists()) {
            app(CreateCompany::class)->handle($owner, 'Barbearia Central', [
                'email' => 'contato@barbearia-central.test',
                'phone' => '(11) 99999-0000',
            ]);
        }

        $this->call(DemoSeeder::class);
    }
}
