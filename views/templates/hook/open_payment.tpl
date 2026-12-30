{**
 * @copyright Happy Pay
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0
 *}
{l s='Order %reference% is waiting for your payment.' sprintf=['%reference%' => $happypay_order_reference] d='Modules.Happypay.Shop'}
<a href="{$happypay_continue_url}">{l s='Continue the payment' d='Modules.Happypay.Shop'}</a>
<form action="{$happypay_cancel_url}" method="post" style="display: inline">
  <button type="submit" name="cancelHappypay" value="1" class="btn btn-link" style="padding: 0 .5rem; font-size: inherit; vertical-align: baseline">
    {l s='Cancel the order and get my cart back' d='Modules.Happypay.Shop'}
  </button>
</form>
