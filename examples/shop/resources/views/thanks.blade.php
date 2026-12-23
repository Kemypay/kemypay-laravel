<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Order {{ $order->reference }}</title>
    <style>body { font-family: system-ui, sans-serif; max-width: 520px; margin: 40px auto; padding: 0 16px; }</style>
</head>
<body>
    <h1>Order {{ $order->reference }}</h1>
    <p id="state">
        @switch($order->status)
            @case('paid') Payment received ({{ $order->payment_method === 'crypto' ? 'crypto' : 'mobile money' }}). Thank you! @break
            @case('expired') This payment expired. <a href="{{ route('shop') }}">Start again</a>. @break
            @case('cancelled') This payment was cancelled. <a href="{{ route('shop') }}">Start again</a>. @break
            @default Waiting for the payment confirmation…
        @endswitch
    </p>

    @if ($order->status === 'pending')
        <script>
            // The status comes from our server: the webhook marks the order paid, the API is the safety net.
            const timer = setInterval(async () => {
                const res = await fetch(@json(route('orders.status', $order)), { headers: { Accept: 'application/json' } });
                const body = await res.json();
                if (body.status !== 'pending') { clearInterval(timer); location.reload(); }
            }, 3000);
        </script>
    @endif
</body>
</html>
