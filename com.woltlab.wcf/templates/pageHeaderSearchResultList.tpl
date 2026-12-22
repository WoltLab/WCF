{foreach from=$objects item=message}
	<a href="{$message->getLink($query)}" class="pageHeaderSearchPanel__option" role="option" tabindex="-1">
		{icon name='file-lines'}
		<span class="pageHeaderSearchPanel__result">
			<span class="pageHeaderSearchPanel__label">{unsafe:$highlighter->highlight($message->getSubject())}</span>
			<span class="pageHeaderSearchPanel__meta">
				<span>{lang}wcf.search.object.{$message->getObjectTypeName()}{/lang}</span>
				{if $message->getContainerTitle()}
					<span class="separatorLeft">{$message->getContainerTitle()}</span>
				{/if}
				{if $message->getTime()}
					<span class="separatorLeft">{time time=$message->getTime()}</span>
				{/if}
			</span>
		</span>
	</a>
{/foreach}
