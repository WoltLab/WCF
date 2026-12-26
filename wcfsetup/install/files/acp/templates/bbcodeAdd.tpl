{include file='header' pageTitle='wcf.acp.bbcode.'|concat:$action}

<header class="contentHeader">
	<div class="contentHeaderTitle">
		<h1 class="contentTitle">{lang}wcf.acp.bbcode.{$action}{/lang}{if $action == 'edit'}: {$formObject->bbcodeTag}{/if}</h1>
	</div>
	
	{hascontent}
		<nav class="contentHeaderNavigation">
			<ul>
				{content}
					{if $action == 'edit'}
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

{if $action == 'add'}
	<woltlab-core-notice type="info">{lang}wcf.acp.bbcode.add.userGroupOptionInfo{/lang}</woltlab-core-notice>
{/if}

{unsafe:$form->getHtml()}

{include file='footer'}
