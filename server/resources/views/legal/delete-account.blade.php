@php($email = config('porchlings.legal.contact_email'))
@extends('legal.layout')
@section('title', 'Delete your account')
@section('content')
<h1>Delete your Porchlings account</h1>
<p class="muted">Porchlings, a cozy cat game for Android</p>

<div class="box">
    <h2 style="margin-top:0">The quickest way: in the game</h2>
    <ol>
        <li>Open Porchlings.</li>
        <li>Tap the gear icon to open Settings.</li>
        <li>Tap "Delete account and progress", then tap it again to confirm.</li>
    </ol>
    <p>Your account is deleted right away.</p>
</div>

<h2>Delete without the app</h2>
<p>You do not need to install the game again.
@if ($email)
    Write to <a href="mailto:{{ $email }}?subject=Porchlings%20account%20deletion">{{ $email }}</a>
@else
    Write to us
@endif
with the subject "Porchlings account deletion". Include your Player ID (shown in the game's Settings) if
you know it. If you don't, tell us roughly when you played and the names of your cats, so we can find
your account. We delete it and confirm by email within 30 days.</p>

<h2>What is deleted</h2>
<ul>
    <li>Your account: Player ID, sign-in tokens and, if linked, the Google account identifier.</li>
    <li>All game data: cats and their names, bonding progress, yard, items, gold and its history,
        mini-game and rewarded-ad records.</li>
</ul>
<p>Nothing is kept after deletion, except that copies in our hosting provider's backups disappear when
those backups expire, normally within 30 days. Data that Google collected for ads is handled by Google;
see the <a href="{{ route('privacy') }}">Privacy Policy</a>.</p>
@endsection
