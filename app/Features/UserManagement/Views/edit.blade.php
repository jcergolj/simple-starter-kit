<x-layouts.app :title="__('Edit user')">
    <section class="mx-auto w-full lg:max-w-xl">
        <x-text.heading size="xl">{{ __('Edit user') }}</x-text.heading>
        <form id="edit-user-form" method="POST" action="{{ route('users.update', $user) }}" class="flex flex-col gap-6">
            @csrf
            @method('PUT')

            <div>
                <x-form.label for="name">{{ __('Name') }}</x-form.label>
                <x-form.text-input
                    id="name"
                    type="text"
                    name="name"
                    :value="old('name', $user->name)"
                    :data-error="$errors->has('name')"
                    required
                    class="mt-2"
                />
                <x-form.error for="name" />
            </div>

            <div>
                <x-form.label for="email">{{ __('Email address') }}</x-form.label>
                <x-form.text-input
                    id="email"
                    type="email"
                    name="email"
                    :value="old('email', $user->email)"
                    :data-error="$errors->has('email')"
                    required
                    class="mt-2"
                />
                <x-form.error for="email" />
            </div>

            <div>
                <x-form.label for="role">{{ __('Role') }}</x-form.label>
                <x-form.select id="role" name="role" :data-error="$errors->has('role')" class="mt-2" required>
                    @foreach ($roles as $role)
                        <option value="{{ $role->value }}" @selected(old('role', $user->role->value) === $role->value)>
                            {{ $role->trans() }}
                        </option>
                    @endforeach
                </x-form.select>
                <x-form.error for="role" />
            </div>

            <div class="flex items-center gap-4">
                <x-form.button.primary type="submit">{{ __('Save') }}</x-form.button.primary>
                <a href="{{ route('users.index') }}" class="btn btn-cancel">{{ __('Cancel') }}</a>
            </div>
        </form>

        <form method="POST" action="{{ route('users.password-reset-links.store', $user) }}" class="mt-6">
            @csrf
            <button type="submit" class="btn btn-secondary">{{ __('Send password reset link') }}</button>
            <x-form.error for="password_reset" />
        </form>
    </section>
</x-layouts.app>
