{include file='header' pageTitle='wcf.acp.user.bulkProcessing'}

<header class="contentHeader">
	<div class="contentHeaderTitle">
		<h1 class="contentTitle">{lang}wcf.acp.user.bulkProcessing{/lang}</h1>
	</div>
</header>

{if $exportLink === ''}
	<woltlab-core-notice type="warning">{lang}wcf.acp.user.bulkProcessing.confirmation.warning{/lang}</woltlab-core-notice>
{/if}

<section class="section">
	<h2 class="sectionTitle">{lang}wcf.acp.user.bulkProcessing.action{/lang}</h2>

	<p>{$actionTitle}</p>
</section>

<section class="section">
	<h2 class="sectionTitle">{lang}wcf.acp.user.bulkProcessing.conditions{/lang}</h2>

	<ul class="nativeList">
		{foreach from=$conditions item=condition}
			<li>{unsafe:$condition}</li>
		{/foreach}
	</ul>
</section>

<section class="section">
	<h2 class="sectionTitle">{lang}wcf.acp.user.bulkProcessing.affectedUsers{/lang}</h2>

	<p>{#$affectedObjectCount}</p>
</section>

<div class="formSubmit">
	{if $exportLink !== ''}
		<a href="{$exportLink}" class="button buttonPrimary">{lang}wcf.acp.user.bulkProcessing.button.export{/lang}</a>
	{elseif $canRunInWorker}
		<button type="button" class="button buttonPrimary" id="userBulkProcessingExecute">{lang}wcf.acp.user.bulkProcessing.button.execute{/lang}</button>
	{else}
		<form method="post" action="{link controller='UserBulkProcessing' bulkProcessingID=$bulkProcessingID}{/link}">
			<button type="submit" class="button buttonPrimary">{lang}wcf.acp.user.bulkProcessing.button.execute{/lang}</button>
			{csrfToken}
		</form>
	{/if}

	<a href="{link controller='UserBulkProcessing'}{/link}" class="button">{lang}wcf.global.button.cancel{/lang}</a>
</div>

{if $canRunInWorker}
	<script data-relocate="true">
		{jsphrase name='wcf.acp.worker.abort.confirmMessage'}
		require(["WoltLabSuite/Core/Acp/Ui/Worker"], (AcpUiWorker) => {
			document.getElementById("userBulkProcessingExecute").addEventListener("click", () => {
				new AcpUiWorker({
					dialogId: "bulkProcessing",
					dialogTitle: "{unsafe:$actionTitle|encodeJS}",
					className: "wcf\\system\\worker\\BulkProcessingWorker",
					parameters: {
						bulkProcessingID: "{unsafe:$bulkProcessingID|encodeJS}",
					},
				});
			});
		});
	</script>
{/if}

{include file='footer'}
