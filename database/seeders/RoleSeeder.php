<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $data = [
            ['name' => 'mahasiswa', 'display_name' => 'Mahasiswa'],
            ['name' => 'verifikator', 'display_name' => 'Tim Verifikator'],
            ['name' => 'tendik', 'display_name' => 'Tenaga Kependidikan'],
            ['name' => 'wadek', 'display_name' => 'Wakil Dekan'],
            ['name' => 'kaprodi', 'display_name' => 'Kepala Program Studi'],
            ['name' => 'admin', 'display_name' => 'Administrator'],
        ];

        foreach ($data as $row) {
            Role::firstOrCreate(['name' => $row['name']], $row);
        }
    }
}
