<?php

namespace wcf\system\user\group\permission;

use wcf\data\option\Option;
use wcf\system\option\user\group\IUserGroupOptionType;
use wcf\system\option\user\group\UserGroupOptionHandler;

/**
 * Provides the tree of user group options that are visible to the active user
 * without rendering the form elements of the options.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class UserPermissionOptionHandler extends UserGroupOptionHandler
{
    #[\Override]
    protected function getFormElement(string $type, Option $option)
    {
        return '';
    }

    #[\Override]
    public function getTypeObject(string $type): IUserGroupOptionType
    {
        $typeObject = parent::getTypeObject($type);
        \assert($typeObject instanceof IUserGroupOptionType);

        return $typeObject;
    }
}
