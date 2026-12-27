<?php

namespace wcf\system\endpoint\controller\core\users\profileMenuItems;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use wcf\command\user\profile\menu\item\SetUserProfileMenuItemShowOrder;
use wcf\data\user\profile\menu\item\UserProfileMenuItem;
use wcf\data\user\profile\menu\item\UserProfileMenuItemList;
use wcf\system\endpoint\IController;
use wcf\system\endpoint\PostRequest;
use wcf\system\endpoint\RequiresAcpAuthentication;
use wcf\system\showOrder\ShowOrderHandler;
use wcf\system\showOrder\ShowOrderItem;
use wcf\system\WCF;

/**
 * Saves the show order of the user profile menu items.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
#[PostRequest('/core/users/profile-menu-items/show-order')]
#[RequiresAcpAuthentication]
final class ChangeShowOrder implements IController
{
    #[\Override]
    public function __invoke(ServerRequestInterface $request, array $variables): ResponseInterface
    {
        WCF::getSession()->checkPermissions(['admin.user.canManageUserOption']);

        $menuItemList = new UserProfileMenuItemList();
        $menuItemList->sqlOrderBy = 'showOrder ASC';
        $menuItemList->readObjects();

        $items = \array_map(
            static fn(UserProfileMenuItem $menuItem) => new ShowOrderItem($menuItem->menuItemID, (string)$menuItem),
            $menuItemList->getObjects()
        );

        $sortedItems = new ShowOrderHandler($items)->getSortedItemsFromRequest($request);

        new SetUserProfileMenuItemShowOrder(
            \array_map(static fn(ShowOrderItem $item) => $item->id, $sortedItems)
        )();

        return new JsonResponse([]);
    }
}
