{if MODULE_ARTICLE && SEARCH_ENABLE_ARTICLES && $__wcf->getActivePage() != null && ($__wcf->getActivePage()->identifier == 'com.woltlab.wcf.ArticleList' || $__wcf->getActivePage()->identifier == 'com.woltlab.wcf.CategoryArticleList' || $__wcf->getActivePage()->identifier == 'com.woltlab.wcf.Article')}
	{assign var='__searchObjectTypeName' value='com.woltlab.wcf.article'}

	{capture assign='__searchTypesScoped'}
		{if $category|isset}<li><button type="button" class="pageHeaderSearchScope" data-extended-link="{link controller='Search'}type=com.woltlab.wcf.article&extended=1{/link}" data-object-type="com.woltlab.wcf.article" data-parameters='{ "articleCategoryID": {$category->categoryID} }'>{$category->getTitle()}</button></li>{/if}
	{/capture}
	{assign var='__searchAreaInitialized' value=true}
{/if}

{event name='settings'}

<div id="pageHeaderSearch" class="pageHeaderSearch">
	<form method="post" action="{link controller='Search'}{/link}" role="search">
		<div id="pageHeaderSearchInputContainer" class="pageHeaderSearchInputContainer">
			{icon name='magnifying-glass'}

			<input type="search" name="q" id="pageHeaderSearchInput" class="pageHeaderSearchInput" placeholder="{lang}wcf.global.search.enterSearchTerm{/lang}" aria-label="{lang}wcf.global.search.enterSearchTerm{/lang}" autocomplete="off" value="{if $query|isset}{$query}{/if}" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="pageHeaderSearchListbox">

			<button type="submit" class="pageHeaderSearchSubmit" title="{lang}wcf.global.search{/lang}" aria-label="{lang}wcf.global.search{/lang}">
				{icon name='arrow-right'}
			</button>

			{if !$__searchStaticOptions|empty}{unsafe:$__searchStaticOptions}{/if}
		</div>
	</form>

	<div id="pageHeaderSearchPanel" class="pageHeaderSearchPanel">
		<div class="pageHeaderSearchScopes">
			{* Apps add scoped entries through `$__searchTypesScoped`, still as `<a>` for the classic header, the JS turns them into buttons. *}
			<ul class="pageHeaderSearchScopeList" aria-label="{lang}wcf.search.quick.scopes{/lang}">
				<li><button type="button" class="pageHeaderSearchScope" data-extended-link="{link controller='Search'}extended=1{/link}" data-object-type="everywhere">{lang}wcf.search.type.everywhere{/lang}</button></li>

				{if !$__searchTypesScoped|empty}{unsafe:$__searchTypesScoped}{/if}

				{foreach from=$__wcf->getSearchEngine()->getAvailableObjectTypes() key=_searchObjectTypeName item=_searchObjectType}
					{if $_searchObjectType->isAccessible()}
						<li><button type="button" class="pageHeaderSearchScope" data-extended-link="{link controller='Search' type=$_searchObjectTypeName extended=1}{/link}" data-object-type="{$_searchObjectTypeName}">{lang}wcf.search.type.{$_searchObjectTypeName}{/lang}</button></li>
					{/if}
				{/foreach}
			</ul>

			<a class="pageHeaderSearchExtendedLink" href="{link controller='Search'}extended=1{/link}">
				{icon name='sliders'}
				<span>{lang}wcf.search.extended{/lang}</span>
			</a>
		</div>

		{* Everything below the scopes scrolls, the scopes stay in place. *}
		<div class="pageHeaderSearchPanel__content">
			{if $__wcf->user->userID}
				<section class="pageHeaderSearchSection pageHeaderSearchRecent" hidden>
					<h3 class="pageHeaderSearchSection__title">
						<span>{lang}wcf.search.quick.recent{/lang}</span>
						<button type="button" class="pageHeaderSearchSection__action pageHeaderSearchRecent__clear">{lang}wcf.search.quick.recent.clear{/lang}</button>
					</h3>
				</section>
			{/if}
		
			{* Recent searches, suggestions and results are the options of this list. *}
			<div id="pageHeaderSearchListbox" class="pageHeaderSearchListbox" role="listbox" aria-label="{lang}wcf.global.search{/lang}"></div>
		
			<div class="pageHeaderSearchStatus visuallyHidden" role="status" aria-live="polite"></div>

			{* The search tips are always the last block of the panel. *}
			<section class="pageHeaderSearchSection pageHeaderSearchTips">
				<h3 class="pageHeaderSearchSection__title">{lang}wcf.search.quick.tips{/lang}</h3>
				<div class="pageHeaderSearchTips__list">
					<div class="pageHeaderSearchTip">
						<kbd class="pageHeaderSearchTip__example">{lang}wcf.search.quick.tips.allWords.example{/lang}</kbd>
						<span class="pageHeaderSearchTip__description">{lang}wcf.search.quick.tips.allWords{/lang}</span>
					</div>
					<div class="pageHeaderSearchTip">
						<kbd class="pageHeaderSearchTip__example">{lang}wcf.search.quick.tips.excluded.example{/lang}</kbd>
						<span class="pageHeaderSearchTip__description">{lang}wcf.search.quick.tips.excluded{/lang}</span>
					</div>
					<div class="pageHeaderSearchTip">
						<kbd class="pageHeaderSearchTip__example">{lang}wcf.search.quick.tips.phrase.example{/lang}</kbd>
						<span class="pageHeaderSearchTip__description">{lang}wcf.search.quick.tips.phrase{/lang}</span>
					</div>
					<div class="pageHeaderSearchTip">
						<kbd class="pageHeaderSearchTip__example">{lang}wcf.search.quick.tips.prefix.example{/lang}</kbd>
						<span class="pageHeaderSearchTip__description">{lang}wcf.search.quick.tips.prefix{/lang}</span>
					</div>
				</div>
			</section>
		</div>
	</div>
</div>

{if (!OFFLINE || $__wcf->session->getPermission('admin.general.canViewPageDuringOfflineMode')) && (!FORCE_LOGIN || !$__wcf->user->isGuest())}
	<script data-relocate="true">
		require(['WoltLabSuite/Core/Component/PageHeaderSearch/Panel'], ({ setup }) => {
			WoltLabLanguage.registerPhrase("wcf.search.quick.recent.remove", '{jslang __literal=true}wcf.search.quick.recent.remove{/jslang}');
			WoltLabLanguage.registerPhrase("wcf.search.quick.suggestion.fill", '{jslang __literal=true}wcf.search.quick.suggestion.fill{/jslang}');
			WoltLabLanguage.registerPhrase("wcf.search.quick.showAll", '{jslang __literal=true}wcf.search.quick.showAll{/jslang}');
			WoltLabLanguage.registerPhrase("wcf.search.quick.status", '{jslang __literal=true}wcf.search.quick.status{/jslang}');
			WoltLabLanguage.registerPhrase("wcf.search.quick.noResults", '{jslang __literal=true}wcf.search.quick.noResults{/jslang}');
			{jsphrase name='wcf.search.quick.suggestions'}
			{jsphrase name='wcf.search.quick.results'}
			{jsphrase name='wcf.search.quick.noResults.description'}
			{jsphrase name='wcf.search.quick.error'}
			{jsphrase name='wcf.search.quick.flood'}

			setup('{if !$__searchObjectTypeName|empty}{unsafe:$__searchObjectTypeName|encodeJS}{elseif !$searchPreselectObjectType|empty}{$searchPreselectObjectType}{else}everywhere{/if}');
		});
	</script>
{/if}
