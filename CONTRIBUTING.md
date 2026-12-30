# Contributing

Bug reports and pull requests are welcome. For a larger change please open an issue first, so that we can agree on the direction.

## Where things are

| Path | Purpose |
|---|---|
| `happypay.php` | Entry point: connects PrestaShop's hooks with the classes in `src/` |
| `src/Config.php`, `Environment.php`, `SettingsPage.php` | Settings. Staging and production: addresses and credentials |
| `src/Api.php`, `Signer.php`, `ApiException.php` | API calls, signatures, errors |
| `src/Checkout.php` | Availability at checkout, start of a payment, the customer's open payment |
| `src/Payment.php` | One record per cart: state, environment, history |
| `src/Payments.php` | The only place where a payment changes an order, inside a lock |
| `src/Refunds.php` | Refunds, including those that Happy Pay did not answer |
| `src/Checker.php` | The check of waiting orders every 5 minutes |
| `src/HeldEmails.php`, `Vouchers.php`, `LineItems.php` | Emails held back until the payment, vouchers of unpaid orders, product lines for Happy Pay |
| `src/OrderPanel.php`, `controllers/admin/` | The Happy Pay panel on the order page |
| `controllers/front/` | Start of the payment, callback, return page, cron address |
| `translations/` | Albanian texts |

The module has no Composer step and no build step. `happypay.php` and `autoload.php` avoid syntax newer than PHP 7.2, so that the module can say which PHP version it needs instead of breaking the back office.

## Checks

```bash
php tests/run.php                       # Signatures, product lines, API errors. Needs neither PrestaShop nor Happy Pay.
php-cs-fixer fix --dry-run --diff       # PrestaShop's coding standard
```

For everything else use a shop in Testing mode and the cases in [docs/testing.md](docs/testing.md).

Rules that protect money and customers:

- An order changes only from a callback whose signature was checked or from an answer of the API, never from the return address.
- Changes to an order happen in `Payments`, inside its lock.
- An order keeps the environment it was started in.
- A refund that was not answered is never sent again before its confirmation could arrive.
- Keys and signatures never appear in the log, in the page source or in an error message.

## Release

1. Set `VERSION` in `happypay.php` and describe the changes in `CHANGELOG.md`. A change of the database needs a file in `upgrade/`.
2. Merge to `main`.
3. Push the tag, for example `git tag v1.2.3 && git push origin v1.2.3`. The release with its ZIP file is published automatically.

`bin/build-zip.sh` builds the same ZIP file on your computer.
