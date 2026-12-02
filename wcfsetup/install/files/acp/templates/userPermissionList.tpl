{include file='header' pageTitle='wcf.acp.user.permission.list'}

<header class="contentHeader">
	<div class="contentHeaderTitle">
		<h1 class="contentTitle">{lang}wcf.acp.user.permission.list{/lang}: {$user->username}</h1>
	</div>

	{hascontent}
		<nav class="contentHeaderNavigation">
			<ul>
				{content}
					{event name='contentHeaderNavigation'}
				{/content}
			</ul>
		</nav>
	{/hascontent}
</header>

<div class="section userPermissionList" id="userPermissionList">
	<div class="userPermissionList__filter">
		<input
			type="search"
			id="userPermissionListFilter"
			class="long"
			placeholder="{lang}wcf.acp.user.permission.filter.placeholder{/lang}"
			aria-label="{lang}wcf.acp.user.permission.filter.placeholder{/lang}"
			aria-controls="userPermissionListContent"
		>
	</div>

	<woltlab-core-notice type="info" class="userPermissionList__noResults" hidden>{lang}wcf.acp.user.permission.filter.noResults{/lang}</woltlab-core-notice>

	<div class="section tabMenuContainer userPermissionList__content" id="userPermissionListContent">
		<nav class="tabMenu">
			<ul>
				{foreach from=$optionTree item=categoryLevel1}
					<li><a href="#{$categoryLevel1[object]->categoryName|rawurlencode}">{lang}wcf.acp.group.option.category.{$categoryLevel1[object]->categoryName}{/lang}</a></li>
				{/foreach}
			</ul>
		</nav>

		{foreach from=$optionTree item=categoryLevel1}
			<div id="{$categoryLevel1[object]->categoryName}" class="tabMenuContainer tabMenuContent userPermissionList__category">
				<nav class="menu">
					<ul>
						{foreach from=$categoryLevel1[categories] item=$categoryLevel2}
							{assign var=__categoryLevel2Name value=$categoryLevel1[object]->categoryName|concat:'-':$categoryLevel2[object]->categoryName}
							<li><a href="#{$__categoryLevel2Name|rawurlencode}">{lang}wcf.acp.group.option.category.{$categoryLevel2[object]->categoryName}{/lang}</a></li>
						{/foreach}
					</ul>
				</nav>

				{foreach from=$categoryLevel1[categories] item=categoryLevel2}
					<div id="{$categoryLevel1[object]->categoryName}-{$categoryLevel2[object]->categoryName}" class="tabMenuContent hidden userPermissionList__category">
						<h2 class="userPermissionList__breadcrumb">
							{lang}wcf.acp.group.option.category.{$categoryLevel1[object]->categoryName}{/lang}
							&raquo;
							{lang}wcf.acp.group.option.category.{$categoryLevel2[object]->categoryName}{/lang}
						</h2>

						{if $categoryLevel2[options]|count}
							<div class="section userPermissionList__section">
								{foreach from=$categoryLevel2[options] item=optionData}
									{unsafe:$permissionListView->renderItem($optionData[object])}
								{/foreach}
							</div>
						{/if}

						{foreach from=$categoryLevel2[categories] item=categoryLevel3}
							<section class="section userPermissionList__section">
								<header class="sectionHeader">
									<h2 class="sectionTitle">{lang}wcf.acp.group.option.category.{$categoryLevel3[object]->categoryName}{/lang}</h2>
									{hascontent}<p class="sectionDescription">{content}{lang __optional=true}wcf.acp.group.option.category.{$categoryLevel3[object]->categoryName}.description{/lang}{/content}</p>{/hascontent}
								</header>

								{foreach from=$categoryLevel3[options] item=optionData}
									{unsafe:$permissionListView->renderItem($optionData[object])}
								{/foreach}
							</section>
						{/foreach}
					</div>
				{/foreach}
			</div>
		{/foreach}
	</div>
</div>

<script data-relocate="true">
	require(['WoltLabSuite/Core/Acp/Controller/User/PermissionList'], ({ setup }) => {
		setup(document.getElementById('userPermissionList'));
	});
</script>

{include file='footer'}
