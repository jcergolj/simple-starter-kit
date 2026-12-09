<?php

declare(strict_types=1);

namespace Tests\Feature\UserManagement\Controllers;

use App\Enums\RoleEnum;
use App\Features\UserManagement\Controllers\UserController;
use App\Features\UserManagement\Requests\UpdateUserRequest;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Jcergolj\FormRequestAssertions\TestableFormRequest;
use Jcergolj\InAppNotifications\Facades\InAppNotification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(UserController::class)]
class UserControllerTest extends TestCase
{
    use RefreshDatabase;
    use TestableFormRequest;

    protected function setUp(): void
    {
        parent::setUp();

        InAppNotification::fake();

        Notification::fake();
    }

    #[Test]
    public function index_has_auth_verified_and_admin_middleware(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get(route('users.index'));

        $response->assertMiddlewareIsApplied('auth');

        $response->assertMiddlewareIsApplied('verified');

        $response->assertMiddlewareIsApplied('admin');
    }

    #[Test]
    public function edit_has_auth_verified_and_admin_middleware(): void
    {
        $admin = User::factory()->admin()->create();

        $user = User::factory()->create();

        $response = $this->actingAs($admin)->get(route('users.edit', $user));

        $response->assertMiddlewareIsApplied('auth');

        $response->assertMiddlewareIsApplied('verified');

        $response->assertMiddlewareIsApplied('admin');
    }

    #[Test]
    public function update_has_auth_verified_and_admin_middleware(): void
    {
        $admin = User::factory()->admin()->create();

        $user = User::factory()->create();

        $response = $this->actingAs($admin)->put(route('users.update', $user), [
            'name' => 'Updated',
            'email' => 'updated@example.com',
        ]);

        $response->assertMiddlewareIsApplied('auth');

        $response->assertMiddlewareIsApplied('verified');

        $response->assertMiddlewareIsApplied('admin');
    }

    #[Test]
    public function destroy_has_auth_verified_and_admin_middleware(): void
    {
        $admin = User::factory()->admin()->create();

        $user = User::factory()->create();

        $response = $this->actingAs($admin)->delete(route('users.destroy', $user));

        $response->assertMiddlewareIsApplied('auth');

        $response->assertMiddlewareIsApplied('verified');

        $response->assertMiddlewareIsApplied('admin');
    }

    #[Test]
    public function update_has_form_request(): void
    {
        $admin = User::factory()->admin()->create();

        $user = User::factory()->create();

        $this->actingAs($admin)->put(route('users.update', $user));

        $this->assertContainsFormRequest(UpdateUserRequest::class);
    }

    #[Test]
    public function admin_can_list_users(): void
    {
        $admin = User::factory()->admin()->create();

        $user = User::factory()->create();

        $response = $this->actingAs($admin)->get(route('users.index'));

        $response->assertOk();

        $response->assertSeeText($user->name);

        $response->assertSeeTextInOrder(['Role', $user->name, 'User']);
    }

    #[Test]
    public function admin_can_promote_a_user_to_admin(): void
    {
        $admin = User::factory()->admin()->create();

        $user = User::factory()->create();

        $this->actingAs($admin)->put(route('users.update', $user), [
            'name' => $user->name,
            'email' => $user->email,
            'role' => 'admin',
        ])->assertRedirect(route('users.index'));

        $this->assertSame(RoleEnum::Admin, $user->refresh()->role);
    }

    #[Test]
    public function admin_cannot_grant_superadmin(): void
    {
        $admin = User::factory()->admin()->create();

        $user = User::factory()->create();

        $this->actingAs($admin)->put(route('users.update', $user), [
            'name' => $user->name,
            'email' => $user->email,
            'role' => 'superadmin',
        ])->assertSessionHasErrors('role');

        $this->assertSame(RoleEnum::User, $user->refresh()->role);
    }

    #[Test]
    public function superadmin_can_find_and_demote_an_admin(): void
    {
        $superadmin = User::factory()->superadmin()->create();

        $admin = User::factory()->admin()->create();

        $this->actingAs($superadmin)->get(route('users.index'))
            ->assertOk()
            ->assertSeeTextInOrder([$admin->name, 'Admin'])
            ->assertSee(route('users.edit', $admin));

        $this->put(route('users.update', $admin), [
            'name' => $admin->name,
            'email' => $admin->email,
            'role' => 'user',
        ])->assertRedirect(route('users.index'));

        $this->assertSame(RoleEnum::User, $admin->refresh()->role);
    }

