<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Connect {{ $client->name }} to ZapTask</title>
</head>
<body>
    <main>
        <h1>Connect {{ $client->name }} to ZapTask</h1>
        <p>Signed in as {{ $user->email }} for {{ $user->company->name }}.</p>
        <p>This connection requests permission to:</p>
        <ul>
            @foreach ($scopes as $scope)
                <li>{{ $scope->description }}</li>
            @endforeach
        </ul>
        <form method="post" action="{{ route('passport.authorizations.approve') }}">
            @csrf
            <input type="hidden" name="auth_token" value="{{ $authToken }}">
            <button type="submit">Allow access</button>
        </form>
        <form method="post" action="{{ route('passport.authorizations.deny') }}">
            @csrf
            @method('DELETE')
            <input type="hidden" name="auth_token" value="{{ $authToken }}">
            <button type="submit">Deny access</button>
        </form>
        <p><a href="{{ route('platform.muse.settings') }}">Manage connector access in ZapTask</a></p>
    </main>
</body>
</html>
