{include file='header' pageTitle='wcf.acp.application.list'}

<header class="contentHeader">
	<div class="contentHeaderTitle">
		<h1 class="contentTitle">{lang}wcf.acp.application.list{/lang}</h1>
	</div>
	
	{hascontent}
		<nav class="contentHeaderNavigation">
			<ul>
				{content}{event name='contentHeaderNavigation'}{/content}
			</ul>
		</nav>
	{/hascontent}
</header>

{unsafe:$form->getHtml()}

{* Keep the cookie domain in sync if it was previously identical. *}
{if $syncCookieDomain}
	<script data-relocate="true">
		{
			const domainName = document.getElementById("domainName");
			const cookieDomain = document.getElementById("cookieDomain");

			domainName.addEventListener("input", () => {
				cookieDomain.value = domainName.value;
			});
		}
	</script>
{/if}

<footer class="contentFooter">
	{hascontent}
		<nav class="contentFooterNavigation">
			<ul>
				{content}{event name='contentFooterNavigation'}{/content}
			</ul>
		</nav>
	{/hascontent}
</footer>

{include file='footer'}
