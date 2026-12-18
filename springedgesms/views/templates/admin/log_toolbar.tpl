{**
 * Copyright (c) Spring Edge. All rights reserved.
 * @author    Spring Edge
 * @copyright Spring Edge
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 *}
<div class="panel">
  <form method="post" action="{$se_refresh_action|escape:'html':'UTF-8'}">
    <p>{l s='Messages show AWAITED-DLR until SpringEdge reports back. The callback fills it in by itself when your shop address is public; this button asks SpringEdge about the latest 30 waiting messages.' mod='springedgesms'}</p>
    <button type="submit" name="submitSpringedgeRefresh" value="1" class="btn btn-primary">{l s='Refresh delivery status' mod='springedgesms'}</button>
  </form>
</div>
