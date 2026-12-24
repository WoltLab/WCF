{include file='header' pageTitle='wcf.acp.style.exportStyle'}

<header class="contentHeader">
	<div class="contentHeaderTitle">
		<h1 class="contentTitle">{lang}wcf.acp.style.exportStyle{/lang}</h1>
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

{unsafe:$form->getHtml()}

<script data-relocate="true">
	{
		const form = document.getElementById("{unsafe:$form->getId()|encodeJS}");
		form.addEventListener("submit", () => {
			// The response is a download, the page stays open with the button that
			// has been disabled by the `FormGuard`.
			setTimeout(() => {
				form.querySelector('input[type="submit"]').disabled = false;
			}, 1_000);
		});
	}
</script>

{include file='footer'}
