<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>@include('partials.head', ['title' => 'SSK Laba Dami | Get notified'])</head>
<body class="staff-body">
<main style="min-height:100vh;display:grid;place-items:center;padding:24px">
    <section class="staff-card" style="max-width:420px;text-align:left">
        <p class="eyebrow">SSK Laba Dami</p>
        <h1 style="font-size:22px;margin-bottom:8px">Get a message when your laundry is ready</h1>
        <p style="color:var(--staff-muted);margin-bottom:18px">Order {{ $code }}. Tap the button and allow notifications. We will notify this device when your order is ready for pickup.</p>
        <button class="save-button" id="enable" type="button">Notify me</button>
        <ul id="steps" style="list-style:none;padding:0;margin:14px 0 0;font-size:13px;display:grid;gap:4px"></ul>
        <button class="outline-action" id="test" type="button" hidden style="margin-top:12px">Check notifications</button>
        <p id="status" class="save-notice" style="margin-top:12px"></p>
    </section>
</main>
<script type="module" nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
    import { initializeApp } from 'https://www.gstatic.com/firebasejs/10.12.2/firebase-app.js';
    import { getMessaging, getToken, onMessage } from 'https://www.gstatic.com/firebasejs/10.12.2/firebase-messaging.js';

    const config = @json($web['firebase']);
    const vapidKey = @json($web['vapidKey']);
    const subscribeUrl = @json($subscribeUrl);
    const testUrl = @json($testUrl);
    const status = document.getElementById('status');
    const steps = document.getElementById('steps');
    const csrf = () => document.querySelector('meta[name="csrf-token"]').content;

    const step = (ok, text) => {
        const li = document.createElement('li');
        li.textContent = (ok ? '✓ ' : '✗ ') + text;
        li.style.color = ok ? '#14553e' : '#af3b2c';
        steps.appendChild(li);
    };

    document.getElementById('enable').addEventListener('click', async () => {
        steps.innerHTML = '';
        status.textContent = '';
        try {
            if (!('serviceWorker' in navigator) || !('Notification' in window)) {
                step(false, 'This browser cannot receive notifications. Open this page in Chrome (Android) or Safari after adding it to the Home Screen (iPhone).');
                return;
            }
            const permission = await Notification.requestPermission();
            step(permission === 'granted', permission === 'granted' ? 'Notifications allowed' : 'Allow notifications in your browser settings, then try again.');
            if (permission !== 'granted') return;

            const registration = await navigator.serviceWorker.register('/firebase-messaging-sw.js');
            await navigator.serviceWorker.ready;
            step(!!registration.active, registration.active ? 'Browser ready' : 'Your browser is still starting notifications.');

            const messaging = getMessaging(initializeApp(config));
            const token = await getToken(messaging, { vapidKey, serviceWorkerRegistration: registration });
            step(!!token, token ? 'Device connected' : 'Unable to connect this device. Try again.');

            // When this page is open on screen, Google hands the push to the page instead of showing it: show it ourselves.
            onMessage(messaging, (payload) => {
                const n = payload.notification || {};
                registration.showNotification(n.title || 'Your laundry is ready', { body: n.body || '', icon: n.icon || undefined, requireInteraction: true });
            });

            const res = await fetch(subscribeUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
                body: JSON.stringify({ token }),
            });
            step(res.ok, res.ok ? 'Saved for this order' : 'Could not save notifications for this order. Try again.');
            if (!res.ok) return;

            status.textContent = 'All set! We will notify you when your laundry is ready.';
            // Proof that this phone can show notifications at all.
            await registration.showNotification('Notifications are on', { body: 'You will get a message here when your laundry is ready.' });
            step(true, 'Look for “Notifications are on” on this device.');
            document.getElementById('test').hidden = false;
        } catch (e) {
            step(false, 'Could not enable notifications. Check your connection and browser permissions, then try again.');
        }
    });

    document.getElementById('test').addEventListener('click', async () => {
        status.textContent = 'Sending…';
        try {
            const res = await fetch(testUrl, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() } });
            const r = await res.json();
            status.textContent = r.result === 'sent'
                ? 'Check your notifications in a few seconds. If nothing appears, switch apps or lock your screen.'
                : 'Could not deliver the notification. Check your browser permissions and try again.';
        } catch (e) {
            status.textContent = 'Could not send the notification. Check your connection and try again.';
        }
    });
</script>
</body>
</html>
