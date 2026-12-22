<?php

namespace wcf\system\search;

use wcf\data\search\ISearchResultObject;
use wcf\data\search\Search;
use wcf\page\SearchResultPage;
use wcf\system\exception\ImplementationException;
use wcf\system\exception\SystemException;
use wcf\system\listView\AbstractListView;
use wcf\system\listView\user\SearchResultListView;

/**
 * Provides the results of a full-text search.
 *
 * @author  Marcel Werk
 * @copyright   2001-2021 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 5.5
 *
 * @phpstan-import-type SearchData from Search
 */
final class SearchResultHandler
{
    private readonly Search $search;

    /**
     * @var SearchData
     */
    private array $searchData;

    /**
     * @var list<ISearchResultObject>
     */
    private array $messages = [];

    private int $startIndex = 0;

    private int $limit = 0;

    private int $endIndex = 0;

    public function __construct(Search $search, int $startIndex = 0, int $limit = \SEARCH_RESULTS_PER_PAGE)
    {
        $this->search = $search;
        $this->startIndex = $startIndex;
        $this->limit = $limit;
        $this->searchData = $this->search->getSearchData();
    }

    public function countSearchResults(): int
    {
        return \count($this->searchData['results']);
    }

    public function loadSearchResults(): void
    {
        if ($this->startIndex >= $this->countSearchResults()) {
            $this->startIndex = $this->countSearchResults() - 1;
        }
        $this->endIndex = $this->startIndex + $this->limit;
        if ($this->endIndex > $this->countSearchResults()) {
            $this->endIndex = $this->countSearchResults();
        }

        $this->messages = self::loadResultObjects(
            \array_slice($this->searchData['results'], $this->startIndex, $this->endIndex - $this->startIndex),
            $this->searchData['additionalData']
        );
    }

    /**
     * @return list<ISearchResultObject>
     */
    public function getSearchResults(): array
    {
        return $this->messages;
    }

    /**
     * Loads the objects of search results, in the order of the results. Objects that no
     * longer exist are skipped.
     *
     * @param list<array{objectID: int, objectType: string}> $results
     * @param mixed[] $additionalData additional data of the search providers, by object type
     * @return list<ISearchResultObject>
     * @since 6.3
     */
    public static function loadResultObjects(array $results, array $additionalData): array
    {
        $types = [];
        foreach ($results as $result) {
            $types[$result['objectType']][] = $result['objectID'];
        }

        foreach ($types as $type => $objectIDs) {
            $objectType = SearchEngine::getInstance()->getObjectType($type);
            $objectType->cacheObjects($objectIDs, ($additionalData[$type] ?? null));
        }

        $messages = [];
        foreach ($results as $result) {
            $objectType = SearchEngine::getInstance()->getObjectType($result['objectType']);
            $message = $objectType->getObject($result['objectID']);
            if ($message !== null) {
                // @phpstan-ignore instanceof.alwaysTrue
                if (!($message instanceof ISearchResultObject)) {
                    throw new ImplementationException(\get_class($message), ISearchResultObject::class);
                }

                $messages[] = $message;
            }
        }

        return $messages;
    }

    public function getQuery(): string
    {
        return $this->searchData['query'];
    }

    /**
     * @return array{templateName: string, application: string}
     */
    public function getTemplateName(): array
    {
        if (\count($this->searchData['objectTypeNames']) === 1) {
            $objectType = SearchEngine::getInstance()->getObjectType($this->searchData['objectTypeNames'][0]);
            if ($objectType instanceof ISearchProvider) {
                if (($templateName = $objectType->getResultListTemplateName()) !== '') {
                    return [
                        'templateName' => $templateName,
                        'application' => $objectType->getApplication(),
                    ];
                }
            }
        }

        return $this->getLegacyTemplateName();
    }

    /**
     * Returns the list view that renders the search results.
     *
     * @return AbstractListView<*, *>
     * @since 6.3
     */
    public function getResultListView(): AbstractListView
    {
        if (\count($this->searchData['objectTypeNames']) === 1) {
            $objectType = SearchEngine::getInstance()->getObjectType($this->searchData['objectTypeNames'][0]);
            if ($objectType instanceof ISearchProvider) {
                $listView = $objectType->getResultListView($this->search);
                if ($listView !== null) {
                    return $listView;
                }
            }
        }

        return new SearchResultListView($this->search->searchID);
    }

    /**
     * @return array<string, string|null>
     */
    public function getCustomIcons(): array
    {
        $customIcons = [];
        foreach (SearchEngine::getInstance()->getAvailableObjectTypes() as $name => $type) {
            if ($type instanceof ISearchProvider) {
                $customIcons[$name] = $type->getCustomIconName();
            }
        }

        return $customIcons;
    }

    /**
     * Will be removed with 6.0 once all search providers have switched to ISearchProvider.
     *
     * @return array{templateName: string, application: string}
     * @deprecated 5.5
     */
    private function getLegacyTemplateName(): array
    {
        $page = new SearchResultPage();
        $page->assignVariables();

        return [
            'templateName' => $page->resultListTemplateName,
            'application' => $page->resultListApplication,
        ];
    }
}
