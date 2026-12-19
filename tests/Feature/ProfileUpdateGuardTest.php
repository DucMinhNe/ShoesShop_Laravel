<?php

namespace Tests\Feature;

use App\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProfileUpdateGuardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password')->nullable();
            $table->string('photo')->nullable();
            $table->string('role')->default('user');
            $table->string('status')->default('active');
            $table->rememberToken();
            $table->timestamps();
        });
    }

    private function createUser(string $email, string $role = 'user'): User
    {
        return User::create([
            'name' => 'Original Name',
            'email' => $email,
            'password' => bcrypt('secret'),
            'role' => $role,
            'status' => 'active',
        ]);
    }

    public function test_user_cannot_update_another_users_profile(): void
    {
        $owner = $this->createUser('owner-profile@example.com');
        $attacker = $this->createUser('attacker-profile@example.com');

        $this->actingAs($attacker)->withSession(['user' => $attacker->id]);

        $response = $this->post(route('user-profile-update', $owner->id), [
            'name' => 'Hacked Name',
            'role' => 'admin',
            'status' => 'inactive',
        ]);

        $response->assertStatus(403);

        $fresh = $owner->fresh();
        $this->assertSame('Original Name', $fresh->name);
        $this->assertSame('user', $fresh->role);
        $this->assertSame('active', $fresh->status);
    }

    public function test_user_cannot_escalate_own_role_or_status_via_profile_update(): void
    {
        $user = $this->createUser('self-escalate@example.com');

        $this->actingAs($user)->withSession(['user' => $user->id]);

        $response = $this->post(route('user-profile-update', $user->id), [
            'name' => 'Legit New Name',
            'role' => 'admin',
            'status' => 'inactive',
            'password' => 'plaintext-injected',
        ]);

        $response->assertOk()->assertJsonStructure(['success']);

        $fresh = $user->fresh();
        $this->assertSame('Legit New Name', $fresh->name);
        $this->assertSame('user', $fresh->role);
        $this->assertSame('active', $fresh->status);
        $this->assertTrue(password_verify('secret', $fresh->password));
    }

    public function test_owner_can_update_own_name(): void
    {
        $user = $this->createUser('owner-ok-profile@example.com');

        $this->actingAs($user)->withSession(['user' => $user->id]);

        $response = $this->post(route('user-profile-update', $user->id), [
            'name' => 'Updated Name',
        ]);

        $response->assertOk()->assertJsonStructure(['success']);
        $this->assertSame('Updated Name', $user->fresh()->name);
    }
}
