{include file='header' pageTitle='wcf.acp.user.bulkProcessing'}

<header class="contentHeader">
	<div class="contentHeaderTitle">
		<h1 class="contentTitle">{lang}wcf.acp.user.bulkProcessing{/lang}</h1>
	</div>

	{hascontent}
		<nav class="contentHeaderNavigation">
			<ul>
				{content}{event name='contentHeaderNavigation'}{/content}
			</ul>
		</nav>
	{/hascontent}
</header>

{if $success|isset}
	<woltlab-core-notice type="success">{lang}wcf.acp.user.bulkProcessing.success{/lang}</woltlab-core-notice>
{/if}

{unsafe:$form->getHtml()}

{include file='footer'}
