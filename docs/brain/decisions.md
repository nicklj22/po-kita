# Decisions

Newest first. Each entry: what was decided, and why.

## 2026-12: buyers are emailed when a PO or order is cancelled

One email per order, for orders that are not sent yet. It says what the buyer paid and that it comes back.
Cancelling a PO does not cancel its orders: the seller still does that and refunds each one, and the buyer gets no second email for it. An order that already expired is cancelled without an email.
Money approved after a refund opens the order again, so the seller can send that back too.

## 2026-12: automatic WhatsApp messages through Fonnte

Every buyer gives a WhatsApp number, but email is optional, so many buyers heard nothing. With a Fonnte token, every buyer email is also sent on WhatsApp. Without one nothing changes. Setup and limits are in the README.

- All messages of one request go out in one call, after the page is done, with or without a queue worker. The live site has none, so 100 calls would keep it busy for minutes.
- Fonnte waits 5 to 10 seconds between two messages, because WhatsApp blocks numbers that send fast.
- The link preview is off. To make one, Fonnte would open the buyer's private order link.
- A failed message is logged and not sent again. After a timeout nobody knows if it was sent, and a buyer should not get it twice.
- The messages never say "reply with your account number", as the seller's own buttons do. The answer would go to the connected number, not to the seller.

## 2026-12: reviews from real buyers

The buyer of a completed order rates the seller from 1 to 5 on the order page, without an account, and can change it later. Someone who never ordered has no such page. This does not stop a seller who places an order in their own store and rates it; buyers can report that.
Only an admin can remove a review. If the seller could, only good ones would stay. The buyer can write a new one after that.
An order with a partial refund still counts, because the buyer has the goods. The page of a suspended seller hides the reviews together with the POs, and they come back with the store.
Public pages show "Eka P." and not the full name, and only the first letter of a single name.

## 2026-12: a working example PO on the home page

Visitors can order as a buyer and see the seller's recap change, instead of only reading about it. It runs in the browser (`resources/js/demo.js`) and saves nothing. Turned down: moving backgrounds and scroll effects, which look busy but explain nothing.

## 2026-12: Bootstrap 5 instead of Flux UI and Tailwind

The course teaches Bootstrap with Laravel (session 3) and uses it in the Blade session. The project should show Laravel, so the front end uses plain Blade components and classes that the whole class can read. Flux and Tailwind were removed, not kept beside it: two libraries would fight over the same styles.
Livewire stays only where a page must change without reloading: the cart and the account settings.
Given up: ready-made Flux components. Ours are in `resources/views/components`.

## 2026-12: design direction "Gagang + Jendela"

Handle arches from the logo's bag, and one navy window per page, in five colours chosen by the team. See `DESIGN.md`. It replaces the *nota* direction below.

## 2026-12: the lecturer's technology recommendations

| Recommendation | Decision | Why |
|---|---|---|
| Convex, Supabase, Firebase or MySQL | **Keep MySQL** | It is on the list. Orders need row locks and transactions so that stock is never oversold. Convex or Firebase would mean rewriting the backend. Stock already refreshes on the page every 30 seconds |
| Localization | **Added** | Buyers and sellers are Indonesian, but the app was English only |
| Real seeder | **Improved** | The seeder had little data and "Placeholder photo" pictures. Now it has dated orders, product photos, and a receipt per transfer |
| Authentication | **Already complete** | Sign-up, email verification, password reset, two-factor, passkeys, roles and rate limits exist. Google login could be added later, but needs a Google account and keys |
| Bootstrap, Bulma or Material UI | **Bootstrap, added later** | At first not added, because Flux UI already was the component library. Now it replaces it, see below |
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

