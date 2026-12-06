<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ResetUserPasswordRequest;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * User management for administrators: list, create, edit, reset a password
 * and delete. Users are created verified because the app sends no mail.
 */
class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $users = User::query()->orderBy('name')->orderBy('id')->get()
            ->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'is_admin' => $user->is_admin,
                'verified' => $user->email_verified_at !== null,
                'two_factor' => $user->two_factor_confirmed_at !== null,
                'created_at' => $user->created_at?->toIso8601String(),
                'is_self' => $user->is($request->user()),
            ]);

        return Inertia::render('admin/users', ['users' => $users]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $user = new User;
        $user->name = $request->string('name')->toString();
        $user->email = $request->string('email')->toString();
        $user->password = $request->string('password')->toString();
        $user->is_admin = $request->boolean('is_admin');
        $user->email_verified_at = $request->boolean('verified') ? now() : null;
        $user->save();

        return $this->done('User created.');
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $user->name = $request->string('name')->toString();
        $user->email = $request->string('email')->toString();
        $user->is_admin = $request->boolean('is_admin');
        if (! $request->boolean('verified')) {
            $user->email_verified_at = null;
        } elseif ($user->email_verified_at === null) {
            $user->email_verified_at = now();
        }
        $user->save();

        return $this->done('User updated.');
    }

    /**
     * Set a new password and sign the user out everywhere: their sessions
     * and "remember me" cookies stop working.
     */
    public function password(ResetUserPasswordRequest $request, User $user): RedirectResponse
    {
        $user->password = $request->string('password')->toString();
        $user->remember_token = Str::random(60);
        $user->save();

        if (! $user->is($request->user()) && config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->delete();
        }

        return $this->done('Password reset.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('You cannot delete your own account here.')]);

            return to_route('admin.users.index');
        }

        $user->delete();

        return $this->done('User deleted.');
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __($message)]);

        return to_route('admin.users.index');
    }
}
