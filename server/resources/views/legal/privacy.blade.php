@php($email = config('porchlings.legal.contact_email'))
@extends('legal.layout')
@section('title', 'Privacy Policy')
@section('content')
<h1>Porchlings Privacy Policy</h1>
<p class="muted">Last updated: {{ config('porchlings.legal.policy_updated') }}</p>

<p>Porchlings is a cozy cat game for Android, made by an independent developer in Georgia
("we", "us"), who is responsible for your data (contact details at the end of this page). This policy explains what data the game uses, why, who else receives it, and how you
can delete it. We collect as little as we can: you can play without giving us your name, email or
phone number.</p>

<h2>Who the game is for</h2>
<p>Porchlings is meant for players aged 13 and over. It is not directed at children under 13, and we
do not knowingly collect personal data from them. If you believe a child under 13 has given us data,
write to us and we will delete it.</p>

<h2>Data we collect</h2>
<ul>
    <li><strong>Account identifier.</strong> When you first open the game we create a guest account with
        a random numeric Player ID and a sign-in token that stays on your device.</li>
    <li><strong>Google account identifier (optional).</strong> If you choose "Sign in with Google", Google
        sends our server a signed sign-in token, which may include your name, email address and profile
        picture. We use the token only to check the sign-in, keep only Google's account identifier for our
        game (the <code>sub</code> value), and discard the rest. We do not store your name, email address or
        profile picture.</li>
    <li><strong>Game data.</strong> Your game language setting, the time you last played, your cats, bonding progress, the names you give your cats, your yard,
        items, gold balance and the history of gold earned and spent, mini-game results, and timestamps
        of your actions (for example, when you last fed the cats).</li>
    <li><strong>Rewarded ad records.</strong> When you choose to watch a video for a reward, we store
        which reward you chose, whether Google confirmed the video was watched, and Google's transaction
        ID, so a reward is granted only once.</li>
    <li><strong>Technical data.</strong> Our server and hosting provider see your IP address and basic
        request information while the game talks to the server. We use it for security and rate limiting
        (to stop abuse) and to fix errors; we do not store it with your account or build profiles from it.
        Server logs are deleted automatically within 30 days.</li>
</ul>
<p>Settings such as music on/off and your sign-in token are stored on your device only.</p>
<p><strong>Notifications.</strong> If you allow it, the game schedules a reminder on your device (for
example, that a cat may leave). It is created and stored only on your device; we do not send push
notifications and no notification data reaches our server. You can turn it off in Android settings.</p>

<h2>How we use data</h2>
<ul>
    <li>To run the game: save your progress, decide visits and rewards on the server, and keep the game fair.</li>
    <li>To let you keep your progress on a new device if you signed in with Google.</li>
    <li>To grant rewards for videos you chose to watch.</li>
    <li>To protect the service from cheating and abuse.</li>
</ul>
<p>We do not sell your data and we do not use it for our own advertising profiles.</p>

<h2>Advertising (Google AdMob)</h2>
<p>The game has optional rewarded videos: an ad is shown only when you tap to watch one in exchange
for an in-game reward. These ads are provided by Google AdMob. When an ad is requested, the Google
Mobile Ads SDK on your device collects data such as your device's advertising ID, IP address, device
and app information, and ad interactions, and sends it to Google. Google uses it to show ads, measure
them, and prevent fraud, and, where you allow it, to personalize ads. Ads are limited to content
suitable for a general audience.</p>
<p>To confirm a reward, the game passes Google your Player ID and a one-time reward ID; Google sends
them back to our server when the video ends, so we know which player to reward.</p>
<p>In the European Economic Area, the United Kingdom, Switzerland and other places where the law
requires it, the game asks for your consent through Google's consent message before any ad is
requested, and you can change your choice at any time in the game's Settings ("Ad privacy choices", shown where this choice is required). You can
also reset or delete your advertising ID in your Android settings.</p>
<p>See <a href="https://policies.google.com/technologies/partner-sites" rel="noopener">How Google uses
information from sites or apps that use its services</a> and the
<a href="https://policies.google.com/privacy" rel="noopener">Google Privacy Policy</a>.</p>

<h2>Google Sign-In</h2>
<p>Signing in with Google is optional. Google handles the sign-in and sends us a verified token, from
which we keep only the account identifier described above.</p>

<h2>Other people in the game</h2>
<p>There is no chat. The only text you can write is the name of your cats. Names pass through a filter
for offensive words.</p>

<h2>Who receives data</h2>
<ul>
    <li><strong>Hosting providers</strong> (currently Railway and Neon) store and run our server and
        database for us. Your data may be processed in countries other than your own, including the
        United States and the European Union. When data leaves the EEA or the UK, it is protected by the
        safeguards in our providers' data processing terms, such as the European Commission's Standard
        Contractual Clauses.</li>
    <li><strong>Google</strong>, for AdMob ads, Google Sign-In and Google Play.</li>
</ul>
<p>We may also disclose data if the law requires it.</p>

<h2>Security</h2>
<p>All traffic between the game and our server is encrypted (HTTPS). Access to the server and
database is limited to the developer.</p>

<h2>How long we keep data</h2>
<p>We keep your account and game data for as long as your account exists. When you delete your
account, your account, cats, items, gold history and ad records are deleted from our database
immediately; copies in hosting backups disappear when those backups expire, normally within 30 days.</p>

<h2>Deleting your data</h2>
<ul>
    <li><strong>In the game:</strong> open Settings (the gear icon), tap "Delete account and progress", then tap it again to confirm.
        This deletes your account and all game data at once.</li>
    <li><strong>On the web:</strong> see <a href="{{ route('delete-account') }}">{{ route('delete-account') }}</a>.</li>
</ul>
<p>A guest account that was never linked to Google exists only on the device where it was created.
If you uninstall the game or lose the device, neither you nor we can sign in to that account again,
so we cannot verify that it is yours. You can still ask us to delete it by email; see the deletion page above.</p>

<h2>Your rights</h2>
<p>Depending on where you live (for example under the GDPR), you can ask to access, correct, delete or
receive a copy of your data, object to or restrict its processing, and withdraw consent. Our legal
bases are performing our agreement with you (running the game), our legitimate interest (security and
fraud prevention) and your consent (personalized ads, where required). You can also complain to your
local data protection authority.</p>

<h2>Changes</h2>
<p>If this policy changes, we will update the date above, and tell you in the game when the change matters.</p>

<h2>Contact</h2>
@if ($email)
<p>Email: <a href="mailto:{{ $email }}">{{ $email }}</a></p>
@endif
<p>Please include your Player ID (shown in the game's Settings) when your question is about your account.</p>
@endsection
