{include file='header' pageTitle='wcf.acp.user.profileMenu.sort'}

<header class="contentHeader">
	<div class="contentHeaderTitle">
		<h1 class="contentTitle">{lang}wcf.acp.user.profileMenu.sort{/lang}</h1>
	</div>

	<nav class="contentHeaderNavigation">
		<ul>
			{if $userProfileMenuItemList|count > 1}
				<li>
					<button type="button" class="button jsChangeShowOrder">{icon name='up-down'} <span>{lang}wcf.global.changeShowOrder{/lang}</span></button>
				</li>
			{/if}

			{event name='contentHeaderNavigation'}
		</ul>
	</nav>
</header>

<div class="section">
	<ol class="nativeList">
		{foreach from=$userProfileMenuItemList item=menuItem}
			<li>{$menuItem}</li>
		{/foreach}
	</ol>
</div>

{if $userProfileMenuItemList|count > 1}
	<script data-relocate="true">
		require(["WoltLabSuite/Core/Component/ChangeShowOrder"], ({ setup }) => {
			{jsphrase name='wcf.global.changeShowOrder'}

			setup(
				document.querySelector(".jsChangeShowOrder"),
				"core/users/profile-menu-items/show-order",
			);
		});
	</script>
{/if}

{include file='footer'}
