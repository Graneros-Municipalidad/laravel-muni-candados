<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Muni\Demo\EntornoDeDemo;

class OtroSeeder extends Seeder
{
    public function run(): void
    {
        if (! EntornoDeDemo::permiteCredencialesConocidas()) {
            return;
        }

        User::updateOrCreate(['email' => 'demo@example.test'], ['password' => Hash::make('password')]);
    }
}
