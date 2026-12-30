# How it works

## A payment, step by step

```mermaid
sequenceDiagram
    participant C as Customer
    participant S as Your shop
    participant H as Happy Pay
    C->>S: Places the order
    S->>H: Creates a payment request (signed)
    H-->>S: Id of the request
    S-->>C: Redirects to the payment page
    C->>H: Pays with the wallet or in installments
    H->>S: Callback with status and amount (signed)
    S->>S: Checks the signature and the amount
    S->>S: Order is "Payment accepted"
    C->>S: Returns to the shop
```

The order never relies on the customer's return. It changes only when Happy Pay itself reports the status, in a signed callback or as the answer to a question of the module.

## What keeps orders right

| Situation | What the module does |
|---|---|
| A callback gets lost, for example while the shop is down | Every 5 minutes it asks Happy Pay about all orders that still wait for a payment |
| A callback arrives twice, late or in the wrong order | The order is changed once |
| Somebody sends a false callback | It is refused, because its signature is wrong |
| The customer returns before the callback | A page shows "We are confirming your payment" and asks Happy Pay directly |
| The customer goes back with the browser's Back button | The cart and checkout pages offer to continue the payment, or to cancel the order and get the cart back |
| The customer orders again without paying the first order | The first order and its payment page are closed |
| The payment ends without success | The customer has the cart back, and used vouchers are valid again |
| The amount received is not the order total | The order becomes *Payment error*, and the Happy Pay panel shows both amounts |
| The payment timeout is over | The payment page is closed, then the order is canceled. If the customer pays in that very moment, the order is kept. |
| A signed installment contract takes longer than the timeout | The order waits for it |

**Payment timeout** is a setting: 30 minutes, or anything from 5 minutes to 24 hours.

## The check every 5 minutes

PrestaShop has no scheduler of its own. With PHP-FPM or LiteSpeed the module runs the check by itself, after a page was sent to a visitor, so nobody waits for it. With other servers, or if your shop has few visitors, add the cron job from the settings page. It is no problem if both run.

## Emails

PrestaShop would send the order confirmation when the order is created, before the payment. The module holds the emails to the customer and to the shop back and sends them when the order is paid. For orders that are never paid no email is sent.

## Refunds

- Refunds go to the wallet the customer paid from. The amount can be split into several refunds.
- When the first refund is the full amount, Happy Pay also returns the fee that the customer paid.
- If Happy Pay does not answer a refund, nobody knows yet whether the money was sent. The panel then shows it as *Not answered yet* and allows no other refund for about 10 minutes. If the confirmation arrives in the meantime, the refund is recorded. The money is never sent twice.
- A refund made in the Happy Pay back office appears in the panel by itself, without its amount.

## Data

Happy Pay receives the order reference, the amount, the names and prices of the ordered products, and the addresses to return to. The module sends no names, email addresses, phone numbers or postal addresses of your customers.

| Where | What |
|---|---|
| Table `happypay_payment` | State, environment, amount and reference of each payment, and the emails that are held back until it is paid |
| Table `happypay_payment_refund` | Refunds |
| Table `happypay_payment_event` | History shown in the panel |
| PrestaShop's configuration | Settings. The secret keys are encrypted. |

Uninstalling deletes the settings with all keys. The three tables stay, because your orders refer to them. After a reinstallation they are used again.

## Addresses

| Address | Used by |
|---|---|
| `https://your-shop/module/happypay/callback` | Happy Pay, to report payments. It is sent with every payment, you do not need to register it. |
| `https://your-shop/module/happypay/return` | The customer, coming back from the payment page |
| `https://your-shop/module/happypay/cron?token=…` | Your cron job. The settings page shows it with its secret token. |

A shop with several languages has the language in the address, for example `/en/module/happypay/callback`.
