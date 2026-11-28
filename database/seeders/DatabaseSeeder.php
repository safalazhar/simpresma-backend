<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            ProdiSeeder::class,
            TingkatanLombaSeeder::class,
            TahapanLombaSeeder::class,
            BidangLombaSeeder::class,
            MataKuliahSeeder::class,
            BidangMataKuliahSeeder::class,
            MatriksKonversiSeeder::class,
            DummyUserSeeder::class,
        ]);

        if (!app()->runningUnitTests()) {
            $this->call(DemoPengajuanSeeder::class);
        }
    }
}
