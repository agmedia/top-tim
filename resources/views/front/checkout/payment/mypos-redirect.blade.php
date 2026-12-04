<!doctype html>
<html lang="{{ current_locale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('front/cart.placanje') }} | myPOS</title>
</head>
<body>
    <form id="mypos-payment" method="post" action="{{ $ActionUrl }}">
        @foreach ($FormData as $name => $value)
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endforeach
        <button type="submit">{{ __('front/cart.nastavi_na_karticu') }} – myPOS</button>
    </form>
    <script>document.getElementById('mypos-payment').submit();</script>
</body>
</html>
