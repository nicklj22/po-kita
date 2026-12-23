<?php

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Request;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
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
        $this->configureDefaults();
        $this->configureRateLimits();

        DevCommands::artisan('schedule:work', 'scheduler');
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        // Throws on N+1 queries outside production, so they are caught while building and testing.
        Model::preventLazyLoading(! app()->isProduction());

        // Names and other typed values in emails cannot add Markdown, so "[text](url)" prints as text instead of a link.
        Markdown::withSecuredEncoding();

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * Buyers order without an account, so checkout is limited per IP address to stop spam orders.
     * Many phones share one mobile carrier address, so that limit is loose, and each browser session
     * gets a tighter one. Payments and reviews are limited per order as well. Sign-ups are limited to five new
     * accounts an hour per IP address, counting only sign-ups that created an account, so a form
     * sent back with a mistake does not use one up.
     */
    protected function configureRateLimits(): void
    {
        RateLimiter::for('checkout', function (Request $request) {
            $tooMany = fn () => back()->withInput()->withErrors([
                'order' => __('Too many orders at once. Wait a minute, then try again.'),
            ]);

            return [
                Limit::perMinute(30)->by('ip|'.$request->ip())->response($tooMany),
                Limit::perMinute(10)->by('session|'.$request->session()->getId())->response($tooMany),
            ];
        });

        RateLimiter::for('payments', fn (Request $request) => Limit::perMinute(10)
            ->by($request->ip().'|'.$request->route()?->originalParameter('order'))
            ->response(fn () => back()->withErrors([
                'payment' => __('Too many tries for this order. Wait a minute, then try again.'),
            ])));

        RateLimiter::for('reviews', fn (Request $request) => Limit::perMinute(10)
            ->by($request->ip().'|'.$request->route()?->originalParameter('order'))
            ->response(fn () => back()->withInput()->withErrors([
                'review' => __('Too many tries for this order. Wait a minute, then try again.'),
            ])));

        RateLimiter::for('lookup', fn (Request $request) => Limit::perMinute(20)
            ->by('ip|'.$request->ip())
            ->response(fn () => back()->withInput()->withErrors([
                'code' => __('Too many tries from this network. Wait a minute, then try again.'),
            ])));

        // Every announcement emails all buyers of the batch, so a double click or a mistake cannot flood them.
        RateLimiter::for('announcements', fn (Request $request) => Limit::perHour(5)
            ->by('user|'.$request->user()?->id)
            ->response(fn () => back()->withInput()->withErrors([
                'message' => __('You posted news 5 times in the last hour. Wait a while, so your buyers are not flooded with emails.'),
            ])));

        RateLimiter::for('reports', fn (Request $request) => Limit::perHour(10)
            ->by('ip|'.$request->ip())
            ->response(fn () => back()->withInput()->withErrors([
                'reason' => __('Too many reports from this network. Try again in an hour.'),
            ])));
    }
}
