<?php

namespace wcf\acp\page;

use wcf\data\user\User;
use wcf\http\Helper;
use wcf\page\AbstractPage;
use wcf\system\exception\PermissionDeniedException;
use wcf\system\user\group\permission\UserPermissionListView;
use wcf\system\WCF;

/**
 * Shows the effective permissions of a user and the user groups these
 * permissions originate from.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class UserPermissionListPage extends AbstractPage
{
    /**
     * @inheritDoc
     */
    public $activeMenuItem = 'wcf.acp.menu.link.user.list';

    /**
     * @inheritDoc
     */
    public $neededPermissions = ['admin.user.canEditUser'];

    public User $user;

    public UserPermissionListView $permissionListView;

    #[\Override]
    public function readParameters()
    {
        parent::readParameters();

        $this->user = Helper::fetchObjectFromQueryParameter(User::class);
        if (!$this->user->canEdit()) {
            throw new PermissionDeniedException();
        }
    }

    #[\Override]
    public function readData()
    {
        parent::readData();

        $this->permissionListView = new UserPermissionListView($this->user);
    }

    #[\Override]
    public function assignVariables()
    {
        parent::assignVariables();

        WCF::getTPL()->assign([
            'optionTree' => $this->permissionListView->getOptionTree(),
            'permissionListView' => $this->permissionListView,
            'user' => $this->user,
        ]);
    }
}
