<div class="userGroupOptionValues" id="{$field->getPrefixedId()}">
	{foreach from=$field->getEditableGroups() key=groupID item=group}
		<div class="userGroupOptionValues__group" data-group-id="{$groupID}" data-group-type="{$group->groupType}" role="group" aria-labelledby="{$field->getPrefixedId()}_{$groupID}_label">
			<div class="userGroupOptionValues__groupName" id="{$field->getPrefixedId()}_{$groupID}_label">{$group->getName()}</div>
			<div class="userGroupOptionValues__input">
				{unsafe:$field->getFormElement($group)}
			</div>
		</div>
	{/foreach}

	{foreach from=$field->getReadOnlyGroups() key=groupID item=readOnlyGroup}
		<div class="userGroupOptionValues__group userGroupOptionValues__group--readOnly">
			<div class="userGroupOptionValues__groupName">{$readOnlyGroup[group]->getName()}</div>
			<div class="userGroupOptionValues__input">
				{unsafe:$readOnlyGroup[value]}
				<span class="userGroupOptionValues__readOnlyHint">{lang}wcf.acp.user.permission.edit.readOnly{/lang}</span>
			</div>
		</div>
	{/foreach}
</div>
