<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Billing on/off
    |--------------------------------------------------------------------------
    |
    | Off and the platform is free: no trial countdown, no plans or checkout,
    | no payment screens for owners or super-admins, and the billing endpoints
    | answer 404. Restaurants keep full dashboard access whatever their
    | subscription record says. Trials are still recorded on sign-up, so
    | switching billing back on later starts from sensible data.
    |
    */

    'enabled' => (bool) env('BILLING_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Payment gateway
    |--------------------------------------------------------------------------
    |
    | Which implementation of App\Services\Billing\PaymentGateway takes money.
    | "manual" shows the owner payment instructions and waits for a super-admin
    | to confirm the transfer — a real way to bill a handful of restaurants,
    | and the one that works without a provider account.
    |
    | Adding a provider means writing one class, registering it in the map
    | inside AppServiceProvider, and changing this value.
    |
    */

    'gateway' => env('BILLING_GATEWAY', 'manual'),

    /*
    |--------------------------------------------------------------------------
    | Free trial
    |--------------------------------------------------------------------------
    |
    | Days of full access a restaurant gets on registration, before it has to
    | pay. Set to 0 to charge from the moment they sign up.
    |
    */

    'trial_days' => (int) env('BILLING_TRIAL_DAYS', 14),

    /*
    |--------------------------------------------------------------------------
    | Manual payment instructions
    |--------------------------------------------------------------------------
    |
    | Shown on the checkout screen when the manual gateway is in use. Put your
    | bank details or contact instructions here.
    |
    */

    'manual_instructions' => env('BILLING_MANUAL_INSTRUCTIONS'),

    /*
    |--------------------------------------------------------------------------
    | Stripe
    |--------------------------------------------------------------------------
    |
    | Used when BILLING_GATEWAY=stripe. Card details are entered on Stripe's
    | own hosted page, so nothing sensitive reaches this application.
    |
    | The webhook secret is what makes payment trustworthy: without it anyone
    | who can POST to the endpoint could grant themselves a subscription. Get
    | it from the Stripe dashboard when you add the endpoint
    | (POST /api/webhooks/stripe) subscribed to `checkout.session.completed`
    | and `checkout.session.expired`.
    |
    | Locally, `stripe listen --forward-to localhost:8000/api/webhooks/stripe`
    | prints a secret to use instead.
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Frontend URL
    |--------------------------------------------------------------------------
    |
    | Where gateways send the owner back to, and where the sandbox card page
    | lives. Set this for any environment that is not the Vite dev server.
    |
    */

    'frontend_url' => env('APP_FRONTEND_URL', 'http://localhost:5173'),

    'stripe' => [
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),

        // Where Stripe returns the owner after the hosted page. Both point at
        // the SPA's checkout screen, which reads the query flag.
        'success_url' => env('STRIPE_SUCCESS_URL', env('APP_FRONTEND_URL', 'http://localhost:5173').'/checkout?paid=1'),
        'cancel_url' => env('STRIPE_CANCEL_URL', env('APP_FRONTEND_URL', 'http://localhost:5173').'/checkout?cancelled=1'),
    ],

];
