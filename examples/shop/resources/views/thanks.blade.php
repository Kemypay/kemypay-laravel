@extends('layouts.shop')

@section('title', 'Order ' . $order->reference)

@section('content')
    <main class="panel thanks">
        @if ($order->status === 'paid')
            <div class="check" aria-hidden="true">
                <svg width="28" height="28" viewBox="0 0 20 20" fill="currentColor"><path d="M8.1 13.4 4.7 10l-1.2 1.2 4.6 4.6 9-9-1.2-1.2z"/></svg>
            </div>
        @endif
        <h1>{{ $order->status === 'paid' ? 'Thank you!' : 'Your order' }}</h1>
        <p>Order <code>{{ $order->reference }}</code></p>
        <p id="state" @class(['paid' => $order->status === 'paid'])>
            @switch($order->status)
                @case('paid') Payment received ({{ $order->payment_method === 'crypto' ? 'crypto' : 'mobile money' }}). Thank you! @break
                @case('expired') This payment expired. <a href="{{ route('shop') }}">Start again</a>. @break
                @case('cancelled') This payment was cancelled. <a href="{{ route('shop') }}">Start again</a>. @break
                @default Waiting for the payment confirmation…
            @endswitch
        </p>
    </main>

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
@endsection
