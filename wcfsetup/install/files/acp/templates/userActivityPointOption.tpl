{include file='header' pageTitle='wcf.acp.user.activityPoint.option'}

<script data-relocate="true">
	require(['WoltLabSuite/Core/Acp/Ui/Worker'], function (AcpUiWorker) {
		{jsphrase name='wcf.acp.worker.abort.confirmMessage'}
		
		document.getElementById('updateEvents').addEventListener('click', () => {
			new AcpUiWorker({
				dialogId: 'events',
				dialogTitle: '{jslang}wcf.acp.user.activityPoint.updateEvents{/jslang}',
				className: 'wcf\\system\\worker\\UserActivityPointUpdateEventsWorker',
			});
		});
	});
</script>

<header class="contentHeader">
	<div class="contentHeaderTitle">
		<h1 class="contentTitle">{lang}wcf.acp.user.activityPoint.option{/lang}</h1>
	</div>
	
	<nav class="contentHeaderNavigation">
		<ul>
			<li><button type="button" id="updateEvents" class="button">{icon name='arrow-rotate-right'} <span>{lang}wcf.acp.user.activityPoint.updateEvents{/lang}</span></button></li>
			
			{event name='contentHeaderNavigation'}
		</ul>
	</nav>
</header>

{unsafe:$form->getHtml()}

{include file='footer'}
