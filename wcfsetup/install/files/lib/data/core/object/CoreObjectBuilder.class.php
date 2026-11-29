<?php

namespace wcf\data\core\object;

use wcf\data\DatabaseObjectBuilder;

/**
 * Builder for creating and updating core objects.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 *
 * @extends DatabaseObjectBuilder<CoreObject>
 */
final class CoreObjectBuilder extends DatabaseObjectBuilder
{
    public function setPackageID(int $packageID): static
    {
        $this->properties['packageID'] = $packageID;

        return $this;
    }

    public function setObjectName(string $objectName): static
    {
        $this->properties['objectName'] = $objectName;

        return $this;
    }

    #[\Override]
    protected function getRequiredProperties(): array
    {
        return ['packageID', 'objectName'];
    }
}
