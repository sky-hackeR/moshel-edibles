# Reliability rollout

1. Install and secure Redis, then enable the `redis` PHP extension (or set `REDIS_CLIENT=predis` and install the compatible client).
2. Deploy the branch and run `php artisan migrate --force`.
3. Set `CACHE_DRIVER=redis`, `SESSION_DRIVER=redis`, and `QUEUE_CONNECTION=redis` from `.env.example`.
4. Run queue workers continuously, for example: `php artisan queue:work redis --queue=mail,default --tries=5 --timeout=120`.
5. Run exactly one scheduler process per deployment target: `php artisan schedule:work`. `onOneServer()` uses Redis to coordinate more than one host.
6. Monitor `failed_jobs` and `outbox_messages`. Re-dispatch failed outbox records after resolving the root cause; their deduplication keys prevent a second normal order-notification event.

The database remains authoritative for payment, stock, orders, idempotency records, and the outbox. Redis is used for throughput, coordination, session sharing, rate limits, and locks.
