{assign var='__pageHeaderLayout' value=$__wcf->getStyleHandler()->getStyle()->getVariable('pageHeaderLayout')}
<div id="pageHeaderContainer" class="pageHeaderContainer pageHeaderContainer--{$__pageHeaderLayout}">
	{if $__pageHeaderLayout === 'logoTop'}
		<div id="pageHeaderFacade" class="pageHeaderFacade">
			<div class="layoutBoundary">
				{include file='system_pageHeaderLogo'}
			</div>
		</div>
	{/if}
	
	<header id="pageHeader" class="pageHeader">
		<div id="pageHeaderPanel" class="pageHeaderPanel">
			<div class="layoutBoundary">
				{if $__pageHeaderLayout === 'logoInBar'}
					{include file='system_pageHeaderLogo'}
				{else}
					{* The logo row is hidden on small screens, the bar shows the mobile logo instead. *}
					<a href="{if PAGE_LOGO_LINK_TO_APP_DEFAULT}{link application=$__wcf->getActiveApplication()->getAbbreviation()}{/link}{else}{link}{/link}{/if}" class="pageHeaderBarLogo" aria-label="{PAGE_TITLE|phrase}">
						<img src="{$__wcf->getStyleHandler()->getStyle()->getPageLogoMobile()}" alt="" class="pageHeaderLogoSmall"{*
							*}{if $__wcf->getStyleHandler()->getStyle()->getPageLogoSmallHeight()} height="{$__wcf->getStyleHandler()->getStyle()->getPageLogoSmallHeight()}"{/if}{*
							*}{if $__wcf->getStyleHandler()->getStyle()->getPageLogoSmallWidth()} width="{$__wcf->getStyleHandler()->getStyle()->getPageLogoSmallWidth()}"{/if}{*
							*} loading="eager">
					</a>
				{/if}
				
				{include file='system_pageHeaderMenu' sandbox=true}
				
				{include file='system_pageHeaderSearch'}
				
				{include file='system_pageHeaderUser'}
				
				{* Moves the items that do not fit into "More" before the first paint. The space for the menu depends on
				   the user panel above. Must match `updateOverflow()` in `WoltLabSuite/Core/Component/MainMenu`, which takes over later. *}
				<script data-cfasync="false">
				{
					const menu = document.querySelector("#mainMenu .boxMenu");
					const overflowItem = menu.querySelector(":scope > .mainMenuOverflow");
					const items = Array.from(menu.children).filter((item) => item !== overflowItem);
					const isOverflowing = () => {
						const menuRect = menu.getBoundingClientRect();
						return Array.from(menu.children).some((item) => {
							const rect = item.getBoundingClientRect();
							return !item.hidden && (rect.left < menuRect.left - 0.5 || rect.right > menuRect.right + 0.5);
						});
					};

					if (matchMedia("(min-width: 1025px)").matches && isOverflowing()) {
						{* The item of the current page stays in the bar, its original position would be lost otherwise. *}
						items.forEach((item, index) => {
							item.dataset.position = index;
						});

						overflowItem.hidden = false;
						const movableItems = items.filter((item) => !item.classList.contains("active"));
						while (movableItems.length > 0 && isOverflowing()) {
							overflowItem.querySelector("ol").prepend(movableItems.pop());
						}
					}
				}
				</script>
				
				<button
					type="button"
					class="pageHeaderMenuMobile"
					aria-controls="mainMenu"
					aria-expanded="false"
					aria-label="{lang}wcf.menu.page{/lang}"
					data-drawer-target="mainMenu"
				>
					{icon size=24 name='bars'}
				</button>
			</div>
		</div>
	</header>
	
	{if $__pageHeaderLayout === 'logoBelow'}
		<div id="pageHeaderFacade" class="pageHeaderFacade">
			<div class="layoutBoundary">
				{include file='system_pageHeaderLogo'}
			</div>
		</div>
	{/if}
	
	{hascontent}
		<div class="boxesHero">
			<div class="layoutBoundary">
				<div class="boxContainer">
					{content}
						{if !$boxesHero|empty}
							{unsafe:$boxesHero}
						{/if}

						{foreach from=$__wcf->getBoxHandler()->getBoxes('hero') item=box}
							{unsafe:$box->render()}
						{/foreach}
					{/content}
				</div>
			</div>
		</div>
	{/hascontent}
</div>
