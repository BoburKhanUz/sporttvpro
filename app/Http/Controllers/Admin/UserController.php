<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $query = User::with('roles');

        if ($search = $request->get('search')) {
            $op = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($search, $op) {
                $q->where('name', $op, "%{$search}%")
                    ->orWhere('email', $op, "%{$search}%")
                    ->orWhere('username', $op, "%{$search}%");
            });
        }

        if ($role = $request->get('role')) {
            $query->whereHas('roles', fn ($q) => $q->where('slug', $role));
        }

        if ($status = $request->get('status')) {
            if ($status === 'banned') {
                $query->whereNotNull('banned_at');
            } else {
                $query->where('status', $status)->whereNull('banned_at');
            }
        }

        $users = $query->orderByDesc('created_at')->paginate(20)->withQueryString();
        $roles = Role::orderBy('name')->get();

        return view('admin.users.index', compact('users', 'roles'));
    }

    public function create()
    {
        $roles = Role::orderBy('name')->get();

        return view('admin.users.create', compact('roles'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['nullable', 'string', 'max:255', 'unique:users,username', 'alpha_dash'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(6)],
            'status' => ['required', 'in:active,inactive'],
            'is_admin' => ['boolean'],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['exists:roles,id'],
        ]);

        $validated['password'] = Hash::make($validated['password']);
        $validated['is_admin'] = $request->boolean('is_admin');

        $user = User::create(collect($validated)->except('roles')->toArray());

        if (! empty($validated['roles'])) {
            $user->roles()->sync($validated['roles']);
        }

        return redirect()->route('admin.users.index')
            ->with('success', 'User created successfully.');
    }

    public function edit(User $user)
    {
        $user->load('roles');
        $roles = Role::orderBy('name')->get();

        return view('admin.users.edit', compact('user', 'roles'));
    }

    public function update(Request $request, User $user)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['nullable', 'string', 'max:255', Rule::unique('users', 'username')->ignore($user->id), 'alpha_dash'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', 'confirmed', Password::min(6)],
            'bio' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', 'in:active,inactive'],
            'is_admin' => ['boolean'],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['exists:roles,id'],
        ]);

        $user->name = $validated['name'];
        $user->username = $validated['username'] ?? null;
        $user->email = $validated['email'];
        $user->bio = $validated['bio'] ?? null;
        $user->status = $validated['status'];
        $user->is_admin = $request->boolean('is_admin');

        if (! empty($validated['password'])) {
            $user->password = Hash::make($validated['password']);
        }

        $this->keepingAnActiveAdmin(function () use ($user, $validated) {
            $user->save();
            $user->roles()->sync($validated['roles'] ?? []);
        });

        return redirect()->route('admin.users.index')
            ->with('success', 'User updated successfully.');
    }

    public function ban(Request $request, User $user)
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'You cannot ban yourself.');
        }

        $request->validate([
            'ban_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $this->keepingAnActiveAdmin(
            fn () => $user->ban($request->get('ban_reason', 'Banned by admin'))
        );

        return back()->with('success', "User {$user->name} has been banned.");
    }

    public function unban(User $user)
    {
        $user->unban();

        return back()->with('success', "User {$user->name} has been unbanned.");
    }

    public function destroy(User $user)
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'You cannot delete your own account.');
        }

        $this->keepingAnActiveAdmin(fn () => $user->delete());

        return redirect()->route('admin.users.index')
            ->with('success', 'User deleted successfully.');
    }

    /**
     * O'zgarishdan keyin panelga kira oladigan admin qolmasa, hammasini qaytaradi.
     *
     * Natija o'zgarishdan KEYIN tekshiriladi: adminlik ustun, rol, status va
     * bandan kelib chiqadi, har birini oldindan bashorat qilish bitta yo'lni
     * unutishga olib keladi.
     *
     * Qulf ikki admin bir vaqtda bir-birini olib tashlashiga qarshi: ikkinchi
     * tranzaksiya birinchisini kutadi. Tekshiruv alohida so'rov bo'lishi shart —
     * qulfni kutgan so'rov role_user ning eski holatini ko'radi. orderBy —
     * qatorlar har xil tartibda qulflanib deadlock bo'lmasin.
     */
    private function keepingAnActiveAdmin(Closure $change): void
    {
        DB::transaction(function () use ($change) {
            User::activeAdmins()->orderBy('id')->lockForUpdate()->pluck('id');

            $change();

            if (! User::activeAdmins()->exists()) {
                throw ValidationException::withMessages([
                    'is_admin' => 'At least one active administrator must remain.',
                ]);
            }
        });
    }
}
