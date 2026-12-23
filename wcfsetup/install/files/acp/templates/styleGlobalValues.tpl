{include file='header' pageTitle='wcf.acp.style.globalValues'}

<header class="contentHeader">
	<div class="contentHeaderTitle">
		<h1 class="contentTitle">{lang}wcf.acp.style.globalValues{/lang}</h1>
		<p class="contentHeaderDescription">{lang}wcf.acp.style.globalValues.description{/lang}</p>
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

{if $form->showsSuccessMessage()}
	<script data-relocate="true">
		require(["WoltLabSuite/Core/Devtools/Style/LiveReload"], (LiveReload) => LiveReload.notify());
	</script>
{/if}

{unsafe:$form->getHtml()}

{include file='footer'}
