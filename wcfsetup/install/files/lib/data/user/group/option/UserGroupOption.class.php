<?php

namespace wcf\data\user\group\option;

use wcf\data\option\Option;
use wcf\system\option\user\group\IUserGroupOptionType;
use wcf\system\WCF;

/**
 * Represents a user group option.
 *
 * @author  Alexander Ebert
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @property-read   string  $defaultValue   default value of the user option
 * @property-read   0|1     $usersOnly      is `1` if the option only applies to user groups for registered users, otherwise `0`
 */
class UserGroupOption extends Option
{
    /**
     * @inheritDoc
     */
    protected static $databaseTableName = 'user_group_option';

    /**
     * @since 6.1
     */
    public function addAdditionalData(string $key, mixed $value): void
    {
        $this->data['additionalData'][$key] = $value;
    }

    /**
     * Returns true if the active user may not assign the given value to this
     * option, because it exceeds their own permission.
     *
     * Members of the owner group may assign any value, administrators may
     * assign any value unless the option is protected by the enterprise mode.
     *
     * @since 6.3
     */
    public function exceedsOwnPermission(IUserGroupOptionType $optionType, mixed $value): bool
    {
        if (WCF::getUser()->hasOwnerAccess()) {
            return false;
        }

        if (
            WCF::getUser()->hasAdministrativeAccess()
            && (\ENABLE_ENTERPRISE_MODE === 0 || !\in_array($this->optionName, self::ENTERPRISE_BLACKLIST, true))
        ) {
            return false;
        }

        return $optionType->compare($value, WCF::getSession()->getPermission($this->optionName)) === 1;
    }

    /**
     * List of permission names that may not be altered when the enterprise mode is active.
     * @var string[]
     */
    const ENTERPRISE_BLACKLIST = [
        // Configuration
        'admin.configuration.package.canUpdatePackage',
        'admin.configuration.package.canEditServer',

        // User
        'admin.user.canMailUser',

        // Management
        'admin.management.canImportData',
        'admin.management.canManageCronjob',
        'admin.management.canRebuildData',
    ];
}
