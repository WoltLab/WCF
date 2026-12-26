<div id="{$field->getPrefixedId()}" class="bbcodeAttributeList" data-attributes="{$attributeRows|json}"></div>
<button type="button" id="{$field->getPrefixedId()}_add" class="button small">{lang}wcf.global.button.add{/lang}</button>
<template id="{$field->getPrefixedId()}_template">
	<div class="bbcodeAttributeList__header">
		<span class="bbcodeAttributeList__title"></span>
		<button type="button" class="button small bbcodeAttributeList__remove jsTooltip" title="{lang}wcf.global.button.delete{/lang}">
			{icon name='xmark'}
		</button>
	</div>

	<div class="formField">
		<div class="formField__label">
			<label>{lang}wcf.acp.bbcode.attribute.attributeHtml{/lang}</label>
		</div>
		<div class="formField__input">
			<input type="text" class="long" maxlength="255" data-property="attributeHtml">
		</div>
	</div>

	<div class="formField">
		<div class="formField__label">
			<label>{lang}wcf.acp.bbcode.attribute.validationPattern{/lang}</label>
		</div>
		<div class="formField__input">
			<input type="text" class="long" maxlength="255" data-property="validationPattern">
		</div>
	</div>

	<div class="formField formField--inlineLabel">
		<div class="formField__input">
			<label class="formField__inlineLabel">
				<input type="checkbox" value="1" data-property="required">
				<span class="formField__inlineLabelText">{lang}wcf.acp.bbcode.attribute.required{/lang}</span>
			</label>
		</div>
	</div>

	<div class="formField formField--inlineLabel">
		<div class="formField__input">
			<label class="formField__inlineLabel">
				<input type="checkbox" value="1" data-property="useText">
				<span class="formField__inlineLabelText">{lang}wcf.acp.bbcode.attribute.useText{/lang}</span>
			</label>
		</div>
		<div class="formField__description">{lang}wcf.acp.bbcode.attribute.useText.description{/lang}</div>
	</div>

	{event name='attributeFields'}
</template>

<script data-relocate="true">
	require(["WoltLabSuite/Core/Form/Builder/Field/BBCodeAttributes"], ({ setup }) => {
		WoltLabLanguage.registerPhrase("wcf.acp.bbcode.numberedAttribute", '{jslang __literal=true}wcf.acp.bbcode.numberedAttribute{/jslang}');

		setup(document.getElementById("{unsafe:$field->getPrefixedId()|encodeJS}"));
	});
</script>
