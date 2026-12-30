{**
 * @copyright Happy Pay
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0
 *}
{extends file='page.tpl'}

{block name='page_title'}
  <span data-happypay-show="confirming">{l s='We are confirming your payment' d='Modules.Happypay.Shop'}</span>
  <span data-happypay-show="unconfirmed" hidden>{l s='Your payment is not confirmed yet' d='Modules.Happypay.Shop'}</span>
{/block}

{block name='page_content'}
  <div id="happypay-return" role="status" data-poll-url="{$happypay_poll_url}" data-page-url="{$happypay_page_url}">
    <div data-happypay-show="confirming">
      <p>{l s='This takes a few seconds. Please keep this page open.' d='Modules.Happypay.Shop'}</p>
    </div>
    <div data-happypay-show="unconfirmed" hidden>
      <p>
        {l s='Order %reference% is saved. If you have already paid, you do not need to do anything: you will get an email as soon as the payment is confirmed.' sprintf=['%reference%' => $happypay_order_reference] d='Modules.Happypay.Shop'}
      </p>
      <p>{l s='If you have not finished, you can go back to the payment page.' d='Modules.Happypay.Shop'}</p>
      <form action="{$happypay_page_url}" method="post">
        <a class="btn btn-primary" href="{$happypay_payment_page_url}">{l s='Continue the payment' d='Modules.Happypay.Shop'}</a>
        <a class="btn btn-secondary" href="{$happypay_page_url}">{l s='Check again' d='Modules.Happypay.Shop'}</a>
        <button type="submit" name="cancelHappypay" value="1" class="btn btn-link">
          {l s='Cancel the order and get my cart back' d='Modules.Happypay.Shop'}
        </button>
      </form>
    </div>
    <noscript>
      <p><a class="btn btn-primary" href="{$happypay_page_url}">{l s='Check again' d='Modules.Happypay.Shop'}</a></p>
    </noscript>
  </div>
{/block}
