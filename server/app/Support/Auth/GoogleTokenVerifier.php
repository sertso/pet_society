<?php

namespace App\Support\Auth;

interface GoogleTokenVerifier
{
    /** Returns Google's account id (`sub`) for a valid ID token meant for this app, else null. */
    public function verify(string $idToken): ?string;
}
