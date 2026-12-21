{**
 * Copyright (c) Spring Edge. All rights reserved.
 * @author    Spring Edge
 * @copyright Spring Edge
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 *}
<form method="post" action="" id="springedgesms-form" class="form-horizontal">
  <input type="hidden" name="springedgesms_token" value="{$se_token|escape:'html':'UTF-8'}">
  <button type="submit" name="submitSpringedgeSms" value="1" style="display:none" tabindex="-1" aria-hidden="true"></button>

  <div class="panel">
    <div class="panel-heading">{l s='Connection' mod='springedgesms'}</div>
    {if $se_halted}<div class="alert alert-warning">{l s='Sending is paused:' mod='springedgesms'} {$se_halted|escape:'html':'UTF-8'}</div>{/if}
    <div class="form-group">
      <label class="control-label col-lg-3" for="se_api_key">{l s='API key' mod='springedgesms'}</label>
      <div class="col-lg-5">
        <input type="password" autocomplete="off" class="form-control" id="se_api_key" name="api_key" value="{$se_api_key|escape:'html':'UTF-8'}">
        <p class="help-block">{l s='From the developer section of web.springedge.com. No account yet?' mod='springedgesms'} <a href="{$se_signup_url|escape:'html':'UTF-8'}" target="_blank" rel="noopener noreferrer">{l s='Sign up' mod='springedgesms'}</a></p>
      </div>
    </div>
    <div class="form-group">
      <label class="control-label col-lg-3" for="se_sender">{l s='Sender header (DLT)' mod='springedgesms'}</label>
      <div class="col-lg-5">
        {if $se_headers}
          <select class="form-control" id="se_sender" name="sender">
            <option value="">-</option>
            {assign var='se_found' value=false}
            {foreach from=$se_headers item=h}
              {if $h.name == $se_sender}{assign var='se_found' value=true}{/if}
              <option value="{$h.name|escape:'html':'UTF-8'}"{if $h.name == $se_sender} selected="selected"{/if}>{$h.name|escape:'html':'UTF-8'} ({$h.type|escape:'html':'UTF-8'}, {$h.templates|intval} {l s='templates' mod='springedgesms'})</option>
            {/foreach}
            {if $se_sender && !$se_found}<option value="{$se_sender|escape:'html':'UTF-8'}" selected="selected">{$se_sender|escape:'html':'UTF-8'}</option>{/if}
          </select>
        {else}
          <input type="text" class="form-control" id="se_sender" name="sender" value="{$se_sender|escape:'html':'UTF-8'}" maxlength="20">
        {/if}
        <p class="help-block">{l s='Press "Save and refresh" after entering the key to load your headers and approved templates.' mod='springedgesms'}</p>
      </div>
    </div>
    <div class="form-group">
      <label class="control-label col-lg-3" for="se_country">{l s='Default country code' mod='springedgesms'}</label>
      <div class="col-lg-2"><input type="text" class="form-control" id="se_country" name="country" value="{$se_country|escape:'html':'UTF-8'}" maxlength="3"></div>
    </div>
    <div class="form-group">
      <label class="control-label col-lg-3" for="se_admin_phones">{l s='Admin alert numbers' mod='springedgesms'}</label>
      <div class="col-lg-5">
        <input type="text" class="form-control" id="se_admin_phones" name="admin_phones" value="{$se_admin_phones|escape:'html':'UTF-8'}">
        <p class="help-block">{l s='Comma separated. They receive the "new order alert" message.' mod='springedgesms'}</p>
      </div>
    </div>
    <div class="form-group">
      <label class="control-label col-lg-3" for="se_retention">{l s='Keep the SMS log (days)' mod='springedgesms'}</label>
      <div class="col-lg-2"><input type="number" min="0" max="3650" class="form-control" id="se_retention" name="retention" value="{$se_retention|intval}"><p class="help-block">{l s='0 keeps everything.' mod='springedgesms'}</p></div>
    </div>
    <details class="form-group">
      <summary class="col-lg-offset-3 col-lg-6">{l s='Advanced' mod='springedgesms'}</summary>
      <div class="form-group">
        <label class="control-label col-lg-3" for="se_base_url">{l s='API address' mod='springedgesms'}</label>
        <div class="col-lg-5">
          <input type="text" class="form-control" id="se_base_url" name="base_url" value="{$se_base_url|escape:'html':'UTF-8'}" placeholder="{$se_default_base|escape:'html':'UTF-8'}">
          <p class="help-block">{l s='Leave empty. Only change it for testing.' mod='springedgesms'}</p>
        </div>
      </div>
      <div class="form-group">
        <label class="control-label col-lg-3" for="se_callback_mode">{l s='Delivery report callback' mod='springedgesms'}</label>
        <div class="col-lg-5">
          <select class="form-control" id="se_callback_mode" name="callback_mode">
            <option value="auto"{if $se_callback_mode == 'auto'} selected="selected"{/if}>{l s='Automatic (only when the shop address is public)' mod='springedgesms'}</option>
            <option value="on"{if $se_callback_mode == 'on'} selected="selected"{/if}>{l s='Always send' mod='springedgesms'}</option>
            <option value="off"{if $se_callback_mode == 'off'} selected="selected"{/if}>{l s='Never send' mod='springedgesms'}</option>
          </select>
          <p class="help-block">{l s='Callback address:' mod='springedgesms'} <code>{$se_callback_url|escape:'html':'UTF-8'}</code></p>
        </div>
      </div>
    </details>
  </div>

  <div class="panel">
    <div class="panel-heading">{l s='WhatsApp (optional)' mod='springedgesms'}</div>
    <p>{l s='Same SpringEdge account and API key; WhatsApp must be turned on for your account. Every message stays on SMS until you change its channel below.' mod='springedgesms'}</p>
    <div class="form-group">
      <label class="control-label col-lg-3" for="se_wa_pnid">{l s='Phone number ID' mod='springedgesms'}</label>
      <div class="col-lg-4"><input type="text" class="form-control" id="se_wa_pnid" name="wa_phone_number_id" value="{$se_wa_pnid|escape:'html':'UTF-8'}" maxlength="40"></div>
    </div>
    <div class="form-group">
      <label class="control-label col-lg-3" for="se_wa_waba">{l s='WABA ID' mod='springedgesms'}</label>
      <div class="col-lg-4">
        <input type="text" class="form-control" id="se_wa_waba" name="wa_waba_id" value="{$se_wa_waba|escape:'html':'UTF-8'}" maxlength="40">
        <p class="help-block">{l s='Both IDs are in the SpringEdge panel: WhatsApp > Connections.' mod='springedgesms'}</p>
      </div>
    </div>
    <details class="form-group">
      <summary class="col-lg-offset-3 col-lg-6">{l s='Advanced' mod='springedgesms'}</summary>
      <div class="form-group">
        <label class="control-label col-lg-3" for="se_wa_base_url">{l s='WhatsApp API address' mod='springedgesms'}</label>
        <div class="col-lg-5">
          <input type="text" class="form-control" id="se_wa_base_url" name="wa_base_url" value="{$se_wa_base_url|escape:'html':'UTF-8'}" placeholder="{$se_wa_default_base|escape:'html':'UTF-8'}">
          <p class="help-block">{l s='Leave empty. Only change it for testing.' mod='springedgesms'}</p>
        </div>
      </div>
    </details>
    <div class="form-group"><div class="col-lg-offset-3 col-lg-6">
      <button type="submit" name="submitSpringedgeSms" value="1" class="btn btn-default" onclick="document.getElementById('se_action').value='wa_check';">{l s='Save and check WhatsApp' mod='springedgesms'}</button>
      <p class="help-block">{l s='Checks the number and loads your approved WhatsApp templates. Nothing is sent.' mod='springedgesms'}</p>
    </div></div>
  </div>

  <div class="panel">
    <div class="panel-heading">{l s='Messages' mod='springedgesms'}</div>
    <p>{l s='Tick a row, pick one of your approved templates and fill each blank (each {#var#} in the template). Type fixed text or use a field such as {firstname}. SpringEdge delivers a message only if it matches the approved template.' mod='springedgesms'}</p>
    <p><small>{l s='Fields:' mod='springedgesms'}
      {foreach from=$se_placeholders key=pk item=pd}<code title="{$pd|escape:'html':'UTF-8'}">{ldelim}{$pk|escape:'html':'UTF-8'}{rdelim}</code> {/foreach}</small></p>
    <datalist id="se-fields">
      {foreach from=$se_placeholders key=pk item=pd}<option value="{ldelim}{$pk|escape:'html':'UTF-8'}{rdelim}">{$pd|escape:'html':'UTF-8'}</option>{/foreach}
    </datalist>
    <table class="table" id="se-events">
      <thead><tr><th>{l s='On' mod='springedgesms'}</th><th>{l s='When' mod='springedgesms'}</th><th>{l s='Send by' mod='springedgesms'}</th><th>{l s='Template and blanks' mod='springedgesms'}</th></tr></thead>
      <tbody>
      {foreach from=$se_rows item=r}
        <tr class="se-row" data-key="{$r.key|escape:'html':'UTF-8'}">
          <td><input type="checkbox" name="ev[{$r.key|escape:'html':'UTF-8'}][enabled]" value="1"{if $r.enabled} checked="checked"{/if}></td>
          <td>{$r.label|escape:'html':'UTF-8'}</td>
          <td>
            <select class="form-control se-channel" name="ev[{$r.key|escape:'html':'UTF-8'}][channel]">
              {foreach from=$se_channels key=ck item=cl}<option value="{$ck|escape:'html':'UTF-8'}"{if $ck == $r.channel} selected="selected"{/if}>{$cl|escape:'html':'UTF-8'}</option>{/foreach}
            </select>
          </td>
          <td>
            <div class="se-sms-part"{if $r.channel == 'whatsapp'} style="display:none"{/if}>
            <select class="form-control se-template" name="ev[{$r.key|escape:'html':'UTF-8'}][template]">
              <option value="">-</option>
              {assign var='se_tfound' value=false}
              {foreach from=$se_templates item=t}
                {if $t == $r.template}{assign var='se_tfound' value=true}{/if}
                <option value="{$t|escape:'html':'UTF-8'}"{if $t == $r.template} selected="selected"{/if}>{$t|escape:'html':'UTF-8'}</option>
              {/foreach}
              {if $r.template && !$se_tfound}<option value="{$r.template|escape:'html':'UTF-8'}" selected="selected">{$r.template|escape:'html':'UTF-8'}</option>{/if}
            </select>
            <div class="se-slots">
              {foreach from=$r.slots item=s name=sl}
                <input type="text" list="se-fields" class="form-control" style="margin-top:4px" name="ev[{$r.key|escape:'html':'UTF-8'}][slots][]" value="{$s|escape:'html':'UTF-8'}" placeholder="{l s='Blank' mod='springedgesms'} {$smarty.foreach.sl.iteration|intval}">
              {/foreach}
            </div>
            </div>
            <div class="se-wa-part"{if $r.channel == 'sms'} style="display:none"{/if}>
              <label style="margin-top:6px">{l s='WhatsApp template' mod='springedgesms'}</label>
              <select class="form-control" name="ev[{$r.key|escape:'html':'UTF-8'}][wa_template]">
                <option value="">-</option>
                {assign var='se_wfound' value=false}
                {foreach from=$se_wa_templates item=wt}
                  {if $wt.ref == $r.wa_template}{assign var='se_wfound' value=true}{/if}
                  <option value="{$wt.ref|escape:'html':'UTF-8'}"{if $wt.ref == $r.wa_template} selected="selected"{/if}>{$wt.label|escape:'html':'UTF-8'}</option>
                {/foreach}
                {if $r.wa_template && !$se_wfound}<option value="{$r.wa_template|escape:'html':'UTF-8'}" selected="selected">{$r.wa_template|escape:'html':'UTF-8'}</option>{/if}
              </select>
              <textarea class="form-control" style="margin-top:4px" rows="2" name="ev[{$r.key|escape:'html':'UTF-8'}][wa_values]" placeholder="{l s='Values, one per line, in the order of the template variables (or name=value for named variables)' mod='springedgesms'}">{$r.wa_values|escape:'html':'UTF-8'}</textarea>
              <input type="text" class="form-control" style="margin-top:4px" name="ev[{$r.key|escape:'html':'UTF-8'}][wa_header]" value="{$r.wa_header|escape:'html':'UTF-8'}" placeholder="{l s='Header: text, or https:// link to the image or PDF (only if the template has a header)' mod='springedgesms'}">
              <textarea class="form-control" style="margin-top:4px" rows="1" name="ev[{$r.key|escape:'html':'UTF-8'}][wa_buttons]" placeholder="{l s='Button values, one per line, in button order (only buttons that take a value)' mod='springedgesms'}">{$r.wa_buttons|escape:'html':'UTF-8'}</textarea>
            </div>
          </td>
        </tr>
      {/foreach}
      </tbody>
    </table>
  </div>

  <div class="panel">
    <div class="panel-heading">{l s='Send a test SMS' mod='springedgesms'}</div>
    <div class="form-group">
      <label class="control-label col-lg-3" for="se_test_phone">{l s='Phone' mod='springedgesms'}</label>
      <div class="col-lg-3"><input type="text" class="form-control" id="se_test_phone" name="test_phone" value=""></div>
    </div>
    <div class="form-group">
      <label class="control-label col-lg-3" for="se_test_template">{l s='Template' mod='springedgesms'}</label>
      <div class="col-lg-6">
        <select class="form-control" id="se_test_template" name="test_template">
          <option value="">-</option>
          {foreach from=$se_templates item=t}<option value="{$t|escape:'html':'UTF-8'}">{$t|escape:'html':'UTF-8'}</option>{/foreach}
        </select>
      </div>
    </div>
    <div class="form-group">
      <label class="control-label col-lg-3" for="se_test_values">{l s='Blank values (one per line)' mod='springedgesms'}</label>
      <div class="col-lg-4"><textarea class="form-control" id="se_test_values" name="test_values" rows="3"></textarea></div>
    </div>
    <div class="form-group"><div class="col-lg-offset-3 col-lg-6">
      <button type="submit" name="submitSpringedgeSms" value="1" class="btn btn-default" onclick="document.getElementById('se_action').value='test';">{l s='Save and send test' mod='springedgesms'}</button>
      <p class="help-block">{l s='A real SMS is sent and one credit is used.' mod='springedgesms'}</p>
    </div></div>
  </div>

  <div class="panel">
    <div class="panel-heading">{l s='Send a test WhatsApp' mod='springedgesms'}</div>
    <div class="form-group">
      <label class="control-label col-lg-3" for="se_test_wa_phone">{l s='Phone' mod='springedgesms'}</label>
      <div class="col-lg-3"><input type="text" class="form-control" id="se_test_wa_phone" name="test_wa_phone" value=""></div>
    </div>
    <div class="form-group">
      <label class="control-label col-lg-3" for="se_test_wa_template">{l s='WhatsApp template' mod='springedgesms'}</label>
      <div class="col-lg-6">
        <select class="form-control" id="se_test_wa_template" name="test_wa_template">
          <option value="">-</option>
          {foreach from=$se_wa_templates item=wt}<option value="{$wt.ref|escape:'html':'UTF-8'}">{$wt.label|escape:'html':'UTF-8'}</option>{/foreach}
        </select>
      </div>
    </div>
    <div class="form-group">
      <label class="control-label col-lg-3" for="se_test_wa_values">{l s='Values (one per line)' mod='springedgesms'}</label>
      <div class="col-lg-4"><textarea class="form-control" id="se_test_wa_values" name="test_wa_values" rows="3"></textarea></div>
    </div>
    <div class="form-group"><div class="col-lg-offset-3 col-lg-6">
      <button type="submit" name="submitSpringedgeSms" value="1" class="btn btn-default" onclick="document.getElementById('se_action').value='wa_test';">{l s='Save and send test WhatsApp' mod='springedgesms'}</button>
      <p class="help-block">{l s='A real WhatsApp message is sent and charged by SpringEdge.' mod='springedgesms'}</p>
    </div></div>
  </div>

  <input type="hidden" name="springedgesms_action" id="se_action" value="save">
  <div class="panel-footer" style="overflow:hidden">
    <a class="btn btn-default pull-left" href="{$se_log_url|escape:'html':'UTF-8'}">{l s='Open the SMS log' mod='springedgesms'}</a>
    <button type="submit" name="submitSpringedgeSms" value="1" class="btn btn-primary pull-right" onclick="document.getElementById('se_action').value='save';">{l s='Save' mod='springedgesms'}</button>
    <button type="submit" name="submitSpringedgeSms" value="1" class="btn btn-default pull-right" style="margin-right:8px" onclick="document.getElementById('se_action').value='check';">{l s='Save and refresh from SpringEdge' mod='springedgesms'}</button>
  </div>
</form>
