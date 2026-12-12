{include file='header'}

{if $categoryNodeList->hasChildren() && $objectType->getProcessor()->canEditCategory()}
	<script data-relocate="true">
		require(['WoltLabSuite/Core/Ui/Sortable/List'], function (UiSortableList) {
			new UiSortableList({
				containerId: 'categoryList',
				className: 'wcf\\data\\category\\CategoryAction',
				maxNestingLevel: {if $objectType->getProcessor()->getMaximumNestingLevel() == -1}undefined{else}{$objectType->getProcessor()->getMaximumNestingLevel()}{/if},
			});
		});
	</script>
{/if}

<header class="contentHeader">
	<div class="contentHeaderTitle">
		<h1 class="contentTitle">{unsafe:$objectType->getProcessor()->getLanguageVariable('list')}</h1>
	</div>
	
	{hascontent}
		<nav class="contentHeaderNavigation">
			<ul>
				{content}
					{if $objectType->getProcessor()->canAddCategory()}
						<li><a href="{link controller=$addController application=$objectType->getProcessor()->getApplication()}{/link}" class="button buttonPrimary">{icon name='plus'} <span>{unsafe:$objectType->getProcessor()->getLanguageVariable('add')}</span></a></li>
					{/if}
						
					{event name='contentHeaderNavigation'}
				{/content}
			</ul>
		</nav>
	{/hascontent}
</header>

{hascontent}
	<div id="categoryList" class="section{if $objectType->getProcessor()->canEditCategory()} sortableListContainer{/if}">
		<ol class="categoryList sortableList jsObjectActionContainer" data-object-action-class-name="wcf\data\category\CategoryAction" data-object-id="0">
			{content}
				{assign var=oldDepth value=0}
				{foreach from=$categoryNodeList item='category'}
					{section name=i loop=$oldDepth-$categoryNodeList->getDepth()}</ol></li>{/section}
					
					<li class="{if $objectType->getProcessor()->canEditCategory()}sortableNode {if $categoryNodeList->getDepth() == $objectType->getProcessor()->getMaximumNestingLevel()}sortableNoNesting {/if}{/if}jsCategory jsObjectActionObject" data-object-id="{$category->getObjectID()}">
						<span class="sortableNodeLabel">
							<span class="title">
								{event name='beforeTitle'}
								
								{if $objectType->getProcessor()->canEditCategory()}
									<a href="{link controller=$editController application=$objectType->getProcessor()->getApplication() id=$category->categoryID title=$category->getTitle()}{/link}">{$category->getTitle()}</a>
								{else}
									{$category->getTitle()}
								{/if}
							</span>
							
							<span class="statusDisplay buttons">
								<span class="sortableNodeHandle">
									{icon name='arrows-up-down-left-right'}
								</span>
								
								{if $objectType->getProcessor()->canEditCategory()}
									{objectAction action="toggle" isDisabled=$category->isDisabled}
									<a href="{link controller=$editController application=$objectType->getProcessor()->getApplication() id=$category->categoryID title=$category->getTitle()}{/link}" title="{lang}wcf.global.button.edit{/lang}" class="jsTooltip">{icon name='pencil'}</a>
								{/if}
								
								{if $objectType->getProcessor()->canDeleteCategory() && $objectType->getProcessor()->isDeletable($category->getDecoratedObject())}
									<button
										type="button"
										class="jsObjectAction jsTooltip"
										title="{lang}wcf.global.button.delete{/lang}"
										data-object-action="delete"
										data-confirm-message="{unsafe:$objectType->getProcessor()->getLanguageVariable('delete.sure')}"
									>
										{icon name='xmark'}
									</button>
								{/if}
								
								{event name='itemButtons'}
							</span>
						</span>
						
						<ol class="categoryList sortableList jsObjectActionObjectChildren" data-object-id="{$category->categoryID}">{if !$categoryNodeList->current()->hasChildren()}</ol></li>{/if}
					{assign var=oldDepth value=$categoryNodeList->getDepth()}
				{/foreach}
				{section name=i loop=$oldDepth}</ol></li>{/section}
			{/content}
		</ol>
	</div>
	
	<div class="formSubmit">
		<button type="button" class="button buttonPrimary" data-type="submit">{lang}wcf.global.button.saveSorting{/lang}</button>
	</div>
{hascontentelse}
	<woltlab-core-notice type="info">{unsafe:$objectType->getProcessor()->getLanguageVariable('noneAvailable')}</woltlab-core-notice>
{/hascontent}

{include file='footer'}
