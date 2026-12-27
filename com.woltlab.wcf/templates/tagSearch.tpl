{include file='header' __disableAds=true}

{unsafe:$form->getHtml()}

{if !$tags|empty}
	<section class="section">
		<h2 class="sectionTitle">{lang}wcf.search.type.tags.popular{/lang}</h2>
		
		{include file='tagCloudBox'}
	</section>
{/if}

{include file='footer' __disableAds=true}
