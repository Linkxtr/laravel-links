<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="refresh" content="{{ $refreshSeconds }};url={{ $destinationUrl }}">
    <title>Redirecting...</title>
    {!! $pixelsHtml !!}
</head>
<body>
    <noscript>
        <p>Redirecting... <a href="{{ $destinationUrl }}">Continue to destination</a></p>
    </noscript>
    <script>
        (function () {
            var destination = @json($destinationUrl, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            setTimeout(function () {
                window.location.replace(destination);
            }, {{ (int) $delayMs }});
        })();
    </script>
</body>
</html>
