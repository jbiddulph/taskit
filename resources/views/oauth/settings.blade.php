<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>MCP integrations · ZapTask</title>
</head>
<body>
    <main>
        <nav><a href="{{ route('platform.settings') }}">Back to ZapTask Platform</a></nav>
        <h1>MCP integrations</h1>
        @if (session('success'))
            <p role="status">{{ session('success') }}</p>
        @endif
        <p>Use this URL when adding ZapTask as a custom connector.</p>
        <p><code>{{ $endpoint }}</code></p>
        @if ($museEnabled)
            <form method="post" action="{{ route('platform.muse.disconnect') }}">
                @csrf
                @method('DELETE')
                <button type="submit">Revoke my Muse access</button>
            </form>
        @endif
        @if ($chatgptEnabled)
            <form method="post" action="{{ route('platform.muse.disconnect') }}">
                @csrf
                @method('DELETE')
                <input type="hidden" name="connector" value="chatgpt">
                <button type="submit">Revoke my ChatGPT access</button>
            </form>
        @endif
    </main>
</body>
</html>
