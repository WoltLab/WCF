<?php

namespace wcf\system\endpoint\controller\core\pages;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use wcf\command\page\SetPageBoxOrder;
use wcf\data\box\Box;
use wcf\data\box\BoxList;
use wcf\data\page\Page;
use wcf\http\Helper;
use wcf\system\endpoint\IController;
use wcf\system\endpoint\PostRequest;
use wcf\system\endpoint\RequiresAcpAuthentication;
use wcf\system\exception\IllegalLinkException;
use wcf\system\WCF;

/**
 * Sets the custom show order of the boxes on a page.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
#[PostRequest('/core/pages/{id:\d+}/box-order')]
#[RequiresAcpAuthentication]
final class SetBoxOrder implements IController
{
    #[\Override]
    public function __invoke(ServerRequestInterface $request, array $variables): ResponseInterface
    {
        WCF::getSession()->checkPermissions(['admin.content.cms.canManagePage']);

        $page = Helper::fetchObjectFromRequestParameter($variables['id'], Page::class);
        $parameters = Helper::mapApiParameters($request, SetBoxOrderParameters::class);

        $this->validatePositions($parameters->positions);

        new SetPageBoxOrder($page, $parameters->positions)();

        return new JsonResponse([]);
    }

    /**
     * @param array<string, list<int>> $positions
     */
    private function validatePositions(array $positions): void
    {
        $boxIDs = [];
        foreach ($positions as $position => $positionBoxIDs) {
            if (!\in_array($position, Box::$availablePositions, true)) {
                throw new IllegalLinkException();
            }

            $boxIDs = \array_merge($boxIDs, $positionBoxIDs);
        }

        if ($boxIDs === []) {
            return;
        }

        // The number of boxes does not match if a box is unknown or was provided
        // more than once.
        $boxList = new BoxList();
        $boxList->getConditionBuilder()->add('box.boxID IN (?)', [$boxIDs]);
        if ($boxList->countObjects() !== \count($boxIDs)) {
            throw new IllegalLinkException();
        }
    }
}

/** @internal */
final class SetBoxOrderParameters
{
    public function __construct(
        /** @var array<string, list<positive-int>> */
        public readonly array $positions,
    ) {}
}
