<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/logo-dark.png">
  <img src="docs/images/logo.png" width="130" alt="Happy Pay">
</picture>

# Happy Pay for PrestaShop

Let customers pay with their **Happy Wallet** or in **monthly installments** (Buy Now, Pay Later). They pay on the Happy Pay payment page, return to your shop, and the order updates by itself.

<img src="docs/images/checkout.png" width="600" alt="Happy Pay in the PrestaShop checkout, with the notice shown in Testing mode">

| You want to | Read |
|---|---|
| Install the module and connect it | This page |
| Try every case before your customers do | [Testing](docs/testing.md) |
| Switch to real payments | [Going live](docs/going-live.md) |
| Know what happens to orders, callbacks and refunds | [How it works](docs/how-it-works.md) |
| Solve a problem | [Troubleshooting](docs/troubleshooting.md) |

## Requirements

| You need | Details |
|---|---|
| PrestaShop | 8.0 to 9.x, tested with 8.2.9 and 9.2.2 |
| PHP | 8.1 or newer with the curl extension |
| Currency | Albanian lek (ALL). Happy Pay is offered when the cart is in ALL. |
| Shop address | `https://`, reachable from the internet |
| Multistore | Not tested yet |
| Happy Pay | A merchant account. Your Happy Pay contact person gives you the credentials. No account yet? Write to the business team on [happy.al](https://happy.al/). |

The texts of the module are in English and Albanian.

## 1. Install

1. Download `happypay.zip` from the [latest release](https://github.com/HappyAlbania/happy-pay-prestashop/releases/latest). Take this file, not "Source code": PrestaShop needs the folder name `happypay`.
2. In the back office open **Modules > Module Manager > Upload a module** and choose the file.
3. Click **Configure**.

On the command line, in the PrestaShop folder:

```bash
unzip happypay.zip -d modules
php bin/console prestashop:module install happypay
```

To update, upload the new ZIP the same way. Your settings and orders stay.

## 2. Connect it in Testing mode

**Testing mode** is on after the installation. The module then works with the Happy Pay staging environment: everything behaves like a real payment, but no real money moves.

1. Ask your Happy Pay contact person for your **staging credentials**.
2. On the settings page of the module leave **Enabled** and **Testing mode** on Yes and fill in **Staging credentials**.
3. Click **Save**. The module tries the credentials at once and tells you the result.

<img src="docs/images/settings.png" width="640" alt="Settings page after saving: Connected to Happy Pay in Testing mode">

| Field | What it is |
|---|---|
| Access key | Identifies your merchant account |
| Secret key | Signs every message between your shop and Happy Pay. Treat it like a password. |
| Terminal UUID | The terminal your online payments belong to |
| Category UID | Your product category at Happy Pay |
| Merchant name | Your shop as registered at Happy Pay |
| Merchant category code (MCC) | The code of your line of business |

If something is missing, the message names it. Until it is fixed, Happy Pay stays hidden at checkout, so customers never see a payment method that does not work.

## 3. Test

Place test orders on your shop: with the wallet, in installments, not paid, cancelled, refunded. [Testing](docs/testing.md) lists every case with the expected result.

While Testing mode is on, the checkout says that it is a test, and test orders are marked in the back office so that nobody ships them.

## 4. Go live

1. Ask your Happy Pay contact person for your **production credentials**.
2. Enter all eight values under **Production credentials**. The staging credentials can stay.
3. Set **Testing mode** to No and click **Save**. The message now says *Connected to Happy Pay in production* and *Payments are real*.
4. Buy something small in your own shop, check the order, and refund it.

[Going live](docs/going-live.md) has the complete checklist.

## Daily use

### What the order status tells you

| Happy Pay | Order status | What you do |
|---|---|---|
| The customer is on the payment page | Awaiting Happy Pay payment | Wait |
| Paid with the wallet | Payment accepted | Ship |
| Installments approved, contract not signed yet | Awaiting Happy Pay payment | Wait, do not ship yet |
| Installments issued | Payment accepted | Ship |
| Installments rejected, declined or withdrawn | Payment error | Nothing, the customer has the cart back |
| Not paid within 30 minutes, or cancelled by the customer | Canceled | Nothing, the payment page is closed too |
| The amount received is not the order total | Payment error | Read the Happy Pay panel before you ship |

Customers get the order confirmation email when the order is paid, not before.

### The Happy Pay panel and refunds

The page of every order paid with Happy Pay has a panel with the state of the payment, its refunds and its history. To refund, enter the amount there and click **Refund with Happy Pay**. The money goes back to the customer's wallet at once. You can refund in several parts.

<img src="docs/images/order.png" width="520" alt="Happy Pay panel on the order page with the state of the payment, a refund and the history">

A PrestaShop credit slip documents a return, but it does not send money.

Orders paid in installments have no online refund. Agree on the return with your Happy Pay contact person.

Employees who may view orders see the panel. Employees who may edit orders can also refund. Except for the SuperAdmin, their profile also needs the permission to view the module: **Advanced Parameters > Team > Permissions**, on the right under **Modules**.

## Help

| Question | Where |
|---|---|
| Something does not work | [Troubleshooting](docs/troubleshooting.md) |
| Your account, credentials, payouts, installment limits | Your Happy Pay contact person |
| A bug in the module | [Open an issue](https://github.com/HappyAlbania/happy-pay-prestashop/issues/new/choose). Never post keys or customer data. |
| A security problem | [Report it privately](SECURITY.md) |
| Changing the code | [Contributing](CONTRIBUTING.md) |

## License

Copyright 2026 Happy Pay. [AFL-3.0](LICENSE).
