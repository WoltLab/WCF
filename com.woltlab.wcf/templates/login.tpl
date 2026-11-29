{if $__userAuthConfig->canRegister}
	{capture assign='contentDescription'}{lang}wcf.user.login.noAccount{/lang}{/capture}
{/if}

{include file='authFlowHeader'}

{if $forceLoginRedirect}
	<woltlab-core-notice type="info">{lang}wcf.user.login.forceLogin{/lang}</woltlab-core-notice>
{/if}

<woltlab-core-notice type="error" hidden>{lang}wcf.user.login.error.cookieRequired{/lang}</woltlab-core-notice>
<script>
	if (!navigator.cookieEnabled) {
		document.currentScript.previousElementSibling.hidden = false;
	}
</script>

{unsafe:$form->getHtml()}

{include file='authFlowFooter'}
