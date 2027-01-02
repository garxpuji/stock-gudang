<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\SqlLike;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class UserController extends Controller
{
    private function authorizeAdminAccess(): void
    {
        abort_unless(Auth::user()?->isSuperAdmin(), 403, 'Akses ditolak. Hanya Superadmin yang dapat mengelola pengguna.');
    }

    private function revokeUserSessions(User $targetUser): void
    {
        $targetUser->forceFill(['remember_token' => Str::random(60)])->save();

        $table = (string) config('session.table', 'sessions');
        $connection = config('session.connection');

        if (Schema::connection($connection)->hasTable($table)) {
            DB::connection($connection)
                ->table($table)
                ->where('user_id', $targetUser->id)
                ->delete();
        }
    }

    private function recordAccessChange(User $user, ?string $oldRole = null, ?bool $oldActive = null): void
    {
        $newRole = $user->exists ? $user->role : null;
        $newActive = $user->exists && $user->is_active;
        if ($oldRole === $newRole && $oldActive === $newActive) {
            return;
        }

        DB::table('field_logs')->insert([
            'actor_id' => Auth::id(),
            'action' => $oldRole !== $newRole ? 'ROLE_CHANGED' : 'ACCOUNT_STATUS_CHANGED',
            'details' => json_encode([
                'target_user_id' => $user->id,
                'old_role' => $oldRole,
                'new_role' => $newRole,
                'old_active' => $oldActive,
                'new_active' => $newActive,
            ], JSON_THROW_ON_ERROR),
        ]);
    }

    public function index(Request $request): View
    {
        $this->authorizeAdminAccess();

        $query = User::query();

        if ($request->filled('search')) {
            $like = SqlLike::contains((string) $request->input('search'));
            $query->where(function ($q) use ($like) {
                $q->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('phone', 'like', $like);
            });
        }

        if ($request->filled('role')) {
            $query->where('role', $request->input('role'));
        }

        if ($request->filled('status')) {
            $status = $request->input('status') === 'active';
            $query->where('is_active', $status);
        }

        $users = $query->orderBy('name')->paginate(10)->withQueryString();

        $totalUsers = User::count();
        $superadminCount = User::where('role', 'superadmin')->count();
        $adminGudangCount = User::where('role', 'admin_gudang')->count();
        $activeCount = User::where('is_active', true)->count();

        return view('users.index', compact(
            'users',
            'totalUsers',
            'superadminCount',
            'adminGudangCount',
            'activeCount'
        ));
    }

    public function create(): View
    {
        $this->authorizeAdminAccess();

        return view('users.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeAdminAccess();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:25'],
            'role' => ['required', 'string', Rule::in(array_keys(User::ROLE_LABELS))],
            'password' => ['bail', 'required', 'string', Password::defaults(), 'confirmed'],
            'is_active' => ['nullable', 'boolean'],
            'current_password' => ['required', 'string', 'current_password'],
        ], [
            'current_password.required' => 'Kata sandi Superadmin Anda wajib diisi untuk menambah pengguna.',
            'current_password.current_password' => 'Kata sandi Superadmin yang Anda masukkan tidak sesuai.',
        ]);

        $newUser = DB::transaction(function () use ($validated, $request): User {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
                'role' => $validated['role'],
                'password' => Hash::make($validated['password']),
                'is_active' => $request->boolean('is_active', true),
            ]);
            $this->recordAccessChange($user);

            return $user;
        });
        Cache::forget('nav.total_users_count');

        Log::info('security.user_created', [
            'actor_id' => Auth::id(),
            'target_user_id' => $newUser->id,
            'role' => $newUser->role,
            'is_active' => $newUser->is_active,
        ]);

        return redirect()->route('users.index')
            ->with('success', "Pengguna {$validated['name']} berhasil ditambahkan.");
    }

    public function edit(User $user): View
    {
        $this->authorizeAdminAccess();

        return view('users.edit', compact('user'));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->authorizeAdminAccess();

        $isSensitiveChange = ($request->input('email') !== $user->email)
            || ($request->input('role') !== $user->role)
            || $request->filled('password')
            || ($request->boolean('is_active', true) !== (bool) $user->is_active);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:25'],
            'role' => ['required', 'string', Rule::in(array_keys(User::ROLE_LABELS))],
            'password' => ['bail', 'nullable', 'string', Password::defaults(), 'confirmed'],
            'is_active' => ['nullable', 'boolean'],
            'current_password' => [Rule::requiredIf($isSensitiveChange), 'nullable', 'string', 'current_password'],
        ], [
            'current_password.required' => 'Masukkan kata sandi Superadmin Anda untuk mengubah email, peran, status aktif, atau kata sandi pengguna.',
            'current_password.current_password' => 'Kata sandi Superadmin yang Anda masukkan tidak sesuai.',
        ]);

        // Guard: Jika user sendiri, cegah non-aktifkan diri sendiri
        if (Auth::id() === $user->id && ! $request->boolean('is_active', true)) {
            return back()->withInput($request->only('name', 'email', 'phone', 'role', 'is_active'))
                ->with('error', 'Anda tidak dapat menonaktifkan akun yang sedang digunakan.');
        }

        $data = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'role' => $validated['role'],
            'is_active' => $request->boolean('is_active', true),
        ];

        if (! empty($validated['password'])) {
            $data['password'] = Hash::make($validated['password']);
        }

        $user = DB::transaction(function () use ($user, $data, $isSensitiveChange): User {
            $current = User::lockForUpdate()->findOrFail($user->id);
            abort_if($current->role !== $user->role || $current->is_active !== $user->is_active, 409, 'Hak akses berubah. Muat ulang halaman.');
            $current->update($data);
            $this->recordAccessChange($current, $user->role, $user->is_active);
            if ($isSensitiveChange) {
                $this->revokeUserSessions($current);
            }

            return $current;
        });

        if ($isSensitiveChange && Auth::id() === $user->id) {
            // Keep only this confirmed session, using the updated password hash.
            Auth::setUser($user);
            $request->session()->regenerate(true);
        }

        Log::info('security.user_updated', [
            'actor_id' => Auth::id(),
            'target_user_id' => $user->id,
            'role' => $user->role,
            'is_active' => $user->is_active,
            'password_changed' => ! empty($validated['password']),
        ]);

        return redirect()->route('users.index')
            ->with('success', "Data pengguna {$user->name} berhasil diperbarui.");
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->authorizeAdminAccess();

        if (Auth::id() === $user->id) {
            return back()->with('error', 'Anda tidak dapat menghapus akun Anda sendiri.');
        }

        $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
        ], [
            'current_password.required' => 'Masukkan kata sandi Superadmin Anda untuk menghapus pengguna.',
            'current_password.current_password' => 'Kata sandi Superadmin yang Anda masukkan tidak sesuai.',
        ]);

        // Cek seluruh relasi transaksi & audit log
        if (
            $user->stockIns()->exists()
            || $user->stockOuts()->exists()
            || $user->stockRequestLogs()->exists()
            || $user->returns()->exists()
            || $user->mutations()->exists()
            || $user->resolvedDamagedGoods()->exists()
            || $user->hasFieldHistory()
        ) {
            // Menonaktifkan alih-alih menghapus agar integritas audit log terjaga
            DB::transaction(function () use ($user): void {
                $wasActive = $user->is_active;
                $user->update(['is_active' => false]);
                $this->recordAccessChange($user, $user->role, $wasActive);
                $this->revokeUserSessions($user);
            });

            Log::info('security.user_deactivated', [
                'actor_id' => Auth::id(),
                'target_user_id' => $user->id,
            ]);

            return redirect()->route('users.index')
                ->with('success', 'Pengguna memiliki riwayat transaksi gudang. Status akun diubah menjadi Nonaktif.');
        }

        $userId = $user->id;
        $userName = $user->name;
        DB::transaction(function () use ($user): void {
            $this->revokeUserSessions($user);
            $user->delete();
            $this->recordAccessChange($user, $user->role, $user->is_active);
        });
        Cache::forget('nav.total_users_count');

        Log::info('security.user_deleted', [
            'actor_id' => Auth::id(),
            'target_user_id' => $userId,
        ]);

        return redirect()->route('users.index')
            ->with('success', "Pengguna {$userName} berhasil dihapus dari sistem.");
    }
}
