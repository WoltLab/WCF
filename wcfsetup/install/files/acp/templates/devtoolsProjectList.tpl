{include file='header' pageTitle='wcf.acp.devtools.project.list'}

<header class="contentHeader">
	<div class="contentHeaderTitle">
		<h1 class="contentTitle">{lang}wcf.acp.devtools.project.list{/lang}{if $gridView->countRows()} <span class="badge badgeInverse">{#$gridView->countRows()}</span>{/if}</h1>
	</div>
	
	<nav class="contentHeaderNavigation">
		<ul>
			<li><button type="button" class="button jsDevtoolsProjectImport" data-endpoint="{link controller='DevtoolsProjectImport'}{/link}">{icon name='magnifying-glass'} <span>{lang}wcf.acp.devtools.project.quickSetup{/lang}</span></button></li>
			<li><a href="{link controller='DevtoolsProjectAdd'}{/link}" class="button buttonPrimary">{icon name='plus'} <span>{lang}wcf.acp.devtools.project.add{/lang}</span></a></li>
			
			{event name='contentHeaderNavigation'}
		</ul>
	</nav>
</header>

<woltlab-core-notice type="info">{lang}wcf.acp.devtools.project.introduction{/lang}</woltlab-core-notice>

{if $gridView->countRows()}
	<div class="section">
		<dl>
			<dt>
				<label for="filterByName">{lang}wcf.acp.devtools.project.filterByName{/lang}</label>
			</dt>
			<dd>
				<input type="text" id="filterByName" class="long">
				<small>{lang}wcf.acp.devtools.project.filterByName.description{/lang}</small>
			</dd>
		</dl>
	</div>
{/if}

<div class="section">
	{unsafe:$gridView->render()}
</div>

<script data-relocate="true">
	require(['WoltLabSuite/Core/Acp/Ui/Devtools/Project/FilterByName', 'WoltLabSuite/Core/Acp/Ui/Devtools/Project/Import'], ({ setup: setupFilterByName }, { setup: setupImport }) => {
		setupImport();

		{if $gridView->countRows()}
			setupFilterByName('{unsafe:$gridView->getID()|encodeJS}_table');
		{/if}
	});
</script>

<style>
.gridView__row.devtoolsProject--highlighted .gridView__column {
	background-color: var(--wcfTabularBoxBackgroundActive);
}

.gridView__row .devtoolsProject__path {
	min-width: 200px;
	overflow-wrap: anywhere;
	white-space: normal;
}
</style>

{include file='footer'}
