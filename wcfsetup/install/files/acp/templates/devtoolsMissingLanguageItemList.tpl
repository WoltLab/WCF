{include file='header' pageTitle='wcf.acp.menu.link.devtools.missingLanguageItem.list'}

<header class="contentHeader">
	<div class="contentHeaderTitle">
		<h1 class="contentTitle">{lang}wcf.acp.menu.link.devtools.missingLanguageItem.list{/lang}</h1>
	</div>
	
	{hascontent}
		<nav class="contentHeaderNavigation">
			<ul>
				{content}
					{if $gridView->countRows()}
						<li><button type="button" class="button jsDeleteResolvedMissingLanguageItems">{icon name='xmark'} <span>{lang}wcf.acp.devtools.missingLanguageItem.clearExistingLog{/lang}</span></button></li>
						<li><button type="button" class="button jsClearMissingLanguageItems">{icon name='xmark'} <span>{lang}wcf.acp.devtools.missingLanguageItem.clearLog{/lang}</span></button></li>
					{/if}
					
					{event name='contentHeaderNavigation'}
				{/content}
			</ul>
		</nav>
	{/hascontent}
</header>

<div class="section">
	{unsafe:$gridView->render()}
</div>

<script data-relocate="true">
	require(["WoltLabSuite/Core/Acp/Ui/Devtools/Missing/Language/Item/List"], ({ setup }) => {
		{jsphrase name='wcf.acp.devtools.missingLanguageItem.stackTrace'}
		{jsphrase name='wcf.acp.devtools.missingLanguageItem.clearLog.confirmMessage'}
		{jsphrase name='wcf.acp.devtools.missingLanguageItem.clearExistingLog.confirmMessage'}
		
		setup();
	});
</script>

{include file='footer'}
