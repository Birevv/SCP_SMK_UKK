<?php

namespace App\Services;

use App\Models\Dudi;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DudiAccountService
{
    public const DEFAULT_PASSWORD = 'password';

    public const INDUSTRY_MENTOR_ROLE = 'Pembimbing Industri';

    protected ?Role $cachedIndustryRole = null;

    protected ?string $cachedDefaultPasswordHash = null;

    protected function getIndustryMentorRole(): Role
    {
        if ($this->cachedIndustryRole === null) {
            $this->cachedIndustryRole = Role::firstOrCreate(
                ['name' => self::INDUSTRY_MENTOR_ROLE, 'guard_name' => 'web']
            );
        }

        return $this->cachedIndustryRole;
    }

    protected function getDefaultPasswordHash(): string
    {
        if ($this->cachedDefaultPasswordHash === null) {
            $this->cachedDefaultPasswordHash = Hash::make(self::DEFAULT_PASSWORD);
        }

        return $this->cachedDefaultPasswordHash;
    }

    public function buildBaseSlug(string $dudiName, ?string $dudiCode = null): string
    {
        $source = filled($dudiCode) ? $dudiCode : $dudiName;
        $base = Str::slug(trim($source), '_');

        if ($base === '') {
            $base = 'industri';
        }

        return Str::limit($base, 45, '');
    }

    /**
     * Membuat username unik dari kode/nama DUDI dalam format slug tanpa spasi.
     */
    public function generateUniqueUsername(string $dudiName, ?string $dudiCode = null): string
    {
        $base = $this->buildBaseSlug($dudiName, $dudiCode);
        $candidate = $base;
        $suffix = 2;

        while (User::withTrashed()->where('username', $candidate)->exists()) {
            $candidate = Str::limit($base, 40, '').'_'.$suffix;
            $suffix++;
        }

        return $candidate;
    }

    /**
     * Memastikan DUDI memiliki akun login dengan role Pembimbing Industri.
     * Jika belum ada, otomatis dibuat dengan username slug PT dan password default 'password' (hashed).
     *
     * @return array{user: User, created: bool, default_password: ?string}
     */
    public function ensureIndustryMentorAccount(Dudi $dudi, ?string $mentorName = null): array
    {
        if ($dudi->industry_mentor_user_id) {
            $existing = User::withTrashed()->find($dudi->industry_mentor_user_id);
            if ($existing) {
                if ($existing->trashed()) {
                    $existing->restore();
                }

                return [
                    'user' => $existing,
                    'created' => false,
                    'default_password' => null,
                ];
            }
        }

        $role = $this->getIndustryMentorRole();

        $cleanMentorName = is_string($mentorName) ? trim($mentorName) : '';
        if ($cleanMentorName === '' || preg_match('/^[\-\x{2013}\x{2014}_\.]+$/u', $cleanMentorName) === 1) {
            $cleanMentorName = '';
        }

        $cleanContactPerson = is_string($dudi->contact_person) ? trim($dudi->contact_person) : '';
        if ($cleanContactPerson === '' || preg_match('/^[\-\x{2013}\x{2014}_\.]+$/u', $cleanContactPerson) === 1) {
            $cleanContactPerson = '';
        }

        $displayName = $cleanMentorName !== ''
            ? $cleanMentorName
            : ($cleanContactPerson !== '' ? $cleanContactPerson : 'Admin');

        // Jika sudah ada akun Pembimbing Industri yatim (tidak terhubung ke DUDI mana pun) dengan base slug yang sama,
        // gunakan kembali akun tersebut agar username tidak terus bertambah (_2, _3, dst.)
        $baseSlug = $this->buildBaseSlug($dudi->name, $dudi->code);
        $reusableMentor = User::withTrashed()
            ->where('username', $baseSlug)
            ->first();

        if ($reusableMentor && $reusableMentor->isIndustryMentor()) {
            $linkedToOtherDudi = Dudi::where('industry_mentor_user_id', $reusableMentor->id)
                ->where('id', '!=', $dudi->id)
                ->exists();

            if (! $linkedToOtherDudi) {
                if ($reusableMentor->trashed()) {
                    $reusableMentor->restore();
                }

                $reusableMentor->update([
                    'full_name' => Str::limit($displayName, 120, ''),
                    'phone' => $dudi->phone ?: $reusableMentor->phone,
                    'status' => 'Aktif',
                ]);

                $dudi->update([
                    'industry_mentor_user_id' => $reusableMentor->id,
                ]);

                return [
                    'user' => $reusableMentor,
                    'created' => false,
                    'default_password' => null,
                ];
            }
        }

        $username = $this->generateUniqueUsername($dudi->name, $dudi->code);

        $user = User::create([
            'role_id' => $role->id,
            'full_name' => Str::limit($displayName, 120, ''),
            'username' => $username,
            'password' => $this->getDefaultPasswordHash(),
            'phone' => $dudi->phone,
            'status' => 'Aktif',
        ]);

        $user->assignRole($role);

        $dudi->update([
            'industry_mentor_user_id' => $user->id,
        ]);

        return [
            'user' => $user,
            'created' => true,
            'default_password' => self::DEFAULT_PASSWORD,
        ];
    }
}
