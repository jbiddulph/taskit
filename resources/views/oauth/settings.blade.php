<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Muse integration · ZapTask</title>
</head>
<body>
    <main>
        <nav><a href="{{ route('platform.settings') }}">Back to ZapTask Platform</a></nav>
        <h1>Muse integration</h1>
        @if (session('success'))
            <p role="status">{{ session('success') }}</p>
        @endif
        <p>Use this URL when adding ZapTask as a custom connector in Muse.</p>
        <p><code>{{ $endpoint }}</code></p>
        <form method="post" action="{{ route('platform.muse.disconnect') }}">
            @csrf
            @method('DELETE')
            <button type="submit">Revoke my Muse access</button>
        </form>
    </main>
</body>
</html>
