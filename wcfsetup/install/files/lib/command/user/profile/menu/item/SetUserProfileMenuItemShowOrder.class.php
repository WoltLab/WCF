<?php

namespace wcf\command\user\profile\menu\item;

use wcf\system\cache\builder\UserProfileMenuCacheBuilder;
use wcf\system\WCF;

/**
 * Sets the show order of the user profile menu items.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class SetUserProfileMenuItemShowOrder
{
    /**
     * @param list<int> $menuItemIDs ids of the user profile menu items in their new order
     */
    public function __construct(
        private readonly array $menuItemIDs,
    ) {}

    public function __invoke(): void
    {
        $sql = "UPDATE  wcf1_user_profile_menu_item
                SET     showOrder = ?
                WHERE   menuItemID = ?";
        $statement = WCF::getDB()->prepare($sql);

        WCF::getDB()->beginTransaction();
        foreach ($this->menuItemIDs as $position => $menuItemID) {
            $statement->execute([
                $position + 1,
                $menuItemID,
            ]);
        }
        WCF::getDB()->commitTransaction();

        UserProfileMenuCacheBuilder::getInstance()->reset();
    }
}
