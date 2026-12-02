<div class="userPermission" data-option-id="{$permission->option->optionID}" data-option-name="{$permission->option->optionName}">
	<div class="userPermission__label">
		<div class="userPermission__title">{lang}wcf.acp.group.option.{$permission->option->optionName}{/lang}</div>
		{hascontent}
			<div class="userPermission__description">{content}{lang __optional=true}wcf.acp.group.option.{$permission->option->optionName}.description{/lang}{/content}</div>
		{/hascontent}
	</div>

	<div class="userPermission__value">
		<span class="userPermission__key">{lang}wcf.acp.user.permission.value{/lang}</span>
		{unsafe:$formattedValue}
	</div>

	<div class="userPermission__sources">
		<span class="userPermission__key">{lang}wcf.acp.user.permission.sources{/lang}</span>
		{if $permission->isOwnerLocked}
			<span class="userPermission__ownerLocked jsTooltip" title="{lang}wcf.acp.group.ownerGroupPermission{/lang}">
				{icon name='shield-halved'}
			</span>
		{/if}
		{if $sourceGroups|count}
			<ul class="userPermission__sourceList">
				{foreach from=$sourceGroups item=sourceGroup}
					<li><span class="badge">{$sourceGroup->getName()}</span></li>
				{/foreach}
			</ul>
		{else}
			<span class="userPermission__empty">-</span>
		{/if}
	</div>

	<div class="userPermission__actions">
		{if $canEdit}
			<button type="button" class="button buttonGhost small jsTooltip userPermission__edit" title="{lang}wcf.global.button.edit{/lang}" data-endpoint="{$editLink}">
				{icon name='pencil'}
			</button>
		{/if}
	</div>
</div>
