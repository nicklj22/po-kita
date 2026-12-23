# Map

## Words

| Word | Meaning |
|---|---|
| Batch | One PO: products, an opening and closing time, a down-payment rule, and its own link |
| DP | Down payment. Paid when ordering; the rest is asked for when the goods are ready |
| Quota | How many of a product can be sold. Empty means no limit |
| Time to pay | Hours a new order may stay unpaid. After that it expires and gives its quota back. Empty means no limit |
| Fulfilment | Pending → Processing → Ready → Shipped (or Picked up) → Completed, one step at a time |
| Shipping fee | Set for the whole batch, or per order by the seller. Empty means not set yet, and the order cannot be marked ready |
| Partly paid | The down payment is in, or the shipping fee was added after the buyer paid |

## Where things are

| Looking for | Place |
|---|---|
| Placing an order, stock check | `app/Actions/PlaceOrder.php` |
| Payment and order rules | `app/Models/Order.php`, `app/Models/Payment.php` |
| Telling buyers that a PO or order was cancelled | `app/Notifications/OrderCancelled.php`, sent from `BatchStatusController` and `Order::updateFulfillmentStatus()` |
| News for the buyers of a batch | `BatchUpdateController.php`, `app/Notifications/BatchAnnouncement.php` |
| WhatsApp messages a seller sends by hand | `app/Enums/WhatsAppMessage.php` |
| WhatsApp messages the app sends by itself | `app/Notifications/Channels/WhatsAppChannel.php`, `toWhatsApp()` in each `BuyerNotification`. Off without `FONNTE_TOKEN` |
| Items the seller could not get, and refunds | `Order::setUnavailable()`, `Order::refundOwed()`, `Order::markRefunded()` |
| Reviews: who may write one, saving it, and the short name | `Order::canBeReviewed()`, `saveReview()`, `shortCustomerName()`; admins remove one in `Admin/ReviewController.php` |
| Order history | `app/Models/OrderEvent.php`, written only through `Order::logEvent()` |
| Batch rules | `app/Models/Batch.php` |
| Allowed statuses and their labels | `app/Enums/` |
| Sample QRIS for stores without their own code | `resources/views/components/sample-qris.blade.php` |
| Emails to buyers, alerts to sellers | `app/Notifications/` (`BuyerNotification`, `SellerAlert`) |
| Timed jobs: close batches, expire unpaid orders, reminders | `app/Console/Commands/`, `routes/console.php` |
| Password rules, and the checklist that shows them | `AppServiceProvider::configureDefaults()`, `components/new-password.blade.php` |
| Rupiah, WIB time, WhatsApp number format | `app/helpers.php` |
| Buyer pages | `resources/views/public`, `checkout`, `orders/track.blade.php`, layout `layouts/public` |
| Live cart | `resources/views/components/⚡batch-cart.blade.php` |
| Seller and admin pages | `resources/views/batches`, `orders`, `payments`, `admin`, layout `layouts/app` |
| Demo data | `database/seeders/DatabaseSeeder.php` |

## Rules that must not break

1. **Stock:** quota is checked with the product rows locked. Never check quota outside `PlaceOrder`.
2. **Money:** `amount_paid` changes only in `Order::recordPayment()`, with the order row locked, and only for a pending payment. A second approval then counts once.
3. **Prices** are copied to the order when it is placed. Editing a product never changes an existing order.
4. **Payments** count only after the seller approves the transfer proof. Nothing the buyer sends marks an order paid.
5. **Buyer links** are signed. The signature is checked before the order is looked up, so nobody can guess order codes. A lost link comes back only with the code and the last four WhatsApp digits, and wrong tries are limited per code.
6. **Authorization** is on the route (`can:update,batch`), not in the view.
7. **Emails, WhatsApp messages and alerts** are sent after the transaction commits. When one of them fails, the change stays and the others still go out.
8. Money is a whole number of rupiah. Times are stored and shown in WIB.
9. **Deadlines** are part of the quota query (`Order::active()`), never left to a timed job. A transfer proof waiting for the seller stops the clock.
10. **Reviews** come only from completed orders, one per order. The seller can read them but never change or delete them, and a public page never shows the buyer's full name.

## Traps

- Emails and seller alerts wait for the queue worker. WhatsApp messages do not. `composer run dev` starts it; `php artisan serve` alone does not.
- Loading a relation lazily throws an error outside production: add it to `with()` or `load()`.
- After changing CSS or JS, run `npm run build`, or keep `npm run dev` running.
- XAMPP brings MariaDB 10.4 and often an older PHP. PHP must be 8.3 or newer.
- Everything a user reads goes through `__()` or `trans_choice()`.
- The sample QRIS on the order page cannot receive money. It holds plain text and goes away once the seller adds a QRIS image.
