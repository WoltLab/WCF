{include file='header' pageTitle='wcf.acp.page.'|concat:$action}

{if $action == 'add'}
	<script data-relocate="true">
		require(["WoltLabSuite/Core/Acp/Ui/Page/CustomUrl"], ({ setup }) => {
			setup();
		});
	</script>
{elseif $page->pageType !== 'system'}
	<script data-relocate="true">
		require(["WoltLabSuite/Core/Acp/Ui/Page/Copy"], (AcpUiPageCopy) => {
			{jsphrase name='wcf.acp.page.copy'}

			AcpUiPageCopy.init();
		});
	</script>
	<div id="acpPageCopyDialog" style="display: none">
		<div>
			{lang}wcf.acp.page.copy.description{/lang}
		</div>

		<div class="formSubmit">
			<a href="{link controller='PageAdd' presetPageID=$page->pageID}{/link}" class="button buttonPrimary">{lang}wcf.global.button.submit{/lang}</a>
		</div>
	</div>
{/if}

<header class="contentHeader">
	<div class="contentHeaderTitle">
		<h1 class="contentTitle">{lang}wcf.acp.page.{$action}{/lang}{if $action == 'edit'}: {$page->name}{/if}</h1>
	</div>

	{hascontent}
		<nav class="contentHeaderNavigation">
			<ul>
				{content}
					{if $action == 'edit'}
						{if $page->pageType !== 'system'}
							<li><a href="#" class="button jsButtonCopyPage">{icon name='copy'} {lang}wcf.acp.page.button.copyPage{/lang}</a></li>
						{/if}
						<li>
							{unsafe:$interactionContextMenu->render()}
						</li>
					{/if}
					{event name='contentHeaderNavigation'}
				{/content}
			</ul>
		</nav>
	{/hascontent}
</header>

{if $action == 'edit' && !$lastVersion|empty}
	<woltlab-core-notice type="info">{lang}wcf.acp.page.lastVersion{/lang}</woltlab-core-notice>
{/if}

{unsafe:$form->getHtml()}

{include file='footer'}
