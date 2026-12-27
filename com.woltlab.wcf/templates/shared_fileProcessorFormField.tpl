{unsafe:$fileProcessorHtmlElement}
{if $uploaderToken !== null}
	<input type="hidden" id="{$field->getPrefixedId()}_uploaderToken" name="{$field->getPrefixedId()}_uploaderToken" value="{$uploaderToken}">
{/if}

{assign var="files" value=$field->getFiles()}
{if $field->isBigPreview()}
	<div class="fileUpload__preview">
		{if $field->getValue()}
			{assign var="file" value=$files|reset}
			{unsafe:$file->toHtmlElement(null, $uploaderToken)}
		{/if}
	</div>
{else}
	<ul class="fileList">
		{foreach from=$files item=file}
			<li class="fileList__item">
				{unsafe:$file->toHtmlElement(null, $uploaderToken)}
			</li>
		{/foreach}
	</ul>
{/if}

<script data-relocate="true">
	require(["WoltLabSuite/Core/Form/Builder/Field/Controller/FileProcessor"], ({ FileProcessor }) => {
		new FileProcessor(
			'{unsafe:$field->getPrefixedId()|encodeJS}',
			{if $field->isSingleFileUpload()}true{else}false{/if},
			{if $field->isBigPreview()}true{else}false{/if},
			{if $field->isSimpleReplace()}true{else}false{/if},
			{if $field->isHideDeleteButton()}true{else}false{/if},
			{if $field->getThumbnailSize() === null}undefined{else}'{unsafe:$field->getThumbnailSize()|encodeJS}'{/if},
			[{implode from=$actionButtons item=actionButton}{
				title: '{unsafe:$actionButton['title']|encodeJS}',
				icon: {if $actionButton['icon'] === null}undefined{else}'{unsafe:$actionButton['icon']->toHtml()|encodeJS}'{/if},
				actionName: '{unsafe:$actionButton['actionName']|encodeJS}',
			}{/implode} ],
			{if $field->isSortable()}true{else}false{/if},
		);
	});

	{foreach from=$actionButtons item=actionButton}
		{include application=$actionButton['application'] file=$actionButton['template']}
	{/foreach}
</script>
