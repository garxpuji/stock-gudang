<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\DamagedGood;
use App\Models\GoogleSheetSetting;
use App\Models\Location;
use App\Models\Product;
use App\Models\TechnicianTeam;
use App\Models\Tool;
use App\Models\ToolAuditItem;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Password::defaults(fn () => Password::min(10)->max(128)->letters()->numbers()->rules([
            function (string $attribute, string $value, \Closure $fail): void {
                if (config('hashing.driver') === 'bcrypt' && strlen($value) > 72) {
                    $fail('Kata sandi maksimal 72 byte. Beberapa karakter memakai lebih dari satu byte.');
                }
            },
        ]));

        RateLimiter::for('login', function (Request $request): array {
            $input = $request->input('email');
            $email = is_string($input) ? Str::transliterate(Str::lower(trim(Str::limit($input, 255, '')))) : '';

            return [
                Limit::perMinute(5)->by(hash('sha256', $email.'|'.$request->ip())),
                Limit::perMinute(20)->by('ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('admin-changes', fn (Request $request): Limit => Limit::perMinute(10)->by((string) $request->user()->id));
        RateLimiter::for('exports', fn (Request $request): Limit => Limit::perMinute(10)->by((string) ($request->user()?->id ?: $request->ip())));

        // Every column of the synced sheet comes from these models.
        foreach ([Product::class, Category::class, Unit::class, Location::class, Tool::class, TechnicianTeam::class] as $model) {
            $model::created(fn () => GoogleSheetSetting::requestSync());
            $model::updated(fn () => GoogleSheetSetting::requestSync());
            $model::deleted(fn () => GoogleSheetSetting::requestSync());
        }

        View::composer('layouts.navigation-links', function (\Illuminate\View\View $view): void {
            $view->with([
                'pendingDmg' => once(fn (): int => Cache::remember(
                    'nav.pending_damaged_count',
                    30,
                    fn (): int => DamagedGood::where('action_taken', 'PENDING')->count(),
                )),
                'pendingToolAuditIssues' => once(fn (): int => Cache::remember(
                    'nav.pending_tool_audit_issues',
                    30,
                    fn (): int => ToolAuditItem::pendingFollowup()->count(),
                )),
                'totalUserCount' => once(fn (): int => Auth::user()?->isSuperAdmin()
                    ? Cache::remember('nav.total_users_count', 60, fn (): int => User::count())
                    : 0),
            ]);
        });
    }
}
