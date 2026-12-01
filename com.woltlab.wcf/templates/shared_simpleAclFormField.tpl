{if !$__aclSimplePrefix|isset}{assign var='__aclSimplePrefix' value=''}{/if}
{if !$__aclInputName|isset}{assign var='__aclInputName' value='aclValues'}{/if}
{if !$__supportsInvertedPermissions|isset}{assign var='__supportsInvertedPermissions' value=false}{/if}
{if !$invertPermissions|isset}{assign var='invertPermissions' value=false}{/if}

<div class="aclSimple__mode">
	<span id="{$__aclSimplePrefix}aclModeLabel" class="aclSimple__label">{lang}wcf.acl.access.visibleFor{/lang}</span>
	<div class="aclChoice" role="radiogroup" aria-labelledby="{$__aclSimplePrefix}aclModeLabel">
		<label class="aclChoice__option">
			<input type="radio" id="{$__aclSimplePrefix}aclAllowAll" name="{unsafe:$__aclInputName}[allowAll]" value="1"{if $aclValues[allowAll]} checked{/if}>
			<span class="aclChoice__text">
				<span class="aclChoice__title">{lang}wcf.acl.access.mode.all{/lang}</span>
				<span class="aclChoice__description">{lang}wcf.acl.access.mode.all.description{/lang}</span>
			</span>
		</label>
		<label class="aclChoice__option">
			<input type="radio" id="{$__aclSimplePrefix}aclAllowAll_no" name="{unsafe:$__aclInputName}[allowAll]" value="0"{if !$aclValues[allowAll] && !$invertPermissions} checked{/if}>
			<span class="aclChoice__text">
				<span class="aclChoice__title">{lang}wcf.acl.access.mode.grant{/lang}</span>
				<span class="aclChoice__description">{lang}wcf.acl.access.mode.grant.description{/lang}</span>
			</span>
		</label>
		{if $__supportsInvertedPermissions}
			<label class="aclChoice__option">
				<input type="radio" id="{$__aclSimplePrefix}aclDenySelected" name="{unsafe:$__aclInputName}[allowAll]" value="0"{if !$aclValues[allowAll] && $invertPermissions} checked{/if}>
				<span class="aclChoice__text">
					<span class="aclChoice__title">{lang}wcf.acl.access.mode.deny{/lang}</span>
					<span class="aclChoice__description">{lang}wcf.acl.access.mode.deny.description{/lang}</span>
				</span>
			</label>
		{/if}
	</div>
</div>
{if $__supportsInvertedPermissions}
	<input type="hidden" id="{$__aclSimplePrefix}invertPermissions" name="{$__aclSimplePrefix}invertPermissions" value="{if !$aclValues[allowAll] && $invertPermissions}1{else}0{/if}">
{/if}

<div class="aclSimple__selection" id="{$__aclSimplePrefix}aclInputContainer"{if $aclValues[allowAll]} style="display: none;"{/if}>
	<label for="{$__aclSimplePrefix}aclSearchInput" id="{$__aclSimplePrefix}aclSearchInputLabel" class="aclSimple__label">{*
		*}{if $invertPermissions}{lang}wcf.acl.access.denied{/lang}{else}{lang}wcf.acl.access.granted{/lang}{/if}{*
	*}</label>
	<div class="aclSearch">
		{icon name='magnifying-glass'}
		<input type="text" id="{$__aclSimplePrefix}aclSearchInput" class="long" placeholder="{lang}wcf.acl.search.description{/lang}">
	</div>
	<ul id="{$__aclSimplePrefix}aclAccessList" class="aclChips" aria-labelledby="{$__aclSimplePrefix}aclSearchInputLabel">
		{foreach from=$aclValues[group] item=aclGroup}
			<li class="aclChip">
				{icon name='users'}
				<span class="aclChip__label">{$aclGroup}</span>
				<button type="button" class="aclChip__remove jsTooltip" title="{lang label=$aclGroup}wcf.acl.access.remove{/lang}">
					{icon name='xmark'}
				</button>
				<input type="hidden" name="{unsafe:$__aclInputName}[group][]" value="{$aclGroup->groupID}">
			</li>
		{/foreach}
		{foreach from=$aclValues[user] item=aclUser}
			<li class="aclChip">
				{icon name='user'}
				<span class="aclChip__label">{$aclUser}</span>
				<button type="button" class="aclChip__remove jsTooltip" title="{lang label=$aclUser}wcf.acl.access.remove{/lang}">
					{icon name='xmark'}
				</button>
				<input type="hidden" name="{unsafe:$__aclInputName}[user][]" value="{$aclUser->userID}">
			</li>
		{/foreach}
	</ul>
</div>

<script data-relocate="true">
	require(['WoltLabSuite/Core/Ui/Acl/Simple'], function(UiAclSimple) {
		{jsphrase name='wcf.acl.access.granted'}
		{jsphrase name='wcf.acl.access.denied'}
		WoltLabLanguage.registerPhrase('wcf.acl.access.remove', '{jslang __literal=true}wcf.acl.access.remove{/jslang}');

		new UiAclSimple('{unsafe:$__aclSimplePrefix|encodeJS}', '{unsafe:$__aclInputName|encodeJS}');
	});
</script>
