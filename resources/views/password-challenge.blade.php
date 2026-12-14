<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Password Protected Short Link</title>
</head>
<body>
    <main>
        <h1>Password Required</h1>
        <p>This destination URL for <code>{{ $slug }}</code> is password protected.</p>

        @if (! empty($error))
            <p role="alert">{{ $error }}</p>
        @endif

        <form method="POST" action="{{ $actionUrl }}">
            @csrf
            <label for="password">Password</label>
            <input id="password" type="password" name="password" required autocomplete="current-password">
            <button type="submit">Unlock Link</button>
        </form>
    </main>
</body>
</html>
