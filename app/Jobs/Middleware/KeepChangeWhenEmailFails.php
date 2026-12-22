<?php

namespace App\Jobs\Middleware;

use Closure;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class KeepChangeWhenEmailFails
{
    /**
     * With the sync queue an email is sent inside the seller's request, after the change is saved. A mail server
     * that refuses it is logged then, instead of showing an error page for a change that worked and stopping a
     * bulk move halfway. A real queue still sees the error, so it can try again.
     */
    public function handle(object $job, Closure $next): void
    {
        try {
            $next($job);
        } catch (TransportExceptionInterface $exception) {
            if (config('queue.default') !== 'sync') {
                throw $exception;
            }

            report($exception);
        }
    }
}
