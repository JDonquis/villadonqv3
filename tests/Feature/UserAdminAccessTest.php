<?php

namespace Tests\Feature;

use App\Enums\UserTypeEnum;
use App\Models\Module;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UserAdminAccessTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private User $representative;

    private Module $module;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('type_users')->insertOrIgnore([
            ['id' => 1, 'name' => 'Administrador'],
            ['id' => 2, 'name' => 'Representante'],
            ['id' => 3, 'name' => 'Profesor'],
        ]);

        $this->admin = User::create([
            'type_user_id' => UserTypeEnum::Administrator->value,
            'ci' => 'ADMIN'.random_int(10000, 99999),
            'name' => 'Admin',
            'last_name' => 'Test',
            'email' => 'admin'.random_int(10000, 99999).'@example.test',
            'password' => bcrypt('secret'),
            'is_admin' => true,
        ]);

        $this->representative = User::create([
            'type_user_id' => UserTypeEnum::Representative->value,
            'ci' => 'REP'.random_int(10000, 99999),
            'name' => 'Representante',
            'last_name' => 'Test',
            'email' => 'rep'.random_int(10000, 99999).'@example.test',
            'password' => bcrypt('secret'),
        ]);

        $this->module = Module::create([
            'name' => 'Personal Test',
            'slug' => 'personal-test-'.random_int(10000, 99999),
            'icon' => 'mdi:test',
            'order' => 1,
        ]);
    }

    public function test_cannot_create_admin_with_representative_email_and_different_ci(): void
    {
        $response = $this->actingAs($this->admin)->post('/dashboard/personal', [
            'type_user_id' => UserTypeEnum::Administrator->value,
            'ci' => 'OTRA-CI-'.random_int(10000, 99999),
            'name' => 'Representante',
            'last_name' => 'Test',
            'email' => $this->representative->email,
            'is_admin' => false,
            'modules' => [$this->module->id],
        ]);

        $response->assertSessionHasErrors('ci');

        $message = (string) session('errors')->first('ci');
        $this->assertStringContainsString($this->representative->ci, $message);
        $this->assertSame(1, User::where('email', $this->representative->email)->count());
        $this->assertFalse((bool) $this->representative->fresh()->is_admin);
        $this->assertSame(0, $this->representative->modules()->count());
    }

    public function test_creating_admin_with_same_email_and_ci_grants_admin_access_without_duplicate(): void
    {
        $response = $this->actingAs($this->admin)->post('/dashboard/personal', [
            'type_user_id' => UserTypeEnum::Administrator->value,
            'ci' => $this->representative->ci,
            'name' => 'Representante',
            'last_name' => 'Test',
            'email' => $this->representative->email,
            'is_admin' => false,
            'modules' => [$this->module->id],
        ]);

        $response->assertRedirect(route('personal.index'));

        $user = $this->representative->fresh();

        $this->assertSame(1, User::where('email', $this->representative->email)->count());
        $this->assertSame(UserTypeEnum::Representative->value, (int) $user->type_user_id);
        $this->assertTrue($user->modules()->whereKey($this->module->id)->exists());
    }

    public function test_cannot_create_admin_with_existing_ci_and_different_email(): void
    {
        $response = $this->actingAs($this->admin)->post('/dashboard/personal', [
            'type_user_id' => UserTypeEnum::Administrator->value,
            'ci' => $this->representative->ci,
            'name' => 'Otro',
            'last_name' => 'Usuario',
            'email' => 'otro'.random_int(10000, 99999).'@example.test',
            'is_admin' => false,
            'modules' => [],
        ]);

        $response->assertSessionHasErrors('ci');

        $message = (string) session('errors')->first('ci');
        $this->assertStringContainsString($this->representative->email, $message);
    }
}