    #[Test]
    public function admin_can_send_a_password_reset_link_to_a_user(): void
    {
        $admin = User::factory()->admin()->create();

        $user = User::factory()->create(['pending_email' => 'pending@example.com']);

        $this->actingAs($admin)->get(route('users.edit', $user))
            ->assertSee(route('users.password-reset-links.store', $user));

        $this->post(route('users.password-reset-links.store', $user), ['email' => $admin->email])
            ->assertRedirect(route('users.edit', $user))
            ->assertSessionHasNoErrors();

        Notification::assertSentTo($user, ResetPassword::class);

        Notification::assertNotSentTo($admin, ResetPassword::class);

        $this->post(route('users.password-reset-links.store', $user))
            ->assertSessionHasErrors('password_reset');

        Notification::assertSentToTimes($user, ResetPassword::class, 1);
    }

    #[Test]
    public function only_superadmin_can_send_a_password_reset_link_to_an_admin(): void
    {
        $admin = User::factory()->admin()->create();

        $otherAdmin = User::factory()->admin()->create();

        $superadmin = User::factory()->superadmin()->create();

        $this->actingAs($admin)->post(route('users.password-reset-links.store', $otherAdmin))
            ->assertForbidden();

        $this->actingAs($superadmin)->post(route('users.password-reset-links.store', $superadmin))
            ->assertForbidden();

        Notification::assertNothingSent();

        $this->post(route('users.password-reset-links.store', $otherAdmin))
            ->assertRedirect(route('users.edit', $otherAdmin));

        Notification::assertSentTo($otherAdmin, ResetPassword::class);
    }

    #[Test]
    public function admin_is_excluded_from_user_list(): void
    {
        $admin = User::factory()->admin()->create();

        $otherUser = User::factory()->create();

        $response = $this->actingAs($admin)->get(route('users.index'));

        $response->assertOk();

        $response->assertSeeText($otherUser->name);

        $response->assertViewHas('users', function (Collection $users) use ($otherUser): bool {
            $this->assertSame([$otherUser->id], $users->modelKeys());

            return true;
        });
    }

    #[Test]
    public function admin_can_view_edit_form(): void
    {
        $admin = User::factory()->admin()->create();

        $user = User::factory()->create();

        $response = $this->actingAs($admin)->get(route('users.edit', $user));

        $response->assertOk()
            ->assertViewIs('user-management::edit')
            ->assertViewHasForm('id="edit-user-form"', 'PUT', route('users.update', $user))
            ->assertFormHasCSRF()
            ->assertFormHasTextInput('name')
            ->assertFormHasEmailInput('email')
            ->assertFormHasSubmitButton();
    }

    #[Test]
    public function admin_can_update_user(): void
    {
        $admin = User::factory()->admin()->create();

        $user = User::factory()->create();

        $response = $this->actingAs($admin)->put(route('users.update', $user), [
            'name' => 'Updated Name',
            'email' => 'updated@example.com',
        ]);

        $response->assertRedirect(route('users.index'));

        InAppNotification::assertSuccess(__('User updated.'));

        $updatedUser = User::find($user->id);

        $this->assertSame('Updated Name', $updatedUser->name);

        $this->assertSame('updated@example.com', $updatedUser->email);
    }

    #[Test]
    public function admin_email_change_resets_verification_and_sends_verification_notification(): void
    {
        $admin = User::factory()->admin()->create();

        $user = User::factory()->create([
            'email' => 'old@example.com',
            'email_verified_at' => now(),
        ]);

        $response = $this->actingAs($admin)->put(route('users.update', $user), [
            'name' => $user->name,
            'email' => 'new@example.com',
        ]);

        $response->assertRedirect(route('users.index'));

        $this->assertNull($user->refresh()->email_verified_at);

        Notification::assertSentTo($user, VerifyEmail::class);
    }

    #[Test]
    public function admin_email_change_clears_pending_email_and_notifies_the_new_address(): void
    {
        $admin = User::factory()->admin()->create();

        $user = User::factory()->create([
            'email' => 'old@example.com',
            'pending_email' => 'pending@example.com',
        ]);

        $this->actingAs($admin)->put(route('users.update', $user), [
            'name' => $user->name,
            'email' => 'new@example.com',
        ])->assertRedirect(route('users.index'));

        $updatedUser = $user->fresh();

        $this->assertSame('new@example.com', $updatedUser->email);

        $this->assertNull($updatedUser->pending_email);

        $this->assertNull($updatedUser->email_verified_at);

        Notification::assertSentTo($updatedUser, function (VerifyEmail $notification, array $channels, User $notifiable): bool {
            $this->assertSame('new@example.com', $notifiable->routeNotificationForMail($notification));

            $this->assertSame('new@example.com', $notifiable->getEmailForVerification());

            return true;
        });
    }

