<?php

it('serves the privacy policy publicly', function () {
    config(['porchlings.legal.contact_email' => 'help@example.com']);

    $this->get('/privacy')
        ->assertOk()
        ->assertSee('Porchlings Privacy Policy')
        ->assertSee('AdMob')
        ->assertSee('advertising ID')
        ->assertSee('13')
        ->assertSee('help@example.com')
        ->assertSee(route('delete-account'))
        ->assertDontSee('Pet Society');
});

it('serves the account deletion page publicly', function () {
    config(['porchlings.legal.contact_email' => 'help@example.com']);

    $this->get('/delete-account')
        ->assertOk()
        ->assertSee('Delete your Porchlings account')
        ->assertSee('Delete account and progress')
        ->assertSee('mailto:help@example.com', false)
        ->assertDontSee('Pet Society');
});

it('still renders without a contact email', function () {
    config(['porchlings.legal.contact_email' => '']);

    $this->get('/privacy')->assertOk()->assertDontSee('mailto:', false);
    $this->get('/delete-account')->assertOk()->assertSee('Write to us');
});

it('sets no cookies on the public pages', function () {
    $this->get('/privacy')->assertOk()->assertCookieMissing('laravel_session')->assertCookieMissing('XSRF-TOKEN');
});

it('keeps the public pages out of the web middleware group', function () {
    $middleware = app('router')->getRoutes()->getByName('privacy')->gatherMiddleware();

    expect($middleware)->not->toContain('web')
        ->and(app('router')->gatherRouteMiddleware(app('router')->getRoutes()->getByName('privacy')))
        ->not->toContain(\Illuminate\Session\Middleware\StartSession::class);
});

it('always has a contact email in the default config', function () {
    expect(config('porchlings.legal.contact_email'))->not->toBeEmpty();
});
