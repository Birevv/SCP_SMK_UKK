<?php

namespace Tests\Feature;

use App\Filament\Resources\Dudis\DudiResource;
use App\Filament\Resources\Dudis\Pages\EditDudi;
use App\Models\Dudi;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class EditPaginationRedirectTest extends TestCase
{
    use RefreshDatabase;

    protected function createSuperAdmin(): User
    {
        $role = Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);

        $user = User::create([
            'role_id' => $role->id,
            'full_name' => 'Super Admin Pagination',
            'username' => 'admin_pagination',
            'identity_number' => 'admin_pagination',
            'password' => Hash::make('password'),
            'status' => 'Aktif',
        ]);
        $user->assignRole($role);

        return $user;
    }

    public function test_edit_page_preserves_pagination_and_query_string_on_save(): void
    {
        $admin = $this->createSuperAdmin();
        $dudi = Dudi::create([
            'name' => 'PT Uji Pagination 10',
            'contact_person' => 'Admin',
            'is_active' => true,
        ]);

        $indexUrl = DudiResource::getUrl('index');
        $paginatedUrl = $indexUrl.'?page=10&tableSearch=bmt';

        $this->actingAs($admin);

        Livewire::test(EditDudi::class, ['record' => $dudi->getRouteKey()])
            ->set('previousUrl', $paginatedUrl)
            ->fillForm([
                'name' => 'PT Uji Pagination 10 Updated',
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect($paginatedUrl);
    }

    public function test_edit_page_falls_back_to_index_url_when_previous_url_is_unrelated_or_external(): void
    {
        $admin = $this->createSuperAdmin();
        $dudi = Dudi::create([
            'name' => 'PT Uji Fallback',
            'contact_person' => 'Admin',
            'is_active' => true,
        ]);

        $indexUrl = DudiResource::getUrl('index');

        $this->actingAs($admin);

        // External host must never be redirected to
        Livewire::test(EditDudi::class, ['record' => $dudi->getRouteKey()])
            ->set('previousUrl', 'https://evil.example.com/app/dudis?page=10')
            ->fillForm([
                'name' => 'PT Uji Fallback Updated',
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect($indexUrl);
    }
}
