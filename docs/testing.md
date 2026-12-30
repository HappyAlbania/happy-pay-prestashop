# Testing

In Testing mode the module works with the Happy Pay staging environment. Payments, installments, refunds and callbacks behave as in production, but no real money moves.

## What you need

| You need | From |
|---|---|
| The module, connected with your staging credentials | [README, step 2](../README.md#2-connect-it-in-testing-mode) |
| The staging version of the Happy app, with a test customer you register yourself | Your Happy Pay contact person |
| Money in the test wallet, an installment limit and an e-signature certificate for this test customer | Your Happy Pay contact person |
| A shop that Happy Pay can reach over `https://` | You, or a [tunnel](#testing-on-your-own-computer) |

## Test cases

On the payment page choose the wallet or an installment plan, then scan the QR code with the staging Happy app and confirm there.

| No. | Do this | Expected result |
|---|---|---|
| 1 | Pay an order with the wallet | You return to the "Your order is confirmed" page. The order has the status *Payment accepted* and the payment method "Happy Pay (TEST)". |
| 2 | Pay, but close the browser before you return to the shop | The order still becomes *Payment accepted* within seconds |
| 3 | Pay an order of 3,000 ALL or more in installments | After the approval the order still waits, and its Happy Pay panel says "Do not ship yet". After you sign the contract in the app it becomes *Payment accepted*. |
| 4 | Open the payment page, go back with the browser's Back button and open the cart | The page offers to continue the payment, or to cancel the order and get the cart back |
| 5 | Open the payment page and do not pay | After the payment timeout the order is *Canceled*, and its payment page says so |
| 6 | Set an order to *Canceled* in the back office while its payment page is open | The payment page says that the order is cancelled |
| 7 | Refund a part of a wallet order in the Happy Pay panel, then the rest | The money is back in the test wallet. The order is *Refunded*. |
| 8 | Repeat case 1 on a phone | As case 1 |

Two hints:

- For case 5, set **Payment timeout** to 5 minutes and back to 30 when you are done.
- Which installment plans the payment page offers depends on the order amount and on your account.

## Testing on your own computer

Happy Pay reports payments to a public `https://` address. A tunnel such as [cloudflared](https://developers.cloudflare.com/cloudflare-one/connections/connect-networks/do-more-with-tunnels/trycloudflare/) or [ngrok](https://ngrok.com/) gives your computer one. Add its address to `config/defines_custom.inc.php`. Create this file if it does not exist:

```php
<?php
define('HAPPYPAY_CALLBACK_BASE', 'https://your-tunnel.example.com');
```

Only the callback uses the tunnel. You keep opening the shop at its local address. The line works in Testing mode only and is ignored in production.

## Watching what happens

The Happy Pay panel on the order page shows the history of the payment. The log is `var/logs/happypay.log`, with a download link on the settings page. In Testing mode every request, answer and callback is logged in full. Keys and signatures are masked.
