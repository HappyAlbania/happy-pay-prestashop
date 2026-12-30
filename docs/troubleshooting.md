# Troubleshooting

Start with **Save** on the settings page: the module checks everything and names the problem. The Happy Pay panel on the order page shows what happened to a payment. Details are in the log, `var/logs/happypay.log`, which you can download from the settings page.

## Setup

| What you see | Reason | What to do |
|---|---|---|
| Happy Pay is not in the checkout | It is not enabled, a credential is empty, the currency ALL is missing, or SSL is off | Click **Save**. The message names the reason. |
| It is still not there, and the message is green | The cart is not in ALL, or PrestaShop restricts the module | Choose ALL as the currency of the shop page. Then look at **Payment > Preferences**: Happy Pay must be allowed for the country, the customer group and the carrier. |
| "This file does not seem to be a valid module zip" | The ZIP was "Source code", not `happypay.zip` | Upload `happypay.zip` from the [release](https://github.com/HappyAlbania/happy-pay-prestashop/releases/latest) |
| "Happy Pay did not accept the credentials" | A wrong key, or keys of the other environment | Enter the access key and the secret key again, without spaces. Staging and production have different keys. |
| "no answer" in the message or in the log | Your server cannot reach Happy Pay | Ask your hosting provider to allow outgoing HTTPS connections to the Happy Pay addresses |

## Orders

| What you see | Reason | What to do |
|---|---|---|
| Paid orders stay *Awaiting Happy Pay payment* for some minutes | The callback does not get through. The check every 5 minutes then updates the order. | Allow `POST` requests to the callback address on the settings page in your firewall, CDN and password protection |
| Paid orders stay *Awaiting Happy Pay payment* for longer | The check does not run either | Look at **Last check** on the settings page and add the cron job shown there. **Fetch the status now** in the Happy Pay panel updates one order at once. |
| "Callback refused, invalid signature" in the log | The secret key is wrong, or the message is not from Happy Pay | Compare the secret key. A few such lines from strangers are normal and harmless. |
| *Payment error*, and the panel says "Happy Pay received … ALL, but the order total is …" | The order was changed after the payment page was opened | Compare the two amounts. Then set the order to *Payment accepted*, or refund it. |
| The panel says "the order had already been moved on" | An employee had set another status before the payment arrived | If the customer has paid twice, refund this payment |
| No order confirmation email | The order is not paid yet, or PrestaShop cannot send emails | Look at the order status, then test the emails in **Advanced Parameters > E-mail** |

## Refunds

| What you see | Reason | What to do |
|---|---|---|
| The panel has no refund form | The order was paid in installments, it is refunded completely, or your profile may not edit orders | For installments agree on the return with your Happy Pay contact person |
| *Not answered yet* | The connection broke. The refund may have been carried out. | Wait for the confirmation, or enter the refund again after the time given in the message. The money is never sent twice. |
| "You do not have permission to edit this." | Your profile may not edit orders | Ask the administrator of the shop |

## Asking for help

Send your Happy Pay contact person the order reference, the time of the payment and the lines of the log. The log contains no keys. Never send your secret key by email or chat.
