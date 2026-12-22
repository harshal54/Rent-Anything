<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Subcategory;
use App\Models\User;
use App\Services\AuthService;
use App\Services\DashboardMetricsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private readonly DashboardMetricsService $metrics,
        private readonly AuthService $authService,
    ) {}

    public function overview(): View
    {
        $stats = $this->metrics->adminMetrics();

        return view('admin.overview', compact('stats'));
    }

    public function users(Request $request): View
    {
        $query = User::with('roles')->latest();

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('mobile', 'like', "%{$search}%");
            });
        }

        if ($role = $request->query('role')) {
            $query->whereHas('roles', fn ($q) => $q->where('name', $role));
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $users = $query->paginate(15)->withQueryString();

        return view('admin.users', compact('users'));
    }

    public function updateUserStatus(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:active,blocked,suspended'],
        ]);

        if ((int) $user->id === (int) $request->user()->id) {
            return back()->with('warning', 'You cannot change your own admin status.');
        }

        $newStatus = UserStatus::from($validated['status']);
        $user->update(['status' => $newStatus]);

        if ($newStatus !== UserStatus::ACTIVE) {
            $user->tokens()->delete();
        }

        ActivityLog::create([
            'user_id' => $request->user()->id,
            'action' => 'admin.user_status_changed',
            'subject_type' => User::class,
            'subject_id' => $user->id,
            'properties_json' => ['status' => $newStatus->value],
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);

        return back()->with('success', "User {$user->name} status updated to {$newStatus->value}.");
    }

    public function categories(): View
    {
        $categories = Category::with('subcategories')->orderBy('sort_order')->get();

        return view('admin.categories', compact('categories'));
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $slug = Str::slug($validated['name']);
        if (Category::withTrashed()->where('slug', $slug)->exists()) {
            $slug .= '-'.strtolower(Str::random(4));
        }

        Category::create([
            'name' => $validated['name'],
            'slug' => $slug,
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active' => true,
        ]);

        return back()->with('success', 'Category created.');
    }

    public function storeSubcategory(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'category_id' => ['required', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:100'],
        ]);

        $slug = Str::slug($validated['name']);
        if (Subcategory::withTrashed()->where('category_id', $validated['category_id'])->where('slug', $slug)->exists()) {
            $slug .= '-'.strtolower(Str::random(4));
        }

        Subcategory::create([
            'category_id' => $validated['category_id'],
            'name' => $validated['name'],
            'slug' => $slug,
            'is_active' => true,
        ]);

        return back()->with('success', 'Subcategory created.');
    }

    public function settings(): View
    {
        $settings = Setting::orderBy('group')->orderBy('key')->get()->groupBy('group');

        return view('admin.settings', compact('settings'));
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'settings' => ['required', 'array'],
        ]);

        foreach ($validated['settings'] as $key => $value) {
            $setting = Setting::where('key', $key)->first();
            if (! $setting) {
                continue;
            }

            // Never overwrite existing secrets with blank placeholder submissions.
            if ($setting->type === 'secret' && ($value === null || $value === '')) {
                continue;
            }

            Setting::setValue($setting->group, $setting->key, $value, $setting->type, $setting->is_public);
        }

        ActivityLog::create([
            'user_id' => $request->user()->id,
            'action' => 'admin.settings_updated',
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);

        return back()->with('success', 'Platform settings updated.');
    }

    public function roles(): View
    {
        $roles = Role::with('permissions')->withCount('users')->get();
        $permissions = Permission::orderBy('module')->orderBy('name')->get();

        return view('admin.roles', compact('roles', 'permissions'));
    }

    public function syncRolePermissions(Request $request, Role $role): RedirectResponse
    {
        $validated = $request->validate([
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['exists:permissions,id'],
        ]);

        $role->permissions()->sync($validated['permissions'] ?? []);

        return back()->with('success', "Permissions updated for {$role->display_name}.");
    }

    public function notifications(Request $request): View
    {
        $notifications = $request->user()->notifications()->paginate(15);

        return view('admin.notifications', compact('notifications'));
    }

    public function markNotificationsRead(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications->markAsRead();

        return back()->with('success', 'All notifications marked as read.');
    }

    public function profile(Request $request): View
    {
        return view('admin.profile', ['admin' => $request->user()]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $admin = $request->user();
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($admin->id)],
            'mobile' => ['required', 'string', 'regex:/^\+?[1-9]\d{7,14}$/', Rule::unique('users', 'mobile')->ignore($admin->id)],
        ]);

        $admin->update([
            'name' => $validated['name'],
            'email' => strtolower($validated['email']),
            'mobile' => $validated['mobile'],
        ]);

        return back()->with('success', 'Admin profile updated.');
    }

    public function changePassword(ChangePasswordRequest $request): RedirectResponse
    {
        $this->authService->updatePassword($request->user(), $request->string('password')->toString());

        return back()->with('success', 'Admin password updated.');
    }
}
