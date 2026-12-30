# Going live

## Before you switch

- [ ] All cases in [Testing](testing.md) work on this shop.
- [ ] Your Happy Pay contact person has sent you all eight production values: API URL, payment page URL, access key, secret key, terminal UUID, category UID, merchant name and MCC.
- [ ] The settings page shows a **Last check** of the last minutes. If your shop has few visitors, or if the page asks for it, add the cron job that is shown there.
- [ ] No firewall, password protection or CDN rule stands in front of the callback address shown on the settings page. PrestaShop's own maintenance mode is no problem.

## Switch

1. Open **Modules > Module Manager**, find Happy Pay and click **Configure**.
2. Fill in **Production credentials**.
3. Set **Testing mode** to No.
4. Click **Save** and read the message:

| Message | Meaning |
|---|---|
| Connected to Happy Pay in production as "Your shop". Payments are real. | You are live |
| These production credentials are empty: … | Fill in the fields it names. Until then Happy Pay is hidden at checkout. |
| Happy Pay did not accept the credentials. | Compare the values with those from your contact person. Often a staging value is in a production field. |

## After the switch

- [ ] The test notice at checkout is gone.
- [ ] Buy something small in your own shop with the real Happy app.
- [ ] The order becomes *Payment accepted*, without a test mark.
- [ ] Refund it in the Happy Pay panel. The money is back in your wallet.

## Good to know

- **Open test orders are safe.** Every order remembers the environment it was started in. Test orders that are still open are finished on staging, and a test message can never change a real order.
- **You can go back.** Set **Testing mode** to Yes whenever you want to test. Both sets of credentials stay saved. Real customers would then see the test notice, so a copy of your shop is the better place for tests.
- **Copies of your shop.** A copy also copies the switch. Set **Testing mode** to Yes on the copy before anyone orders there, otherwise its payments are real.
- **Stop offering Happy Pay.** Set **Enabled** to No. Do not disable or uninstall the module while orders are open: a disabled module does not receive their payments.
