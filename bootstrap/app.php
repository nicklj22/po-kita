<?php

use App\Http\Middleware\EnsureStoreIsSetUp;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\EnsureUserIsNotSuspended;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ValidateSignature;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // SetLocale runs first, so the messages of the other middleware are translated too. Its cookie holds only
        // a language code that is checked against a list, so it needs no encryption.
        $middleware->web(append: [
            EnsureUserIsNotSuspended::class,
        ], prepend: [
            SetLocale::class,
        ]);
        $middleware->encryptCookies(except: [SetLocale::COOKIE]);

        // Changing or resetting a password logs out every other browser.
        $middleware->authenticateSessions();

        // Check signatures before loading route models, so an edited link cannot reveal which order codes exist.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: ValidateSignature::class);

        $middleware->alias([
            'role' => EnsureUserHasRole::class,
            'has.store' => EnsureStoreIsSetUp::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Buyers have no account to sign back into, so a form sent after their session expired goes back to its page
        // with what they typed. Checkout also rebuilds the cart from the items the form carried.
        $exceptions->render(function (HttpException $exception, Request $request) {
            $error = match (true) {
                $exception->getStatusCode() !== 419 => null,
                $request->routeIs('checkout.store') => ['order' => __('This page was open too long, so your order was not placed. Check your details, then place it again.')],
                $request->routeIs('orders.payments.manual') => ['proof' => __('This page was open too long, so your proof was not sent. Choose the file again, then tap Send proof.')],
                $request->routeIs('orders.review') => ['review' => __('This page was open too long, so your review was not saved. Check it, then send it again.')],
                default => null,
            };

            return $error === null ? null : back()->withInput($request->except('_token'))->withErrors($error);
        });
    })->create();
