<?php

$default = 'https://github.com/sertso/pet_society/releases/download/android-latest/porchlings.apk';

it('redirects /download to the newest APK on GitHub Releases by default', function () use ($default) {
    expect(config('porchlings.download.apk_url'))->toBe($default);

    $this->get('/download')
        ->assertStatus(302)
        ->assertRedirect($default)
        ->assertCookieMissing('laravel_session');
})->skip(fn () => filled(env('PORCHLINGS_APK_URL')), 'PORCHLINGS_APK_URL is set');

it('uses the configured APK address', function () {
    config(['porchlings.download.apk_url' => 'https://example.com/p.apk']);

    $this->get('/download')->assertStatus(302)->assertRedirect('https://example.com/p.apk');
});
