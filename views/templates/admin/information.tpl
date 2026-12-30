{**
 * @copyright Happy Pay
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0
 *}
<div class="panel">
  <h3><i class="icon-info-circle"></i> {l s='Good to know' d='Modules.Happypay.Admin'}</h3>
  <dl class="dl-horizontal">
    <dt>{l s='Payments' d='Modules.Happypay.Admin'}</dt>
    <dd>
      {l s='Happy Pay reports every payment to this address. It must be reachable from the internet, without a password:' d='Modules.Happypay.Admin'}
      <br><code>{$happypay_callback_url|escape:'html':'UTF-8'}</code>
    </dd>
    <dt>{l s='Regular check' d='Modules.Happypay.Admin'}</dt>
    <dd>
      {if $happypay_runs_by_itself}
        {l s='Every 5 minutes, while the shop has visitors, the module fetches the status of orders that wait for a payment and cancels those that waited too long. A cron job is only needed for shops with few visitors:' d='Modules.Happypay.Admin'}
      {else}
        {l s='Add this cron job on your server. It fetches the status of orders that wait for a payment and cancels those that waited too long:' d='Modules.Happypay.Admin'}
      {/if}
      <br><code>*/5 * * * * curl -fsS '{$happypay_cron_url|escape:'html':'UTF-8'}'</code>
      <br>
      {if $happypay_last_check}
        {l s='Last check: %date%' sprintf=['%date%' => $happypay_last_check] d='Modules.Happypay.Admin'}
      {else}
        {l s='It has not run yet.' d='Modules.Happypay.Admin'}
      {/if}
    </dd>
    {if $happypay_log_file}
      <dt>{l s='Log' d='Modules.Happypay.Admin'}</dt>
      <dd>
        <code>{$happypay_log_file|escape:'html':'UTF-8'}</code>
        <a href="{$happypay_log_url|escape:'html':'UTF-8'}">{l s='Download' d='Modules.Happypay.Admin'}</a>
      </dd>
    {/if}
    <dt>{l s='Help' d='Modules.Happypay.Admin'}</dt>
    <dd>
      <a href="{$happypay_docs_url|escape:'html':'UTF-8'}" target="_blank" rel="noopener noreferrer">{l s='Documentation' d='Modules.Happypay.Admin'}</a>
      · Happy Pay {$happypay_version|escape:'html':'UTF-8'}
    </dd>
  </dl>
</div>
