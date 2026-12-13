{assign var='soleReactionType' value=$__wcf->getReactionHandler()->getSoleReactionType()}
<button
	type="button"
	class="reactionButton jsTooltip button small{if $buttonClass|isset && $buttonClass} {$buttonClass}{/if}"
	title="{if $soleReactionType}{$soleReactionType->getTitle()}{else}{lang}wcf.reactions.react{/lang}{/if}"
	aria-pressed="{if $reactionData->reactionTypeID}true{else}false{/if}"
	data-reaction-type-id="{$reactionData->reactionTypeID}"
	data-reaction-object-type="{$reactionData->objectType}"
	data-object-id="{$reactionData->objectID}"
>
	{if $reactionData->getReactionType()}
		{unsafe:$reactionData->getReactionType()->renderIcon()}
	{elseif $soleReactionType}
		{unsafe:$soleReactionType->renderIcon()}
	{else}
		{icon name='face-smile'}
	{/if}
</button>
