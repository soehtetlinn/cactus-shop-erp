<?php

namespace Tests\Feature;

use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\ProductVariants\ProductVariantResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([SettingsSeeder::class, RolesSeeder::class]);
        config(['services.google.client_id' => 'test-id', 'services.google.client_secret' => 'test-secret']);
    }

    private function userWithRole(string $role, string $status = User::ACTIVE): User
    {
        $user = User::factory()->create(['status' => $status]);
        $user->assignRole($role);

        return $user;
    }

    private function fakeGoogle(string $id, string $email, string $name = 'Someone'): void
    {
        $googleUser = (new SocialiteUser)->map(['id' => $id, 'email' => $email, 'name' => $name, 'avatar' => null]);
        $googleUser->setRaw(['email_verified' => true]);
        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->andReturn($googleUser);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    }

    public function test_user_without_role_or_pending_cannot_enter(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
        $this->actingAs($this->userWithRole('Viewer', User::PENDING))->get('/admin')->assertForbidden();
        $this->actingAs($this->userWithRole('Manager', User::DISABLED))->get('/admin')->assertForbidden();
    }

    public function test_viewer_can_read_but_not_create_or_manage_users(): void
    {
        $this->actingAs($this->userWithRole('Viewer'));
        $this->get('/admin')->assertOk();
        $this->get(ProductVariantResource::getUrl('index'))->assertOk();
        $this->get(ProductVariantResource::getUrl('create'))->assertForbidden();
        $this->get(UserResource::getUrl('index'))->assertForbidden();
    }

    public function test_staff_cannot_see_expenses_accountant_can(): void
    {
        $this->actingAs($this->userWithRole('Staff'))->get(ExpenseResource::getUrl('index'))->assertForbidden();
        $this->actingAs($this->userWithRole('Accountant'))->get(ExpenseResource::getUrl('index'))->assertOk();
    }

    public function test_admin_manages_users_and_approves_pending(): void
    {
        $pending = $this->userWithRole('Viewer', User::PENDING);
        $this->actingAs($this->userWithRole('Admin'));
        $this->get(UserResource::getUrl('index'))->assertOk()->assertSee($pending->email);

        $pending->approve('Staff');
        $this->assertTrue($pending->fresh()->hasRole('Staff'));
        $this->actingAs($pending->fresh())->get('/admin')->assertOk();
    }

    public function test_new_google_account_waits_for_approval(): void
    {
        $this->fakeGoogle('g-1', 'new.person@gmail.com', 'New Person');

        $this->get('/auth/google/callback')->assertRedirect(route('auth.pending'));
        $this->assertGuest();

        $user = User::where('email', 'new.person@gmail.com')->firstOrFail();
        $this->assertSame(User::PENDING, $user->status);
        $this->assertSame('g-1', $user->google_id);
        $this->assertTrue($user->hasRole('Viewer'));
        $this->get('/auth/pending')->assertOk()->assertSee('approve');
    }

    public function test_google_links_existing_user_by_email_and_signs_in(): void
    {
        $admin = $this->userWithRole('Admin');
        $this->fakeGoogle('g-2', strtoupper($admin->email));

        $this->get('/auth/google/callback')->assertRedirect('/admin');
        $this->assertAuthenticatedAs($admin);
        $this->assertSame('g-2', $admin->fresh()->google_id);
        $this->assertSame(1, User::count());
    }

    public function test_disabled_user_is_refused_by_google(): void
    {
        $user = $this->userWithRole('Staff', User::DISABLED);
        $this->fakeGoogle('g-3', $user->email);

        $this->get('/auth/google/callback')->assertRedirect(filament()->getPanel('admin')->getLoginUrl());
        $this->assertGuest();
    }

    public function test_login_page_shows_google_button_only_when_configured(): void
    {
        $this->get('/admin/login')->assertOk()->assertSee('Sign in with Google');
        config(['services.google.client_id' => null]);
        $this->get('/admin/login')->assertOk()->assertDontSee('Sign in with Google');
    }
}
