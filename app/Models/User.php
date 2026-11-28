<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'personal_id',
        'nim_nip',
        'nama',
        'email',
        'password',
        'role',
        'active_role',
        'prodi_id',
        'no_whatsapp',
        'telegram_chat_id',
        'telegram_connected_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => 'array',
            'telegram_connected_at' => 'datetime',
        ];
    }

    public function prodi(): BelongsTo
    {
        return $this->belongsTo(Prodi::class);
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles')
            ->withPivot('created_at');
    }

    public function roleHistories(): HasMany
    {
        return $this->hasMany(RoleHistory::class, 'user_id')->latest();
    }

    public function roleChangesMade(): HasMany
    {
        return $this->hasMany(RoleHistory::class, 'changed_by')->latest();
    }

    public function verifikatorProdis(): HasMany
    {
        return $this->hasMany(VerifikatorProdi::class);
    }

    public function pengajuans(): HasMany
    {
        return $this->hasMany(Pengajuan::class);
    }

    public function pengajuansVerified(): HasMany
    {
        return $this->hasMany(Pengajuan::class, 'verifikator_id');
    }

    public function pengajuansProcessed(): HasMany
    {
        return $this->hasMany(Pengajuan::class, 'tendik_id');
    }

    public function getRoleList(): array
    {
        $jsonRoles = array_map(fn ($r) => strtolower(trim((string) $r)), (array) ($this->role ?? []));
        if (!empty($jsonRoles)) {
            return array_values(array_unique(array_filter($jsonRoles)));
        }

        return $this->roles()->pluck('name')->map(fn ($r) => strtolower($r))->toArray();
    }

    public function getDisplayRoles(): array
    {
        return array_map(fn (string $r) => match (strtolower($r)) {
            'mahasiswa' => 'Mahasiswa',
            'verifikator' => 'Verifikator',
            'tendik' => 'Tendik',
            'wadek' => 'Wadek',
            'kaprodi' => 'Kaprodi',
            'admin' => 'Admin',
            default => ucfirst($r),
        }, $this->getRoleList());
    }

    public function resolveActiveRole(): string
    {
        $roles = $this->getRoleList();
        $active = $this->active_role ? strtolower($this->active_role) : null;

        if ($active && in_array($active, $roles, true)) {
            return $active;
        }

        return $roles[0] ?? 'mahasiswa';
    }

    public function hasRole(string $role): bool
    {
        $target = strtolower(trim($role));
        $roles = array_map(fn ($r) => strtolower((string) $r), (array) ($this->role ?? []));

        if (in_array($target, $roles, true)) {
            return true;
        }

        return $this->roles()->whereRaw('LOWER(name) = ?', [$target])->exists();
    }

    public function hasAnyRole(array $roles): bool
    {
        foreach ($roles as $r) {
            if ($this->hasRole($r)) {
                return true;
            }
        }

        return false;
    }

    public function assignRole(string $roleName, ?int $changedBy = null, ?string $notes = null): bool
    {
        $normalized = strtolower(trim($roleName));
        $currentRoles = array_map(fn ($r) => strtolower((string) $r), (array) ($this->role ?? []));

        if (!in_array($normalized, $currentRoles, true)) {
            $currentRoles[] = $normalized;
            $this->role = array_values(array_unique($currentRoles));
            if (!$this->active_role) {
                $this->active_role = $this->role[0];
            }
            $this->save();

            $roleModel = Role::where('name', $normalized)->first();
            if ($roleModel) {
                $this->roles()->syncWithoutDetaching([$roleModel->id]);
            }

            RoleHistory::create([
                'user_id' => $this->id,
                'action' => 'assign',
                'role_name' => $normalized,
                'changed_by' => $changedBy,
                'notes' => $notes,
            ]);

            return true;
        }

        return false;
    }

    public function revokeRole(string $roleName, ?int $changedBy = null, ?string $notes = null): bool
    {
        $normalized = strtolower(trim($roleName));
        $currentRoles = array_map(fn ($r) => strtolower((string) $r), (array) ($this->role ?? []));

        if (in_array($normalized, $currentRoles, true)) {
            if (count($currentRoles) <= 1) {
                throw new \InvalidArgumentException('User harus memiliki minimal 1 role aktif.');
            }

            if ($normalized === 'admin') {
                $otherAdminCount = User::where('id', '!=', $this->id)
                    ->whereJsonContains('role', 'admin')
                    ->count();

                if ($otherAdminCount === 0) {
                    throw new \InvalidArgumentException('Role admin tidak dapat dihapus karena ini adalah satu-satunya admin aktif di sistem.');
                }
            }

            $currentRoles = array_values(array_diff($currentRoles, [$normalized]));
            $this->role = $currentRoles;
            if (strtolower((string) $this->active_role) === $normalized) {
                $this->active_role = $currentRoles[0] ?? null;
            }
            $this->save();

            $roleModel = Role::where('name', $normalized)->first();
            if ($roleModel) {
                $this->roles()->detach($roleModel->id);
            }

            RoleHistory::create([
                'user_id' => $this->id,
                'action' => 'revoke',
                'role_name' => $normalized,
                'changed_by' => $changedBy,
                'notes' => $notes,
            ]);

            return true;
        }

        return false;
    }
}
