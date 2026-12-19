<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · Porchlings</title>
    <style>
        :root { color-scheme: light; }
        body { margin: 0; background: #fbf4e8; color: #3b2f2a; font: 16px/1.6 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        main { max-width: 720px; margin: 0 auto; padding: 32px 20px 64px; }
        h1 { font-size: 1.8rem; line-height: 1.2; margin: 0 0 4px; }
        h2 { font-size: 1.2rem; margin: 32px 0 8px; }
        .muted { color: #7a6a60; font-size: .95rem; }
        a { color: #b5562d; }
        ul, ol { padding-left: 1.3rem; }
        li { margin: 4px 0; }
        .box { background: #fff; border: 1px solid #ecdcc6; border-radius: 12px; padding: 16px 18px; margin: 16px 0; }
        footer { margin-top: 48px; font-size: .9rem; color: #7a6a60; }
    </style>
</head>
<body>
<main>
    @yield('content')
    <footer>
        <a href="{{ route('privacy') }}">Privacy Policy</a> ·
        <a href="{{ route('delete-account') }}">Delete your account</a>
    </footer>
</main>
</body>
</html>
