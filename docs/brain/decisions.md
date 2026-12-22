# Decisions

Newest first. Each entry: what was decided, and why.

## 2026-12: the lecturer's technology recommendations

| Recommendation | Decision | Why |
|---|---|---|
| Convex, Supabase, Firebase or MySQL | **Keep MySQL** | It is on the list. Orders need row locks and transactions so that stock is never oversold. Convex or Firebase would mean rewriting the backend. Stock already refreshes on the page every 30 seconds |
| Localization | **Added** | Buyers and sellers are Indonesian, but the app was English only |
| Real seeder | **Improved** | The seeder had little data and "Placeholder photo" pictures. Now it has dated orders, product photos, and a receipt per transfer |
| Authentication | **Already complete** | Sign-up, email verification, password reset, two-factor, passkeys, roles and rate limits exist. Google login could be added later, but needs a Google account and keys |
| Bootstrap, Bulma or Material UI | **Not added** | Flux UI already is the component library. A second one would fight with Tailwind over the same styles and make pages heavier |
| Deep linking | **Extended** | Shareable, signed links existed. Changing a link broke the shared ones; now the old link still works, and products have their own link |

## 2026-12: design direction

The logo's own orange and navy, and the *nota* (sales receipt) as the visual theme. See [design.md](design.md).
Turned down: plain Swiss-style minimal (too close to what it was) and playful green blocks (no link with the logo).

## 2026-12: Midtrans removed

Buyers pay by transfer or QRIS and send a proof, and the seller approves it. Midtrans needed an account, keys and a webhook, and was never switched on.
A store without its own QRIS image shows a sample code, clearly marked as one that cannot be paid.

## 2026-12: items the seller could not get

The seller enters how many pieces are missing, and the order's total goes down. Those pieces keep their quota, because there are none left to sell.
What the buyer paid over the new total has to be sent back, and the seller uploads the transfer proof. The buyer sees it on the order page.
When every piece is missing, the seller cancels the order instead.

## Earlier

- Buyers have no account: a jastip buyer orders from a link in a chat and will not sign up for it.
- PO-Kita never sends money. Sellers transfer a refund by themselves, then upload the proof.

