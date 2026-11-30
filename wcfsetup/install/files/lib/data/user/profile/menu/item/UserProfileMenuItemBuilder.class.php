<?php

namespace wcf\data\user\profile\menu\item;

use wcf\data\DatabaseObjectBuilder;

/**
 * Builder for creating and updating user profile menu items.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 *
 * @extends DatabaseObjectBuilder<UserProfileMenuItem>
 */
final class UserProfileMenuItemBuilder extends DatabaseObjectBuilder
{
    public function setPackageID(int $packageID): static
    {
        $this->properties['packageID'] = $packageID;

        return $this;
    }

    public function setMenuItem(string $menuItem): static
    {
        $this->properties['menuItem'] = $menuItem;

        return $this;
    }

    public function setShowOrder(int $showOrder): static
    {
        $this->properties['showOrder'] = $showOrder;

        return $this;
    }

    /**
     * @param string $permissions comma separated list of user group permissions
     */
    public function setPermissions(string $permissions): static
    {
        $this->properties['permissions'] = $permissions;

        return $this;
    }

    /**
     * @param string $options comma separated list of options
     */
    public function setOptions(string $options): static
    {
        $this->properties['options'] = $options;

        return $this;
    }

    /**
     * @param string $className name of a class implementing `IUserProfileMenuContent`
     */
    public function setClassName(string $className): static
    {
        $this->properties['className'] = $className;

        return $this;
    }

    #[\Override]
    protected function getRequiredProperties(): array
    {
        return ['packageID', 'menuItem', 'className'];
    }
}
