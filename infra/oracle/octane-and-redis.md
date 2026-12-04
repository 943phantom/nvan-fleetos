# NVAN FleetOS High-Concurrency Tuning (Chapter 10.4)

- **PHP Runtime:** Configure **Laravel Octane** (`OCTANE_SERVER=frankenphp` or `roadrunner`, `--workers=4` matching Oracle Ampere A1's 4 OCPUs) to keep route/DI bootstrap warm in memory.
- **Redis Cache & Queue:** Separate `REDIS_CACHE_DB=1` and `REDIS_QUEUE_DB=2` with `client=phpredis` for sub-millisecond HSN, geofence, and rate-lock lookups.
- **SocketCluster Telematics (`/socketcluster/`):** Configure `SOCKETCLUSTER_WORKERS=2` and Redis broker pub/sub to fan out `10,000+` concurrent truck GPS pings cleanly behind Cloudflare Tunnel.
