### Rate limiting

`RateLimited` is opt-in per endpoint. Its required integer options are `limit` and `window_seconds` (both at least 1). `key` defaults to `ip`; `user`, `ip_user`, and `field` are also supported. `field` requires the request parameter name in `field`. `bucket` defaults to the endpoint ID; endpoints sharing a bucket share their budget. Different window lengths are separate budgets.

Windows are fixed and aligned to Unix time, so bursts across a boundary can consume two windows. IPv6 addresses are grouped by /64. Configure trusted proxies with `security.rate_limit.trusted_proxies` only when appropriate; otherwise forwarded headers are not trusted by default. Set `security.rate_limit.enabled` to `false` to disable the gate.

The database store uses atomic upserts on PostgreSQL, SQLite 3.35+, and MySQL; MSSQL is unsupported. Run the migration and schedule `security:prune-rate-limits`. An exceeded limit emits `RateLimitExceededEvent` (which includes the unhashed key value) and throws `TooManyRequestsException`. The API exception response handler must copy HTTP exception headers and include `retry_after` in the response body.