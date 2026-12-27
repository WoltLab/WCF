<?php

namespace wcf\system\endpoint\controller\core\users\profileMenuItems;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use wcf\data\user\profile\menu\item\UserProfileMenuItem;
use wcf\data\user\profile\menu\item\UserProfileMenuItemList;
use wcf\system\endpoint\GetRequest;
use wcf\system\endpoint\IController;
use wcf\system\endpoint\RequiresAcpAuthentication;
use wcf\system\showOrder\ShowOrderHandler;
use wcf\system\showOrder\ShowOrderItem;
use wcf\system\WCF;

/**
 * Retrieves the show order of the user profile menu items.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
#[GetRequest('/core/users/profile-menu-items/show-order')]
#[RequiresAcpAuthentication]
final class GetShowOrder implements IController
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

        return new ShowOrderHandler($items)->toJsonResponse();
    }
}
