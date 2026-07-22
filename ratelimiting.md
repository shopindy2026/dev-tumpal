# Advanced Merchant Authentication Rate Limiting TODO

> **Status: Deferred (2026-07-17).** The advanced login, registration-device,
> Turnstile, shared-network, monitoring, and infrastructure controls below are
> intentionally postponed. Resume from this document as the source of truth;
> do not create a separate implementation list.

The first protection layer currently provides:

- Merchant login: 5 attempts per minute, keyed by normalized email and IP address.
- Merchant registration: 3 attempts per hour, keyed by IP address.
- Password-reset and verification-email resend limits remain separate.

## Login

- [ ] Add an account-wide limiter so rotating proxy IPs cannot bypass protection for one email address.
- [ ] Add a separate IP-wide limiter to detect password spraying across many accounts.
- [ ] Introduce progressive delays or a challenge after repeated failures.
- [ ] Add Cloudflare Turnstile or an equivalent server-verified challenge for suspicious traffic.
- [ ] Notify merchants about sustained suspicious login activity without exposing submitted credentials.
- [ ] Record security events with privacy-conscious IP, user-agent, account, and outcome metadata.
- [ ] Avoid permanent account lockouts that attackers could use to deny service to merchants.

## Registration

- [ ] Add a server-verified Turnstile or equivalent challenge.
- [ ] Add signed first-party device/session identifiers as an additional limiter signal.
- [ ] Evaluate subnet-level IPv4 and IPv6 limits with safeguards for shared networks.
- [ ] Limit verification email delivery by destination, device/session, and network. Current pending-registration code delivery has resend cooldown and per-registration limits, but the broader destination/device/network controls remain deferred.
- [x] Delay permanent account, store, trial, domain, and payment provisioning until email verification.
- [ ] Detect disposable email providers and abnormal signup velocity as risk signals, not hard proof.
- [x] Store new unverified registrations as temporary pending records for 30 minutes and prune expired records automatically.
- [ ] Define retention and remediation rules for legacy permanent accounts that remain unverified.

## Infrastructure And Operations

- [ ] Verify Laravel trusts forwarding headers only from known reverse proxies.
- [ ] Centralize authentication-abuse metrics and alert thresholds.
- [ ] Document support procedures for false positives and temporary blocks.
- [ ] Load-test limiter storage and ensure all application nodes use the same cache backend.
- [ ] Review thresholds using production metrics before tightening them.
