{**
 * @copyright Happy Pay
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0
 *}
<div class="card mt-2" id="happypay-panel">
  <div class="card-header">
    <h3 class="card-header-title">
      Happy Pay
      {if $happypay_is_test}
        <span class="badge badge-warning rounded">{l s='TESTING MODE' d='Modules.Happypay.Admin'}</span>
      {/if}
    </h3>
  </div>
  <div class="card-body">
    {if $happypay_is_test}
      <div class="alert alert-warning" role="alert">
        <p class="alert-text">{l s='This is a test payment. No real money was received. Do not ship this order.' d='Modules.Happypay.Admin'}</p>
      </div>
    {/if}

    <table class="table table-sm">
      <tbody>
        {foreach $happypay_details as $label => $value}
          <tr>
            <th scope="row" class="w-25">{$label|escape:'html':'UTF-8'}</th>
            <td>{$value|escape:'html':'UTF-8'}</td>
          </tr>
        {/foreach}
      </tbody>
    </table>

    {if $happypay_status === 'open' && $happypay_can_act}
      <form action="{$happypay_action_url|escape:'html':'UTF-8'}" method="post">
        <button type="submit" name="checkHappypay" value="1" class="btn btn-outline-secondary">
          {l s='Fetch the status now' d='Modules.Happypay.Admin'}
        </button>
      </form>
    {/if}

    {if $happypay_status === 'paid'}
      <h4 class="mt-4">{l s='Refunds' d='Modules.Happypay.Admin'}</h4>
      {if $happypay_refunds}
        <table class="table table-sm">
          <tbody>
            {foreach $happypay_refunds as $refund}
              <tr>
                <td>{$refund.date|escape:'html':'UTF-8'}</td>
                <td>{if $refund.amount !== ''}{$refund.amount|escape:'html':'UTF-8'} ALL{else}{l s='Amount: see the Happy Pay back office' d='Modules.Happypay.Admin'}{/if}</td>
                <td>{$refund.reason|escape:'html':'UTF-8'}</td>
                <td>
                  {if $refund.is_waiting}
                    <span class="badge badge-warning rounded">{l s='Not answered yet' d='Modules.Happypay.Admin'}</span>
                  {elseif $refund.is_confirmed}
                    <span class="badge badge-success rounded">{l s='Confirmed' d='Modules.Happypay.Admin'}</span>
                  {else}
                    <span class="badge badge-info rounded">{l s='Accepted' d='Modules.Happypay.Admin'}</span>
                  {/if}
                </td>
              </tr>
            {/foreach}
          </tbody>
        </table>
      {/if}

      {if $happypay_is_loan}
        <p>{l s='Returns of installment orders are agreed with your Happy Pay contact person.' d='Modules.Happypay.Admin'}</p>
      {elseif $happypay_refundable > 0}
        {if $happypay_can_act}
          <form action="{$happypay_action_url|escape:'html':'UTF-8'}" method="post" class="form-inline"
                onsubmit="return confirm('{l s='Send this amount back to the customer now?' d='Modules.Happypay.Admin' js=1}');">
            <label class="mr-2 mb-2" for="happypay-amount">{l s='Amount (ALL)' d='Modules.Happypay.Admin'}</label>
            <input type="number" step="0.01" min="0.01" max="{$happypay_refundable|escape:'html':'UTF-8'}" required
                   class="form-control mr-3 mb-2" id="happypay-amount" name="amount" value="{$happypay_refundable|escape:'html':'UTF-8'}">
            <label class="mr-2 mb-2" for="happypay-reason">{l s='Reason' d='Modules.Happypay.Admin'}</label>
            <input type="text" maxlength="255" class="form-control mr-3 mb-2" id="happypay-reason" name="reason">
            <button type="submit" name="refundHappypay" value="1" class="btn btn-primary mb-2">
              {l s='Refund with Happy Pay' d='Modules.Happypay.Admin'}
            </button>
          </form>
          <small class="form-text">
            {l s='Sends the money back at once. A PrestaShop credit slip documents a return, but does not send money.' d='Modules.Happypay.Admin'}
          </small>
        {/if}
      {else}
        <p>{l s='The payment is refunded completely.' d='Modules.Happypay.Admin'}</p>
      {/if}
    {/if}

    <h4 class="mt-4">{l s='History' d='Modules.Happypay.Admin'}</h4>
    <table class="table table-sm mb-0">
      <tbody>
        {foreach $happypay_events as $event}
          <tr{if $event.is_warning} class="table-warning"{/if}>
            <td class="w-25">{$event.date|escape:'html':'UTF-8'}</td>
            <td>{$event.text|escape:'html':'UTF-8'}</td>
          </tr>
        {/foreach}
      </tbody>
    </table>
  </div>
</div>
