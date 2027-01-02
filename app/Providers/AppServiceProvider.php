<?php

namespace App\Providers;

use App\Models\User;
use App\Support\ProductionMailConfiguration;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Database\Eloquent\Model;
use App\Repositories\Auth\{AuthInterface, AuthRepository};
use App\View\Composers\AdminShellComposer;
use App\View\Composers\StorefrontComposer;
use Illuminate\Support\Facades\View;
class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(AuthInterface::class, AuthRepository::class);
        // Built-in video meetings; switched off until LIVEKIT_* settings are complete.
        $this->app->bind(\App\Services\Calendar\Video\LiveKit::class, fn () => \App\Services\Calendar\Video\LiveKit::fromConfig());
        // Page builder: one section library per request; the renderer resolves pictures from the
        // current site's media library.
        $this->app->singleton(\App\Site\Sections\Registry::class);
        $this->app->bind(\App\Site\Sections\MediaLookup::class, \App\Repositories\SiteMediaRepository::class);
        // Which tools are on is read once per request or queued job.
        $this->app->scoped(\App\Services\ToolSwitches::class);
        $this->app->scoped(\App\Services\Company::class);
        $this->app->scoped(\App\Services\SiteBusiness::class);
        $this->app->scoped(\App\Support\Clock::class);
        // The platform's own website is looked up once per request or queued job.
        $this->app->scoped(\App\Services\OwnSite::class);
        // Remembers which products changed until their channels are told.
        $this->app->scoped(\App\Services\Inventory\StockBook::class);
        // Templates are read from the central table once per request or queued job.
        $this->app->scoped(\App\Site\TemplateRegistry::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Any date as people read it on their site: $order->created_at->local()->format('j M, H:i').
        foreach ([\Carbon\Carbon::class, \Carbon\CarbonImmutable::class] as $date) {
            $date::macro('local', function () {
                return $this->copy()->setTimezone(app(\App\Support\Clock::class)->zone());
            });
        }

        // Tenancy rewrites asset() to per-tenant storage on site hosts; built CSS/JS are global.
        \Illuminate\Support\Facades\Vite::createAssetPathsUsing(static fn (string $path, ?bool $secure = null): string => global_asset($path));
        // @tool('calendar') … @endtool: only while the tool is on (Platform → Sidebar & tools).
        \Illuminate\Support\Facades\Blade::if('tool', static fn (string $key): bool => app(\App\Services\ToolSwitches::class)->on($key));
        // The mail server the platform owner entered (Platform → Mail) replaces the one in the settings file.
        $this->app->resolving('mail.manager', static function (): void {
            app(\App\Services\Platform\MailServer::class)->apply();
        });
        View::composer('layouts.admin', AdminShellComposer::class);
        View::composer('layouts.storefront', StorefrontComposer::class);

        if ($this->app->environment('production')) {
            ProductionMailConfiguration::assertReady();
        }

        Model::preventLazyLoading();
        \Illuminate\Pagination\Paginator::defaultView('partials.pager');
        \Illuminate\Pagination\Paginator::defaultSimpleView('partials.pager');
        // A shopper's session remembers their password fingerprint from sign-in (StorefrontSessionGuard).
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Login::class, static function (\Illuminate\Auth\Events\Login $event): void {
            if ($event->guard === 'storefront' && method_exists($event->user, 'sessionFingerprint') && request()->hasSession()) {
                request()->session()->put(\App\Http\Middleware\StorefrontSessionGuard::KEY, $event->user->sessionFingerprint());
            }
        });
        \Illuminate\Support\Facades\Event::listen([\Illuminate\Auth\Events\Login::class, \Illuminate\Auth\Events\Logout::class], static function (object $event): void {
            if ($event->guard === 'web' && $event->user instanceof User) {
                app(\App\Services\AuditLog::class)->add($event instanceof \Illuminate\Auth\Events\Login ? 'account.sign-in' : 'account.sign-out', $event instanceof \Illuminate\Auth\Events\Login ? 'Signed in' : 'Signed out', user: $event->user);
            }
        });
        RateLimiter::for('central-login', static function (Request $request): array {
            $email = $request->input('email');
            $account = is_string($email) ? strtolower(trim($email)) : '';

            return [
                Limit::perMinute(30)->by('ip:'.$request->ip()),
                Limit::perMinute(5)->by('account:'.hash('sha256', $request->ip().'|'.$account)),
            ];
        });
        Gate::define('provision-tenant', static fn (User $user): bool =>
            $user->isAdmin() && $user->hasVerifiedEmail()
        );
        Gate::define('manage-billing-catalog', static fn (User $user): bool =>
            $user->isSuperAdmin() && $user->hasVerifiedEmail()
        );
        // Site templates: create, edit in a workspace, release to the gallery.
        Gate::define('manage-templates', static fn (User $user): bool =>
            $user->isSuperAdmin() && $user->hasVerifiedEmail()
        );
    }
}