    #[Test]
    public function old_pending_email_link_cannot_overwrite_an_admin_email_change(): void
    {
        $admin = User::factory()->admin()->create();

        $user = User::factory()->create([
            'email' => 'old@example.com',
            'pending_email' => 'pending@example.com',
            'email_verified_at' => null,
        ]);

        $oldLink = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $user->id,
            'hash' => sha1('pending@example.com'),
        ]);

        $this->actingAs($admin)->put(route('users.update', $user), [
            'name' => $user->name,
            'email' => 'new@example.com',
        ])->assertRedirect(route('users.index'));

        $this->actingAs($user->fresh())->get($oldLink)->assertForbidden();

        $updatedUser = $user->fresh();

        $this->assertSame('new@example.com', $updatedUser->email);

        $this->assertNull($updatedUser->pending_email);

        $this->assertNull($updatedUser->email_verified_at);

        $newLink = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $user->id,
            'hash' => sha1('new@example.com'),
        ]);

        $this->get($newLink)->assertRedirect(route('dashboard', ['verified' => 1], absolute: false));

        $verifiedUser = $user->fresh();

        $this->assertSame('new@example.com', $verifiedUser->email);

        $this->assertNull($verifiedUser->pending_email);

        $this->assertTrue($verifiedUser->hasVerifiedEmail());
    }

    #[Test]
    public function admin_email_change_normalizes_the_email(): void
    {
        $user = User::factory()->create(['email' => 'old@example.com']);

        $this->actingAs(User::factory()->admin()->create())
            ->put(route('users.update', $user), [
                'name' => $user->name,
                'email' => '  New@Example.COM ',
            ])
            ->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => 'new@example.com']);
    }

    #[Test]
    public function admin_can_update_user_with_same_email(): void
    {
        $admin = User::factory()->admin()->create();

        $user = User::factory()->create(['pending_email' => 'pending@example.com']);

        $response = $this->actingAs($admin)->put(route('users.update', $user), [
            'name' => 'Updated Name',
            'email' => $user->email,
        ]);

        $response->assertRedirect(route('users.index'));

        InAppNotification::assertSuccess(__('User updated.'));

        $updatedUser = $user->fresh();

        $this->assertSame('pending@example.com', $updatedUser->pending_email);

        $this->assertTrue($updatedUser->hasVerifiedEmail());

        Notification::assertNotSentTo($user, VerifyEmail::class);
    }

    #[Test]
    public function admin_cannot_assign_an_email_requested_in_another_profile(): void
    {
        $admin = User::factory()->admin()->create();

        $owner = User::factory()->create(['email' => 'owner@example.com']);

        $user = User::factory()->create(['email' => 'current@example.com']);

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => Carbon::now()
            ->getTimestamp()])->patch(route('settings.profile.update'), [
                'name' => $owner->name,
                'email' => 'pending@example.com',
            ])->assertSessionHasNoErrors();

        Notification::fake();

        $response = $this->actingAs($admin)->put(route('users.update', $user), [
            'name' => $user->name,
            'email' => '  Pending@Example.COM ',
        ]);

        $response->assertSessionHasErrors('email');

        $savedUser = $user->fresh();

        $this->assertSame('current@example.com', $savedUser->email);

        $savedOwner = $owner->fresh();

        $this->assertSame('pending@example.com', $savedOwner->pending_email);

        Notification::assertNothingSent();
    }

    #[Test]
    public function admin_can_assign_the_users_own_pending_email(): void
    {
        $admin = User::factory()->admin()->create();

        $user = User::factory()->create(['pending_email' => 'pending@example.com']);

        $this->actingAs($admin)->put(route('users.update', $user), [
            'name' => $user->name,
            'email' => 'pending@example.com',
        ])->assertRedirect(route('users.index'));

        $savedUser = $user->fresh();

        $this->assertSame('pending@example.com', $savedUser->email);

        $this->assertNull($savedUser->pending_email);
    }

    #[Test]
    public function admin_can_delete_user(): void
    {
        $admin = User::factory()->admin()->create();

        $user = User::factory()->create();

        $response = $this->actingAs($admin)->delete(route('users.destroy', $user));

        $response->assertRedirect(route('users.index'));

        InAppNotification::assertSuccess(__('User deleted.'));

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }

    #[Test]
    public function admin_cannot_edit_themselves(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get(route('users.edit', $admin));

        $response->assertForbidden();
    }

    #[Test]
    public function admin_cannot_update_themselves(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->put(route('users.update', $admin), [
            'name' => 'New Name',
            'email' => 'new@example.com',
        ]);

        $response->assertForbidden();
    }

    #[Test]
    public function admin_cannot_delete_themselves(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->delete(route('users.destroy', $admin));

        $response->assertForbidden();
    }

    #[Test]
    public function non_admin_gets_403(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('users.index'));

        $response->assertForbidden();
    }

    #[Test]
    public function guest_is_redirected_to_login(): void
    {
        $response = $this->get(route('users.index'));

        $response->assertRedirect(route('login'));
    }
}
