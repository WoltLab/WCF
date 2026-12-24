<?php

namespace wcf\system\endpoint\controller\core\pages;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use wcf\data\page\Page;
use wcf\data\page\PageList;
use wcf\http\Helper;
use wcf\system\endpoint\GetRequest;
use wcf\system\endpoint\IController;
use wcf\system\exception\PermissionDeniedException;
use wcf\system\WCF;

/**
 * Searches for pages by their internal name.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
#[GetRequest('/core/pages/search')]
final class SearchPages implements IController
{
    private const MAX_RESULTS = 5;

    #[\Override]
    public function __invoke(ServerRequestInterface $request, array $variables): ResponseInterface
    {
        if (WCF::getUser()->isGuest()) {
            throw new PermissionDeniedException();
        }

        $parameters = Helper::mapApiParameters($request, SearchPagesParameters::class);

        return new JsonResponse(\array_map(
            static fn(Page $page) => [
                'displayLink' => $page->getDisplayLink(),
                'name' => $page->name,
                'pageID' => $page->pageID,
            ],
            $this->getPages($parameters->query)
        ));
    }

    /**
     * @return list<Page>
     */
    private function getPages(string $query): array
    {
        $pageList = new PageList();
        $pageList->getConditionBuilder()->add(
            'page.name LIKE ?',
            ['%' . WCF::getDB()->escapeLikeValue($query) . '%']
        );
        $pageList->getConditionBuilder()->add('page.requireObjectID = ?', [0]);
        $pageList->sqlOrderBy = 'page.name';
        $pageList->sqlLimit = self::MAX_RESULTS;
        $pageList->readObjects();

        return \array_values($pageList->getObjects());
    }
}

/** @internal */
final class SearchPagesParameters
{
    public function __construct(
        /** @var non-empty-string */
        public readonly string $query,
    ) {}
}
