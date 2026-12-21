<?php

namespace wcf\system\endpoint\controller\core\search;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use wcf\data\search\ISearchResultObject;
use wcf\http\Helper;
use wcf\system\endpoint\GetRequest;
use wcf\system\endpoint\IController;
use wcf\system\exception\UserInputException;
use wcf\system\flood\FloodControl;
use wcf\system\search\exception\SearchFailed;
use wcf\system\search\QuickSearch;
use wcf\system\search\SearchEngine;
use wcf\system\search\SearchKeywordSuggestions;
use wcf\system\search\SearchQueryHighlighter;
use wcf\system\WCF;
use wcf\util\StringUtil;

/**
 * Searches while the user types in the page header: keyword suggestions, the best
 * matches and their number. Nothing is stored.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
#[GetRequest('/core/search/quick')]
final class GetQuickSearch implements IController
{
    private const FLOOD_CONTROL = 'com.woltlab.wcf.search.quick';

    private const ALLOWED_REQUESTS_PER_60S = 60;

    private const MIN_LENGTH = 3;

    /**
     * Number of similar keywords that are checked for matches when there are none.
     */
    private const DID_YOU_MEAN_CANDIDATES = 2;

    #[\Override]
    public function __invoke(ServerRequestInterface $request, array $variables): ResponseInterface
    {
        $parameters = Helper::mapQueryParameters(
            $request->getQueryParams(),
            <<<'EOT'
                array {
                    q: non-empty-string,
                    type?: string,
                    parameters?: array<non-empty-string, string>,
                }
                EOT,
        );

        $query = StringUtil::trim($parameters['q']);
        if (\mb_strlen($query) < self::MIN_LENGTH) {
            throw new UserInputException('q', 'tooShort');
        }

        $quickSearch = new QuickSearch(
            $query,
            $this->getObjectTypeName($parameters['type'] ?? ''),
            $parameters['parameters'] ?? []
        );

        $this->checkFloodControl();

        try {
            $result = $quickSearch->execute();
            $didYouMean = $result['total']['count'] === 0 ? $this->getDidYouMean($quickSearch, $query) : null;
        } catch (SearchFailed) {
            FloodControl::getInstance()->registerContent(self::FLOOD_CONTROL);

            return new JsonResponse(['status' => 'failed']);
        }

        FloodControl::getInstance()->registerContent(self::FLOOD_CONTROL);

        return new JsonResponse(
            [
                'status' => 'ok',
                'total' => $result['total'],
                'suggestions' => new SearchKeywordSuggestions()->getCompletions($query),
                'didYouMean' => $didYouMean,
                'template' => $this->renderResults($query, $result['items']),
            ],
            200,
            [
                // The results depend on the permissions of the user.
                'cache-control' => ['private', 'max-age=60'],
            ]
        );
    }

    /**
     * Returns the object type of a scope, `null` searches everywhere.
     */
    private function getObjectTypeName(string $type): ?string
    {
        if ($type === '' || $type === 'everywhere') {
            return null;
        }

        if (SearchEngine::getInstance()->getObjectType($type) === null) {
            throw new UserInputException('type', 'invalid');
        }

        return $type;
    }

    private function checkFloodControl(): void
    {
        $requests = FloodControl::getInstance()->countContent(
            self::FLOOD_CONTROL,
            new \DateInterval('PT60S')
        );

        if ($requests['count'] >= self::ALLOWED_REQUESTS_PER_60S) {
            throw new UserInputException('q', 'flood');
        }
    }

    /**
     * Returns a similar keyword that has matches in the scope.
     *
     * @return array{keyword: string, total: array{count: int, capped: bool}}|null
     */
    private function getDidYouMean(QuickSearch $quickSearch, string $query): ?array
    {
        $keywords = new SearchKeywordSuggestions()->getClosestKeywords($query, self::DID_YOU_MEAN_CANDIDATES);
        foreach ($keywords as $keyword) {
            $total = $quickSearch->withQuery($keyword)->count();
            if ($total['count'] > 0) {
                return [
                    'keyword' => $keyword,
                    'total' => $total,
                ];
            }
        }

        return null;
    }

    /**
     * @param list<ISearchResultObject> $items
     */
    private function renderResults(string $query, array $items): string
    {
        if ($items === []) {
            return '';
        }

        return WCF::getTPL()->render('wcf', 'pageHeaderSearchResultList', [
            'objects' => $items,
            'query' => $query,
            'highlighter' => new SearchQueryHighlighter($query),
        ]);
    }
}
