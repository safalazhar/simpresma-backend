<?php

namespace Database\Seeders;

use App\Models\Prodi;
use App\Models\Role;
use App\Models\User;
use App\Models\VerifikatorProdi;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DummyUserSeeder extends Seeder
{
    public function run(): void
    {
        $prodiSI = Prodi::where('singkatan', 'SI')->first();
        $prodiTI = Prodi::where('singkatan', 'TI')->first();
        $prodiIF = Prodi::where('singkatan', 'IF')->first();

        $roles = Role::pluck('id', 'name');
        $password = Hash::make('password');

        // Primary demo accounts matching simpresma-fe SimpresmaMockAccess.ts
        $wadekFasilkom = $this->upsertUser(
            email: 'wadek@fasilkom.unej.ac.id',
            attributes: ['nim_nip' => 'NIP.198001012005011001', 'nama' => 'Wakil Dekan FASILKOM', 'no_whatsapp' => '081200000001'],
            roleNames: ['wadek'],
            roleIds: [$roles['wadek']]
        );

        $this->upsertUser(
            email: 'mahasiswa@fasilkom.unej.ac.id',
            attributes: ['nim_nip' => '242410101079', 'nama' => 'Chelsea Brilliant Syah Putra', 'prodi_id' => $prodiSI->id, 'no_whatsapp' => '081234567890'],
            roleNames: ['mahasiswa'],
            roleIds: [$roles['mahasiswa']]
        );

        // Additional demo students from simpresma-fe SimpresmaShared.tsx
        $demoStudents = [
            ['andi.setiawan@fasilkom.unej.ac.id', '242410101055', 'Andi Setiawan', $prodiTI->id, '081234567801'],
            ['rina.wulandari@fasilkom.unej.ac.id', '242410101032', 'Rina Wulandari', $prodiIF->id, '081234567802'],
            ['budi.pratama@fasilkom.unej.ac.id', '242410101021', 'Budi Pratama', $prodiSI->id, '081234567803'],
            ['siti.aulia@fasilkom.unej.ac.id', '242410101088', 'Siti Aulia Rahma', $prodiTI->id, '081234567804'],
            ['fajar.ramadhan@fasilkom.unej.ac.id', '242410101091', 'Fajar Ramadhan', $prodiIF->id, '081234567805'],
            ['nabila.putri@fasilkom.unej.ac.id', '242410101095', 'Nabila Putri Maharani', $prodiSI->id, '081234567806'],
        ];

        foreach ($demoStudents as [$email, $nim, $nama, $prodiId, $wa]) {
            $this->upsertUser(
                email: $email,
                attributes: ['nim_nip' => $nim, 'nama' => $nama, 'prodi_id' => $prodiId, 'no_whatsapp' => $wa],
                roleNames: ['mahasiswa'],
                roleIds: [$roles['mahasiswa']]
            );
        }

        // Staff accounts from SimpresmaMockAccess.ts
        $verifSI = $this->upsertUser(
            email: 'verifikator.si@fasilkom.unej.ac.id',
            attributes: ['nim_nip' => 'NIP.198501012010121000', 'nama' => 'Dosen Verifikator Sistem Informasi', 'prodi_id' => $prodiSI->id, 'no_whatsapp' => '081222200011'],
            roleNames: ['verifikator'],
            roleIds: [$roles['verifikator']],
            password: $password
        );
        VerifikatorProdi::firstOrCreate(
            ['user_id' => $verifSI->id, 'prodi_id' => $prodiSI->id],
            ['assigned_by' => $wadekFasilkom->id, 'is_active' => 1]
        );

        $verifTI = $this->upsertUser(
            email: 'verifikator.ti@fasilkom.unej.ac.id',
            attributes: ['nim_nip' => 'NIP.198501012010121001', 'nama' => 'Dosen Verifikator Teknologi Informasi', 'prodi_id' => $prodiTI->id, 'no_whatsapp' => '081222200010'],
            roleNames: ['verifikator'],
            roleIds: [$roles['verifikator']],
            password: $password
        );
        VerifikatorProdi::firstOrCreate(
            ['user_id' => $verifTI->id, 'prodi_id' => $prodiTI->id],
            ['assigned_by' => $wadekFasilkom->id, 'is_active' => 1]
        );

        $verifIF = $this->upsertUser(
            email: 'verifikator.if@fasilkom.unej.ac.id',
            attributes: ['nim_nip' => 'NIP.198501012010121002', 'nama' => 'Dosen Verifikator Informatika', 'prodi_id' => $prodiIF->id, 'no_whatsapp' => '081222200012'],
            roleNames: ['verifikator'],
            roleIds: [$roles['verifikator']],
            password: $password
        );
        VerifikatorProdi::firstOrCreate(
            ['user_id' => $verifIF->id, 'prodi_id' => $prodiIF->id],
            ['assigned_by' => $wadekFasilkom->id, 'is_active' => 1]
        );

        $this->upsertUser(
            email: 'tendik@fasilkom.unej.ac.id',
            attributes: ['nim_nip' => 'NIP.198705152014042001', 'nama' => 'Tendik FASILKOM', 'no_whatsapp' => '081333300010'],
            roleNames: ['tendik'],
            roleIds: [$roles['tendik']],
            password: $password
        );

        $this->upsertUser(
            email: 'kaprodi.si@fasilkom.unej.ac.id',
            attributes: ['nim_nip' => 'NIP.198203102008121001', 'nama' => 'Kaprodi Sistem Informasi', 'prodi_id' => $prodiSI->id, 'no_whatsapp' => '081555500001'],
            roleNames: ['kaprodi'],
            roleIds: [$roles['kaprodi']],
            password: $password
        );

        $this->upsertUser(
            email: 'kaprodi.ti@fasilkom.unej.ac.id',
            attributes: ['nim_nip' => 'NIP.198304112009121002', 'nama' => 'Kaprodi Teknologi Informasi', 'prodi_id' => $prodiTI->id, 'no_whatsapp' => '081555500002'],
            roleNames: ['kaprodi'],
            roleIds: [$roles['kaprodi']],
            password: $password
        );

        $this->upsertUser(
            email: 'kaprodi.if@fasilkom.unej.ac.id',
            attributes: ['nim_nip' => 'NIP.198405122010121003', 'nama' => 'Kaprodi Informatika', 'prodi_id' => $prodiIF->id, 'no_whatsapp' => '081555500003'],
            roleNames: ['kaprodi'],
            roleIds: [$roles['kaprodi']],
            password: $password
        );

        // Additional per-prodi student accounts
        $this->upsertUser('mhs.si@fasilkom.unej.ac.id', ['nim_nip' => '220210101001', 'nama' => 'Mahasiswa SI', 'prodi_id' => $prodiSI->id, 'no_whatsapp' => '08111110001'], ['mahasiswa'], [$roles['mahasiswa']], $password);
        $this->upsertUser('mhs.ti@fasilkom.unej.ac.id', ['nim_nip' => '220210201001', 'nama' => 'Mahasiswa TI', 'prodi_id' => $prodiTI->id, 'no_whatsapp' => '08111110002'], ['mahasiswa'], [$roles['mahasiswa']], $password);
        $this->upsertUser('mhs.if@fasilkom.unej.ac.id', ['nim_nip' => '220210301001', 'nama' => 'Mahasiswa IF', 'prodi_id' => $prodiIF->id, 'no_whatsapp' => '08111110003'], ['mahasiswa'], [$roles['mahasiswa']], $password);
    }

    private function upsertUser(
        string $email,
        array $attributes,
        array $roleNames,
        array $roleIds,
        ?string $password = null
    ): User {
        $user = User::firstOrCreate(
            ['email' => $email],
            array_merge($attributes, [
                'password' => $password ?? Hash::make('password'),
                'role' => $roleNames,
                'active_role' => $roleNames[0],
            ])
        );

        if (empty($user->role)) {
            $user->update(['role' => $roleNames, 'active_role' => $roleNames[0]]);
        }

        $user->roles()->syncWithoutDetaching($roleIds);

        return $user;
    }
}
