{if !$serverAuthData|empty}
	{if $authInsufficient}
		{if $packageUpdateVersion[packageName]|isset}
			<woltlab-core-notice type="warning">{lang packageName=$packageUpdateVersion[packageName]}wcf.acp.package.update.authInsufficient{/lang}</woltlab-core-notice>
		{else}
			<woltlab-core-notice type="warning">{lang packageName=''}wcf.acp.package.update.authInsufficient{/lang}</woltlab-core-notice>
		{/if}
	{else}
		<woltlab-core-notice type="{if $responseStatusCode == 401}error{else}warning{/if}">{if $responseStatusCode >= 401 && $responseStatusCode <= 404}{lang}wcf.acp.package.update.errorCode.{$responseStatusCode}{/lang}{else}{lang}wcf.acp.package.update.errorCode{/lang}{/if}</woltlab-core-notice>
	{/if}
{/if}

<section class="section">
	<h2 class="sectionTitle">{lang}wcf.acp.package.update.server{/lang}</h2>
	
	{if $packageUpdateVersion[packageName]|isset}
		<dl>
			<dt>{lang}wcf.acp.package.name{/lang}</dt>
			<dd>{$packageUpdateVersion[packageName]} ({$packageUpdateVersion[packageVersion]})</dd>
		</dl>
	{/if}
	<dl>
		<dt>{lang}wcf.acp.package.update.server.url{/lang}</dt>
		<dd>{unsafe:$updateServer->getHighlightedURL()}</dd>
	</dl>
	
	<dl>
		<dt>{lang}wcf.acp.package.update.server.message{/lang}</dt>
		<dd>{$responseMessage}</dd>
	</dl>
</section>

<section class="section">
	<header class="sectionHeader">
		<h2 class="sectionTitle">{lang}wcf.acp.package.update.credentials{/lang}</h2>
		{if $updateServer->isWoltLabUpdateServer()}
			<p class="sectionDescription">{lang}wcf.acp.package.update.credentials.description{/lang}</p>
		{/if}
	</header>
	
	<dl>
		<dt><label for="packageUpdateServerUsername">{lang}wcf.acp.package.update.{if $updateServer->requiresLicense()}licenseNo{else}username{/if}{/lang}</label></dt>
		<dd><input type="text" id="packageUpdateServerUsername" value="{if $serverAuthData[username]|isset}{$serverAuthData[username]}{/if}" class="long"></dd>
	</dl>
	
	<dl>
		<dt><label for="packageUpdateServerPassword">{lang}wcf.acp.package.update.{if $updateServer->requiresLicense()}serialNo{else}password{/if}{/lang}</label></dt>
		<dd><input type="{if $updateServer->requiresLicense()}text{else}password{/if}" id="packageUpdateServerPassword" value="" class="long"></dd>
	</dl>
	
	{if $__wcf->session->hasPermission('admin.configuration.package.canEditServer')}
		<dl>
			<dt></dt>
			<dd><label><input type="checkbox" id="packageUpdateServerSaveCredentials" value="1"> {lang}wcf.acp.package.update.saveCredentials{/lang}</label></dd>
		</dl>
	{/if}
</section>

<div class="formSubmit">
	<button type="button" class="button buttonPrimary" data-type="submit" data-package-update-server-id="{$updateServer->packageUpdateServerID}">{lang}wcf.global.button.submit{/lang}</button>
</div>
