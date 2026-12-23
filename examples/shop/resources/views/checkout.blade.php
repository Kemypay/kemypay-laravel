<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $product }} · Checkout</title>
    <style>
        body { font-family: system-ui, sans-serif; max-width: 520px; margin: 40px auto; padding: 0 16px; color: #111; }
        .card { border: 1px solid #e5e7eb; border-radius: 12px; padding: 20px; margin-top: 16px; }
        button { background: #111; color: #fff; border: 0; border-radius: 8px; padding: 10px 16px; cursor: pointer; }
        button.link { background: none; color: #111; text-decoration: underline; padding: 0; }
        [role=tab][aria-selected=true] { background: #111; color: #fff; }
        [role=tab] { background: #f3f4f6; color: #111; }
        select, input { padding: 8px; border: 1px solid #d1d5db; border-radius: 8px; width: 100%; box-sizing: border-box; margin: 6px 0 12px; }
        code { word-break: break-all; }
        #status.error { color: #b91c1c; } #status.ok { color: #15803d; }
    </style>
    {{-- kemypay.js + window.kemypay = KemyPay("pk_…"). A secret key here would throw instead of rendering. --}}
    @kemypayJs(['locale' => app()->getLocale()])
</head>
<body>
    <h1>{{ $product }}</h1>

    <form method="post" action="{{ route('checkout.hosted') }}" id="start-form">
        @csrf
        <label for="currency">Currency</label>
        <select id="currency" name="currency">
            @foreach ($prices as $currency => $amount)
                <option value="{{ $currency }}">{{ $amount }} {{ $currency }}</option>
            @endforeach
        </select>
        <button type="button" id="pay">Pay now</button>
        <button type="submit" class="link">or pay on the KemyPay page</button>
        @error('payment') <p id="status" class="error">{{ $message }}</p> @enderror
    </form>

    <div class="card" id="payment" hidden>
        <div role="tablist">
            <button type="button" role="tab" id="tab-crypto" aria-selected="true">Crypto</button>
            <button type="button" role="tab" id="tab-mm" aria-selected="false">Mobile money</button>
        </div>

        {{-- Crypto, from anywhere in the world --}}
        <form id="crypto-form">
            <label for="crypto-choice">Network and crypto</label>
            <select id="crypto-choice"></select>
            <button type="submit">Show the address</button>
            <div id="crypto-payment" hidden>
                <img id="crypto-qr" alt="QR code" width="180" height="180">
                <p>Send exactly <strong id="crypto-amount"></strong></p>
                <p>To <code id="crypto-address"></code></p>
                <p id="crypto-memo-row" hidden>Memo (required): <code id="crypto-memo"></code></p>
            </div>
        </form>

        {{-- Mobile money, where the customer pays from their phone --}}
        <form id="mm-form" hidden>
            <label for="mm-country">Country</label>
            <select id="mm-country"></select>
            <label for="mm-operator">Operator</label>
            <select id="mm-operator"></select>
            <label for="mm-phone">Phone number</label>
            <input id="mm-phone" type="tel" autocomplete="tel" required>
            <button type="submit">Pay from my phone</button>
        </form>
    </div>

    <p id="status" role="status"></p>

    <script>
    (function () {
        const $ = (id) => document.getElementById(id);
        const status = (text, kind) => { $('status').textContent = text; $('status').className = kind || ''; };
        let checkout = null; // { order, client_secret, thanks_url }
        let session = null;

        function explain(error) {
            if (!(error instanceof KemyPay.KemyPayError)) return error.message;
            switch (error.code) {
                case 'PAYMENT_SESSION_CLOSED': return 'This payment is closed (paid, expired or cancelled). Click "Pay now" to start again.';
                case 'ORIGIN_NOT_ALLOWED':
                case 'NO_ALLOWED_DOMAIN': return 'This website is not in the allowed domains of the publishable key.';
                case 'VALIDATION_ERROR': return Object.values(error.fieldErrors).join(' ') || error.message;
                case 'NETWORK_ERROR':
                case 'TIMEOUT': return 'Connection problem. Please try again.';
                default: return error.message + ' (' + error.code + ')';
            }
        }

        // Waits until the session is paid, expired or cancelled. The thank-you page then asks OUR server,
        // which trusts only the webhook and the API, never this page.
        async function follow() {
            const final = await kemypay.pollSession(checkout.client_secret, {
                onUpdate: (s) => {
                    const crypto = s.payment.crypto;
                    if (crypto && ['seen', 'accepted'].includes(crypto.status)) status('Payment seen on the network. Confirming…');
                    else if (s.payment.method === 'mobile_money' && s.payment.status === 'pending') status('Approve the payment on your phone…');
                },
            });
            if (final.status === 'completed' || final.payment.status === 'completed') {
                window.location.href = checkout.thanks_url;
            } else if (final.payment.status === 'failed') {
                status('Payment failed: ' + (final.payment.failure_reason || 'please try again.'), 'error');
            } else {
                status('This payment is ' + final.status + '. Click "Pay now" to start again.', 'error');
            }
        }

        // ── Crypto (worldwide) ──
        async function loadCrypto() {
            const options = await kemypay.getCryptoOptions(checkout.client_secret);
            $('crypto-choice').innerHTML = '';
            for (const network of options.networks) {
                const group = document.createElement('optgroup');
                group.label = network.name;
                for (const c of network.cryptos) group.append(new Option(c.currency + ' on ' + network.name, c.currency + ':' + network.network));
                $('crypto-choice').append(group);
            }
        }
        $('crypto-form').addEventListener('submit', async (event) => {
            event.preventDefault();
            const [currency, network] = $('crypto-choice').value.split(':');
            try {
                const payment = await kemypay.payWithCrypto(checkout.client_secret, { currency, network });
                $('crypto-payment').hidden = false;
                $('crypto-qr').src = payment.qr;
                $('crypto-amount').textContent = payment.amount + ' ' + payment.currency; // network fee included
                $('crypto-address').textContent = payment.address;
                $('crypto-memo-row').hidden = !payment.memo; // when present (TON), the memo is REQUIRED
                $('crypto-memo').textContent = payment.memo || '';
                status('Send the exact amount. This page updates by itself.');
                follow().catch((e) => status(explain(e), 'error'));
            } catch (e) { status(explain(e), 'error'); }
        });

        // ── Mobile money ──
        function fillOperators() {
            const country = (session.mobile_money?.countries || []).find((c) => c.code === $('mm-country').value);
            $('mm-operator').innerHTML = '';
            for (const op of country ? country.operators : []) $('mm-operator').add(new Option(op.name + ' (' + op.total + ' ' + session.currency + ')', op.code));
        }
        $('mm-country').addEventListener('change', fillOperators);
        $('mm-form').addEventListener('submit', async (event) => {
            event.preventDefault();
            try {
                // Never retried automatically: a retry would send a second request to the phone.
                await kemypay.payWithMobileMoney(checkout.client_secret, {
                    country: $('mm-country').value, operator: $('mm-operator').value, phone: $('mm-phone').value,
                });
                status('Approve the payment on your phone.');
                follow().catch((e) => status(explain(e), 'error'));
            } catch (e) { status(explain(e), 'error'); }
        });

        // ── Tabs: only the methods the session offers ──
        function selectTab(crypto) {
            $('tab-crypto').setAttribute('aria-selected', String(crypto));
            $('tab-mm').setAttribute('aria-selected', String(!crypto));
            $('crypto-form').hidden = !crypto;
            $('mm-form').hidden = crypto;
        }
        $('tab-crypto').addEventListener('click', () => selectTab(true));
        $('tab-mm').addEventListener('click', () => selectTab(false));

        // ── Start: our server creates the order and the session ──
        $('pay').addEventListener('click', async () => {
            $('pay').disabled = true;
            status('Preparing the payment…');
            try {
                const res = await fetch(@json(route('checkout')), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                    },
                    body: JSON.stringify({ currency: $('currency').value }), // a choice, never an amount
                });
                const body = await res.json();
                if (!res.ok) throw new Error(body.error || body.message || 'Could not start the payment.');
                checkout = body;
                session = await kemypay.retrieveSession(checkout.client_secret);

                const crypto = session.methods.includes('crypto');
                const mobileMoney = session.methods.includes('mobile_money') && (session.mobile_money?.countries || []).length > 0;
                $('tab-crypto').hidden = !crypto;
                $('tab-mm').hidden = !mobileMoney;
                $('mm-country').innerHTML = '';
                for (const c of session.mobile_money?.countries || []) $('mm-country').add(new Option(c.name, c.code));
                if (mobileMoney) fillOperators();
                if (crypto) await loadCrypto();

                $('payment').hidden = false;
                selectTab(crypto); // crypto first when it is offered
                status('');
            } catch (e) {
                status(explain(e), 'error');
                $('pay').disabled = false;
            }
        });
    })();
    </script>
</body>
</html>
