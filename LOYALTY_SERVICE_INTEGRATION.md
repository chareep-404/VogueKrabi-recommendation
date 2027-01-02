# Loyalty service integration

This change proposes how the existing PHP/MySQL storefront and operations app can use the new ASP.NET Core / SQL Server loyalty service without maintaining two writable point balances.

## Ownership

| Existing PHP/MySQL app | Loyalty service |
| --- | --- |
| Product catalog, categories, product imagery and recommendations | Member identity and member sessions |
| Public storefront and navigation | Email OTP challenges and verification |
| Current staff screens and POS file upload/preview | Member point account and append-only point ledger |
| Import parsing and validation UI | Idempotent purchase/import events, point rules and balances |
| Product browsing history | Reward redemption decision, coupon issuance and coupon redemption |

The PHP app becomes the web presentation and catalog/operations surface. It must call the loyalty API for member balance, member history, redeemable rewards, redemption and coupon status. Its legacy `members.points_balance` and `redemption_requests` values must not remain a second writable source of truth after cutover.

## Integration rules

1. Keep catalog and recommendation data in MySQL. Keep member identity, OTP/session secrets, point accounts, point ledger, redemption and coupons in SQL Server.
2. Keep the POS import preview. At commit time, send normalized purchase/member events to the loyalty service with stable source transaction IDs and idempotency keys. Do not copy a mutable imported balance. Represent an approved opening balance as one auditable opening ledger event with its POS batch/source reference.
3. Preserve existing `member_code` as a legacy lookup identifier. Link it only after duplicate phone/member checks and an agreed identity-verification process. Email OTP alone does not establish ownership of a POS phone number.
4. Keep the PHP admin session for catalog operations. Before granting staff point adjustments, coupon redemption or reward publishing, add service-to-service credentials and staff authorization. Never trust browser-supplied member IDs, balances, prices, point amounts or approval status.
5. Choose one owner for reward definitions and inventory before enabling admin writes. Recommended first cut: the loyalty service owns reward read/redeem decisions; PHP displays service-provided rewards. Avoid dual writes.
6. Use an outbox or retryable import receipt around POS-to-API events. Report per-row results and safely retry a batch without double credit.
7. The current PHP app reserves points/stock and waits for staff approval; the new system design supports coupons. Do not silently switch approval behavior to immediate coupon issuance. Confirm which reward types need approval.

## Member screen/API mapping

- `public/index.php`: retain product browsing/recommendations; fetch member points/reward CTA from API for authenticated members.
- `public/login.php`: replace member password login/activation with phone lookup + email OTP after identity-linking policy is approved. Keep Admin login separate.
- `public/member.php`: render available points, held/pending points, POS freshness, ledger history and redemption/coupon status from API.
- `public/redeem.php`: become a CSRF-protected API adapter. The service owns balance/inventory checks and idempotent transaction; PHP must not decrement a local balance.
- `public/admin/import.php`: retain upload/preview; post normalized data to the loyalty service on final commit.



## Product and member data to reuse from this repository

- The storefront at `public/index.php` already combines product catalogue browsing, categories, customer interest tracking and recommendations based on interest/popularity. Keep those shopping/discovery surfaces and let member loyalty add a signed-in balance/reward context.
- `public/member.php` distinguishes available, held/pending and POS balance, and displays the POS import freshness. The member summary API should return these as separate fields; the screen must never show pending held points as a completed spend.
- `public/redeem.php` reserves points and inventory transactionally and uses a request token to avoid duplicate requests. Preserve that safety at the service boundary with API idempotency and one authoritative inventory/point transaction.
- Existing redemption states are pending, approved, rejected, fulfilled and cancelled. The approved physical reward tells members to pick up at the customer service counter on floor 1. Show these states as text and keep this approval flow until the business chooses which rewards can issue coupons immediately.
- `public/admin/import.php` supports POS file upload and preview for TXT, CSV and spreadsheet formats before committing a batch. Keep preview and row-level error feedback. Final commit sends normalized events to the loyalty API with retry-safe source transaction IDs.
- The current README says 25 THB earns 1 point and includes seeded sample balances/rewards. Treat these as existing implementation facts, not automatically approved rules for the new service. Confirm earning amount, eligible spend, expiry and reward policy before cutover.
- Existing member login uses member code/password with an Admin-issued activation. Keep a verified account-linking step for legacy member codes when introducing email OTP; email control alone does not verify the imported phone.

The local member prototype now displays available points, held points, POS total and import freshness, and shows a pending redemption state. Those values are mock content only.

## Phases

1. Agree on member identifier mapping, reward approval vs instant issue, POS event format, staff permissions and service authentication.
2. Add API DTOs/error conventions and read-only member summary, ledger and rewards endpoints; wire behind a feature flag with rollback.
3. Add email OTP enrollment/login and safe legacy account-linking.
4. Add POS batch/event idempotency and audited opening-balance conversion; reconcile legacy records before cutover.
5. Move inventory/points reservation and redemption state to one service transaction; connect Admin approval/fulfillment or coupon scanner after policy decision.
6. Reconcile and cut over; disable old write paths before removing legacy fields in a separate migration.

## Design

The existing repo uses the VOGUE red/gold/neutral tokens in `public/css/tokens.css`. The current Figma member screen uses dark green. The local prototype uses the existing `--vg-*` red/gold/neutral palette. The Figma MCP call limit blocked edits to the Figma file during this pass; align it to the same palette once access is available.

## Status

This is an integration boundary proposal. The companion service currently has an API shell, SQL schema and static prototype. Loyalty endpoints and PHP adapters are not implemented yet. No customer records or production database were changed.
