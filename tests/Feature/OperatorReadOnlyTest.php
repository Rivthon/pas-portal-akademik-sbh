<?php

namespace Tests\Feature;

use App\Models\Mahasiswa;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OperatorReadOnlyTest extends TestCase
{
    use DatabaseTransactions;

    public function test_uppercase_operator_cannot_see_or_use_reset_and_curriculum_actions_even_with_extra_permissions(): void
    {
        $role = Role::findByName('Operator', 'web');
        $user = User::factory()->create();
        $user->assignRole($role);
        $role->update(['name' => 'OPERATOR']);
        $user->givePermissionTo(['mahasiswa-list', 'mahasiswa-edit', 'kurikulum-list', 'mahasiswa-reset-password', 'kurikulum-create']);

        $student = Mahasiswa::firstOrFail();
        $this->actingAs($user->fresh())
            ->withSession(['_token' => 'operator-test'])->withHeader('X-CSRF-TOKEN', 'operator-test');
        $this->getJson(route('admin.mahasiswa.index', ['search' => $student->nim]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertJsonStructure(['html'])->assertDontSee('Reset Password')
            ->assertDontSee('status-dropdown')->assertSee($student->nim);
        $this->get(route('admin.mahasiswa.index'))->assertOk()->assertDontSee('Terapkan Status Massal');
        $newStatus = $student->status_mhs === 'cuti' ? 'aktif' : 'cuti';
        $this->putJson(route('admin.mahasiswa.updateStatus', $student->mahasiswa_id), ['status_mhs' => $newStatus])->assertForbidden();
        $this->postJson(route('admin.mahasiswa.bulkUpdateStatus'), ['status_mhs' => $newStatus])->assertForbidden();
        $this->assertSame($student->status_mhs, $student->fresh()->status_mhs);
        $this->get(route('admin.kurikulum.index'))->assertOk()->assertDontSee('Form Tambah Multiple Mata Kuliah');
        $this->get(route('admin.kurikulum.create'))->assertForbidden();
        $this->postJson(route('admin.resetPassword', $student->mahasiswa_id))->assertForbidden();
        $this->postJson(route('admin.kurikulum.store'))->assertForbidden();
        $this->postJson(route('admin.kurikulum.storeMultiple'))->assertForbidden();
    }

    public function test_reset_button_requires_permission_for_non_operator(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('mahasiswa-list');
        $student = Mahasiswa::firstOrFail();
        $url = route('admin.mahasiswa.index', ['search' => $student->nim]);
        $headers = ['X-Requested-With' => 'XMLHttpRequest'];

        $this->actingAs($user)->getJson($url, $headers)->assertOk()->assertDontSee('Reset Password')->assertDontSee('status-dropdown');
        $user->givePermissionTo(['mahasiswa-reset-password', 'mahasiswa-edit']);
        $this->actingAs($user->fresh())->getJson($url, $headers)->assertOk()->assertSee('Reset Password')->assertSee('status-dropdown');
    }
}
