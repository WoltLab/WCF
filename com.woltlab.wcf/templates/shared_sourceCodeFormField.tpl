{if $field->supportsCmsToolbar()}
	<ul class="codemirrorToolbar">
		<li><button type="button" id="codemirror-{$field->getPrefixedId()}-media" class="jsTooltip" title="{lang}wcf.editor.button.media{/lang}">{icon name='file'}</button></li>
		<li><button type="button" id="codemirror-{$field->getPrefixedId()}-page" class="jsTooltip" title="{lang}wcf.editor.button.page{/lang}">{icon name='file-lines'}</button></li>
	</ul>
	<script data-relocate="true">
		{include file='shared_mediaJavaScript'}

		require([
			"WoltLabSuite/Core/Acp/Ui/CodeMirror/Media",
			"WoltLabSuite/Core/Acp/Ui/CodeMirror/Page"
		], (
			AcpUiCodeMirrorMedia,
			AcpUiCodeMirrorPage
		) => {
			{jsphrase name='wcf.page.search'}
			{jsphrase name='wcf.page.search.error.tooShort'}
			{jsphrase name='wcf.page.search.error.noResults'}
			{jsphrase name='wcf.page.search.name'}
			{jsphrase name='wcf.page.search.results'}

			new AcpUiCodeMirrorMedia("{unsafe:$field->getPrefixedId()|encodeJS}");
			new AcpUiCodeMirrorPage("{unsafe:$field->getPrefixedId()|encodeJS}");
		});
	</script>
{/if}
<textarea id="{$field->getPrefixedId()}" {*
	*}name="{$field->getPrefixedId()}" {*
	*}{if !$field->getFieldClasses()|empty} class="{implode from=$field->getFieldClasses() item='class' glue=' '}{$class}{/implode}"{/if}{*
	*}{if $field->isAutofocused()} autofocus{/if}{*
	*}{if $field->isImmutable()} disabled{/if}{*
	*}{foreach from=$field->getFieldAttributes() key='attributeName' item='attributeValue'} {$attributeName}="{$attributeValue}"{/foreach}{*
*}>{$field->getValue()}</textarea>
<input type="hidden" class="codeMirrorScrollOffset" name="{$field->getPrefixedId()}_scrollOffset" value="{$field->getScrollOffset()}">

{include file='shared_codemirror' codemirrorMode=$field->getLanguage() codemirrorSelector='#'|concat:$field->getPrefixedId()}
