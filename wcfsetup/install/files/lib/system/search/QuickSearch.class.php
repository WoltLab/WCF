<?php

namespace wcf\system\search;

use wcf\data\search\ISearchResultObject;
use wcf\system\search\exception\SearchFailed;

/**
 * Searches while the user types in the page header: the best matches of the selected
 * scope and their number.
 *
 * Unlike `SearchHandler::search()`, nothing is stored: neither the search nor the keyword.
 *
 * @author  Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 *
 * @phpstan-type Count array{count: int, capped: bool}
 */
final class QuickSearch
{
    /**
     * Counts stop at this number and are shown as “250+”.
     */
    public const COUNT_LIMIT = 250;

    /**
     * Number of matches that are returned.
     */
    public const RESULT_LIMIT = 5;

    /**
     * Number of rows that are loaded to fill `RESULT_LIMIT`, some objects may no longer exist.
     */
    private const LOAD_LIMIT = self::RESULT_LIMIT + 3;

    /**
     * Parameters that a scope must not override.
     */
    private const RESERVED_PARAMETERS = ['q', 'type', 'sortField', 'sortOrder', 'subjectOnly', 'usernames', 'userID', 'startDate', 'endDate'];

    /**
     * @var array<string, string>
     */
    private readonly array $parameters;

    /**
     * @param ?string $objectTypeName object type to search in, `null` searches everywhere
     * @param array<string, string> $parameters parameters of the search provider (e.g. a single board),
     *                                          ignored when searching everywhere
     */
    public function __construct(
        private readonly string $query,
        private readonly ?string $objectTypeName = null,
        array $parameters = [],
    ) {
        $this->parameters = $objectTypeName === null
            ? []
            : \array_diff_key($parameters, \array_flip(self::RESERVED_PARAMETERS));
    }

    /**
     * Returns the same search for a different query.
     */
    public function withQuery(string $query): self
    {
        return new self($query, $this->objectTypeName, $this->parameters);
    }

    /**
     * @return array{total: Count, items: list<ISearchResultObject>}
     * @throws SearchFailed
     */
    public function execute(): array
    {
        $result = $this->createSearchHandler()->searchWithoutSaving(self::COUNT_LIMIT + 1, self::LOAD_LIMIT);

        return [
            'total' => $this->toCount($result['count']),
            'items' => \array_slice($result['objects'], 0, self::RESULT_LIMIT),
        ];
    }

    /**
     * @return Count
     * @throws SearchFailed
     */
    public function count(): array
    {
        return $this->toCount($this->createSearchHandler()->searchWithoutSaving(self::COUNT_LIMIT + 1, 0)['count']);
    }

    private function createSearchHandler(): SearchHandler
    {
        $parameters = $this->parameters;
        $parameters['q'] = $this->query;
        $parameters['sortField'] = 'relevance';
        $parameters['sortOrder'] = 'DESC';
        if ($this->objectTypeName !== null) {
            $parameters['type'] = $this->objectTypeName;
        }

        return new SearchHandler($parameters);
    }

    /**
     * @return Count
     */
    private function toCount(int $count): array
    {
        return [
            'count' => \min($count, self::COUNT_LIMIT),
            'capped' => $count > self::COUNT_LIMIT,
        ];
    }
}
