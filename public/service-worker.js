self.addEventListener('activate', (event) => {
    event.waitUntil(self.clients.claim());
});

self.addEventListener('fetch', (event) => {
    const { request } = event;

    if (request.mode !== 'navigate' || request.method !== 'GET'
        || new URL(request.url).origin !== self.location.origin) {
        return;
    }

    // Every page comes from the server. The fallback contains no account data.
    event.respondWith(fetch(request, { cache: 'no-store' }).catch(() => new Response(
        '<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>هوکارو | اتصال برقرار نیست</title><style>body{font:1rem/1.8 system-ui,sans-serif;color:#17482f;background:#faf7ef;margin:12vh auto;padding:0 1.5rem;max-width:28rem}</style><main><h1>اتصال برقرار نیست</h1><p>اتصال اینترنت را بررسی کنید و صفحه را دوباره باز کنید.</p><a href="">تلاش دوباره</a></main></html>',
        {
            status: 503,
            headers: {
                'Content-Type': 'text/html; charset=UTF-8',
                'Cache-Control': 'no-store',
                'X-Robots-Tag': 'noindex, nofollow, noarchive',
            },
        },
    )));
});
