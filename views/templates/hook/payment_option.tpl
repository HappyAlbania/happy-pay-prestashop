{**
 * @copyright Happy Pay
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0
 *}
<p>{l s='Pay with your Happy Wallet or in monthly installments. You complete the payment on the Happy Pay page.' d='Modules.Happypay.Shop'}</p>
{if $happypay_is_test}
  <p class="alert alert-warning">
    {l s='Testing mode: this is a test payment. No real money is charged and the order will not be shipped.' d='Modules.Happypay.Shop'}
  </p>
{/if}
