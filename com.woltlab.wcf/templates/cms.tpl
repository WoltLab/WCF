{if !$__wcf->isLandingPage()}
	{capture assign='pageTitle'}{$content->title}{/capture}
	{capture assign='contentTitle'}{$content->title}{/capture}
{/if}

{capture assign='headContent'}
	{if $page->isMultilingual && $page->getPageLanguages()|count > 1}
		{foreach from=$page->getPageLanguages() item='pageLanguage'}
			<link rel="alternate" hreflang="{$pageLanguage->getLanguage()->languageCode}" href="{$pageLanguage->getLink()}">
			{if $pageLanguage->getLanguage()->isDefault}
				<link rel="alternate" hreflang="x-default" href="{$pageLanguage->getLink()}">
			{/if}
		{/foreach}
	{/if}
{/capture}

{capture assign='contentInteractionButtons'}
	{if $page->isMultilingual && !$__wcf->user->isGuest() && $page->getPageLanguages()|count > 1}
		<div class="contentInteractionButton dropdown jsOnly">
			<button type="button" class="button small dropdownToggle boxFlag box24">
				<span><img src="{$activePageLanguage->getIconPath()}" alt="" class="iconFlag"></span>
				<span>{$activePageLanguage->languageName}</span>
			</button>
			<ul class="dropdownMenu">
				{foreach from=$page->getPageLanguages() item='pageLanguage'}
					<li class="boxFlag">
						<a class="box24" href="{$pageLanguage->getLink()}">
							<span><img src="{$pageLanguage->getLanguage()->getIconPath()}" alt="" class="iconFlag"></span>
							<span>{$pageLanguage->getLanguage()->languageName}</span>
						</a>
					</li>
				{/foreach}
			</ul>
		</div>
	{/if}

	{if $__wcf->getSession()->getPermission('admin.content.cms.canManagePage')}<a href="{link controller='PageEdit' id=$page->pageID isACP=true}{/link}" class="contentInteractionButton button small">{icon name='pencil'} <span>{lang}wcf.acp.page.edit{/lang}</span></a>{/if}
{/capture}

{if $page->showShareButtons()}
	{capture assign='contentInteractionShareButton'}
		<button type="button" class="button small wsShareButton jsTooltip" title="{lang}wcf.message.share{/lang}" data-link="{$content->getLink()}" data-link-title="{$content->getTitle()}">
			{icon name='share-nodes'}
		</button>
	{/capture}
{/if}

{include file='header'}

{if $page->isDisabled}
	<woltlab-core-notice type="info">{lang}wcf.page.isDisabled{/lang}</woltlab-core-notice>
{/if}

{if $content->content}
	{if $page->pageType == 'text'}
		<div class="section cmsContent htmlContent">
			{unsafe:$content->getFormattedContent()}
		</div>
	{elseif $page->pageType == 'html'}
		{unsafe:$content->getParsedContent()}
	{elseif $page->pageType == 'tpl'}
		{unsafe:$page->getParsedTemplate($content)}
	{/if}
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
