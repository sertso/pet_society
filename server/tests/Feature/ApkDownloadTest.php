<?php

it('redirects /download to the newest APK', function () {
    $this->get('/download')
        ->assertRedirect('https://github.com/sertso/pet_society/releases/download/android-latest/porchlings.apk')
        ->assertCookieMissing('laravel_session');
});

it('uses the configured APK address', function () {
    config(['porchlings.download.apk_url' => 'https://example.com/p.apk']);

    $this->get('/download')->assertRedirect('https://example.com/p.apk');
});
