{**
 * Copyright (c) Spring Edge. All rights reserved.
 * @author    Spring Edge
 * @copyright Spring Edge
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 *}
<div class="card mt-2" id="springedgesms-order-panel">
  <div class="card-header"><h3 class="card-header-title">{l s='SpringEdge SMS' mod='springedgesms'}</h3></div>
  <div class="card-body">
    {if !$se_configured}
      <p class="text-muted">{l s='Set your API key and sender in the SpringEdge SMS module settings first.' mod='springedgesms'}</p>
    {elseif !$se_choices}
      <p class="text-muted">{l s='No order status has a message set up yet.' mod='springedgesms'}</p>
    {else}
      <form method="post" action="{$se_action|escape:'html':'UTF-8'}" class="form-inline">
        <input type="hidden" name="id_order" value="{$se_id_order|intval}">
        <select name="event" class="custom-select">
          {foreach from=$se_choices item=c}<option value="{$c.key|escape:'html':'UTF-8'}">{$c.label|escape:'html':'UTF-8'}</option>{/foreach}
        </select>
        <button type="submit" name="submitSpringedgeOrderSms" value="1" class="btn btn-outline-secondary ml-2">{l s='Send this SMS to the customer now' mod='springedgesms'}</button>
      </form>
    {/if}
    {if $se_order_log}
      <table class="table mt-2">
        <thead><tr><th>{l s='Date (UTC)' mod='springedgesms'}</th><th>{l s='Message' mod='springedgesms'}</th><th>{l s='Phone' mod='springedgesms'}</th><th>{l s='Status' mod='springedgesms'}</th></tr></thead>
        <tbody>
        {foreach from=$se_order_log item=l}
          <tr><td>{$l.date|escape:'html':'UTF-8'}</td><td>{$l.event|escape:'html':'UTF-8'}</td><td>{$l.phone|escape:'html':'UTF-8'}</td><td>{$l.status|escape:'html':'UTF-8'}</td></tr>
        {/foreach}
        </tbody>
      </table>
    {/if}
  </div>
</div>
