<?php

declare(strict_types=1);

namespace App\Features\UserManagement\Controllers;

use App\Enums\RoleEnum;
use App\Features\UserManagement\Requests\UpdateUserRequest;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;
use Jcergolj\InAppNotifications\Facades\InAppNotification;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $users = User::when(! $request->user()->isSuperadmin(), function ($query) {
            return $query->where('role', RoleEnum::User);
        })
            ->get();

        return view('user-management::index', ['users' => $users]);
    }

    public function edit(Request $request, User $user): View
    {
        Gate::authorize('update', $user);

        return view('user-management::edit', [
            'user' => $user,
            'roles' => $request->user()->role->assignableRoles(),
        ]);
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        Gate::authorize('update', $user);

        $attributes = $request->validated();

        $emailChanged = $attributes['email'] !== $user->email;

        if ($emailChanged) {
            $attributes['email_verified_at'] = null;

            $attributes['pending_email'] = null;
        }

        $user->update($attributes);

        if ($emailChanged) {
            $user->sendEmailVerificationNotification();
        }

        InAppNotification::success(__('User updated.'));

        return to_route('users.index');
    }

    public function sendPasswordResetLink(User $user): RedirectResponse
    {
        Gate::authorize('update', $user);

        $status = Password::broker(config('fortify.passwords'))->sendResetLink([
            'id' => $user->getKey(),
            'email' => $user->email,
        ]);

        if ($status !== Password::ResetLinkSent) {
            return to_route('users.edit', $user)->withErrors(['password_reset' => __($status)]);
        }

        InAppNotification::success(__('Password reset link sent.'));

        return to_route('users.edit', $user);
    }

    public function destroy(User $user): RedirectResponse
    {
        Gate::authorize('delete', $user);

        $user->delete();

        InAppNotification::success(__('User deleted.'));

        return to_route('users.index');
    }
}
