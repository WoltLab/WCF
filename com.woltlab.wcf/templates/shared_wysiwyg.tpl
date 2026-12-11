{if !$wysiwygSelector|isset}{assign var=wysiwygSelector value='text'}{/if}

{event name='wysiwyg'}

<script data-relocate="true">
	{include file='shared_mediaJavaScript'}
</script>

<script data-eager="true">
{
	let stylesheet = document.getElementById("ckeditor5-stylesheet");
	if (stylesheet === null) {
		stylesheet = document.createElement("link");
		stylesheet.rel = "stylesheet";
		stylesheet.type = "text/css";
		stylesheet.href = "{$__wcf->getPath()}style/ckeditor5.css?t={LAST_UPDATE_TIME}";
		stylesheet.id = "ckeditor5-stylesheet";

		document.querySelector('link[rel="stylesheet"]').before(stylesheet);
	}

	// Immediately remove the script from the DOM. This prevents any selectors
	// from breaking that target the immediate sibling of the editor element.
	// Furthermore, removing it makes no difference in terms of the functionality.
	document.currentScript.remove();
}
</script>
<script data-relocate="true">
	require([
		"WoltLabSuite/Core/Component/Ckeditor",
		"WoltLabSuite/Core/prism-meta",
		{unsafe:$__wcf->getBBCodeHandler()->getEditorLocalization()}
	], (
		{ setupCkeditor },
		PrismMeta
	) => {
		{jsphrase name='wcf.ckeditor.code.fileName'}
		{jsphrase name='wcf.ckeditor.code.lineNumber'}
		{jsphrase name='wcf.ckeditor.marker.error'}
		{jsphrase name='wcf.ckeditor.marker.info'}
		{jsphrase name='wcf.ckeditor.marker.success'}
		{jsphrase name='wcf.ckeditor.marker.warning'}
		{jsphrase name='wcf.ckeditor.quote'}
		{jsphrase name='wcf.ckeditor.quote.author'}
		{jsphrase name='wcf.ckeditor.quoteFrom'}
		{jsphrase name='wcf.ckeditor.quote.remove'}
		{jsphrase name='wcf.editor.button.group.format'}
		{jsphrase name='wcf.editor.button.group.list'}
		{jsphrase name='wcf.editor.button.spoiler'}
		{jsphrase name='wcf.editor.restoreDraft'}
		{jsphrase name='wcf.editor.restoreDraft.preview'}
		{jsphrase name='wcf.editor.restoreDraft.restoreOrDiscard'}
		{jsphrase name='wcf.media.edit'}
		{if MODULE_POLL && $__wcf->session->getPermission('user.poll.canCreatePoll')}
			{jsphrase name='wcf.poll.manager'}
			{jsphrase name='wcf.poll.manager.selection.none'}
		{/if}

		{if $__wcf->language->languageCode !== 'en'}
		window.CKEDITOR_TRANSLATIONS['{unsafe:$__wcf->getBBCodeHandler()->getEditorLocalization(true)|strtolower|encodeJS}'].dictionary["Single line code"] = '{jslang}wcf.editor.button.code{/jslang}';
		{/if}

		const element = document.getElementById('{unsafe:$wysiwygSelector|encodeJS}');
		if (element === null) {
			throw new Error("Unable to find the source element '{unsafe:$wysiwygSelector|encodeJS}' for the editor.")
		}

		let enableAttachments = element.dataset.disableAttachments !== "true";
		{if !$attachmentHandler|empty && !$attachmentHandler->canUpload()}
		enableAttachments = false;
		{/if}

		const features = {
			alignment: true,
			attachment: enableAttachments,
			autosave: element.dataset.autosave || "",
			code: true,
			codeBlock: {if $__wcf->getBBCodeHandler()->isAvailableBBCode('code')}true{else}false{/if},
			fontColor: {if $__wcf->getBBCodeHandler()->isAvailableBBCode('color')}true{else}false{/if},
			fontFamily: {if $__wcf->getBBCodeHandler()->isAvailableBBCode('font')}true{else}false{/if},
			fontSize: {if $__wcf->getBBCodeHandler()->isAvailableBBCode('size')}true{else}false{/if},
			heading: {if $__wcf->getBBCodeHandler()->isAvailableBBCode('heading')}true{else}false{/if},
			html: {if $__wcf->getBBCodeHandler()->isAvailableBBCode('html')}true{else}false{/if},
			image: {if $__wcf->getBBCodeHandler()->isAvailableBBCode('img')}true{else}false{/if},
			link: {if $__wcf->getBBCodeHandler()->isAvailableBBCode('url')}true{else}false{/if},
			list: true,
			mark: {if $__wcf->getBBCodeHandler()->isAvailableBBCode('mark')}true{else}false{/if},
			media: {if $__wcf->session->getPermission('admin.content.cms.canUseMedia')}true{else}false{/if},
			mediaEdit: '{if $__wcf->session->getPermission('admin.content.cms.canUseMedia') && $__wcf->session->getPermission('admin.content.cms.canManageMedia')}{link controller='MediaEdit' forceFrontend=true encode=false}id=%s{/link}{/if}',
			mention: {if $__wcf->session->hasPermission('user.message.canMention')}element.dataset.supportMention === "true"{else}false{/if},
			poll: {if MODULE_POLL && $__wcf->session->getPermission('user.poll.canCreatePoll') && $__wcf->getBBCodeHandler()->isAvailableBBCode('poll')}true{else}false{/if},
			quoteBlock: true,
			strikethrough: true,
			submitOnEnter: false,
			subscript: true,
			superscript: true,
			spoiler: {if $__wcf->getBBCodeHandler()->isAvailableBBCode('spoiler')}true{else}false{/if},
			table: {if $__wcf->getBBCodeHandler()->isAvailableBBCode('table')}true{else}false{/if},
			underline: true,
			undo: true,
		};

		const bbcodes = [
			{foreach from=$__wcf->getBBCodeHandler()->getButtonBBCodes(true) item=__bbcode}
				{
					icon: '{unsafe:$__bbcode->getIcon()|encodeJS}',
					name: '{unsafe:$__bbcode->bbcodeTag|encodeJS}',
					label: '{unsafe:$__bbcode->getButtonLabel()|encodeJS}',
				},
			{/foreach}
		];
		if (features.media) {
			bbcodes.push({
				icon: "file-circle-plus;false",
				name: "media",
				label: '{jslang}wcf.editor.button.media{/jslang}',
			});
		}
		if (features.poll) {
			bbcodes.push({
				icon: "chart-bar;false",
				name: "poll",
				label: '{jslang}wcf.editor.button.poll{/jslang}',
			});
		}
		const smileys = [
			{foreach from=$__wcf->getSmileyCache()->getEmojis() key=__code item=__smiley}
			{
				code: '{unsafe:$__code|encodeJS}',
				html: '{unsafe:$__smiley->getHtml()|encodeJS}',
			},
			{/foreach}
		];

		const codeBlockLanguages = [
			{ language: "", label: '{jslang}wcf.editor.code.highlighter.detect{/jslang}' },
			{ language: "plain", label: '{jslang}wcf.editor.code.highlighter.plain{/jslang}' },
			{foreach from=$__wcf->getBBCodeHandler()->getCodeBlockLanguages() item=__codeBlockLanguage}
				{ language: '{unsafe:$__codeBlockLanguage|encodeJS}', label: PrismMeta.default['{unsafe:$__codeBlockLanguage|encodeJS}'].title },
			{/foreach}
		];

		void setupCkeditor(element, features, bbcodes, smileys, codeBlockLanguages, '{unsafe:$__wcf->getBBCodeHandler()->getCkeditorLicenseKey()|encodeJS}');
	});
</script>
