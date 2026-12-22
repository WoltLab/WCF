{foreach from=$objects item=message}
	<a href="{$message->getLink($query)}" class="pageHeaderSearchOption pageHeaderSearchResult" role="option" tabindex="-1">
		{icon name='file-lines'}
		<span class="pageHeaderSearchResult__body">
			<span class="pageHeaderSearchResult__title">{unsafe:$highlighter->highlight($message->getSubject())}</span>
			<span class="pageHeaderSearchResult__meta">
				<strong class="pageHeaderSearchResult__type">{lang}wcf.search.object.{$message->getObjectTypeName()}{/lang}</strong>
				{if $message->getContainerTitle()}
					<span class="pageHeaderSearchResult__separator" aria-hidden="true">·</span>
					<span>{$message->getContainerTitle()}</span>
				{/if}
				{if $message->getTime()}
					<span class="pageHeaderSearchResult__separator" aria-hidden="true">·</span>
					{time time=$message->getTime()}
				{/if}
			</span>
		</span>
	</a>
{/foreach}
