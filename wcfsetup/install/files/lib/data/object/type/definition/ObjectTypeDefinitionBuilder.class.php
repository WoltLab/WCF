<?php

namespace wcf\data\object\type\definition;

use wcf\data\DatabaseObjectBuilder;

/**
 * Builder for creating and updating object type definitions.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 *
 * @extends DatabaseObjectBuilder<ObjectTypeDefinition>
 */
final class ObjectTypeDefinitionBuilder extends DatabaseObjectBuilder
{
    public function setPackageID(int $packageID): static
    {
        $this->properties['packageID'] = $packageID;

        return $this;
    }

    public function setDefinitionName(string $definitionName): static
    {
        $this->properties['definitionName'] = $definitionName;

        return $this;
    }

    /**
     * @param string $interfaceName interface that must be implemented by the processors, may be empty
     */
    public function setInterfaceName(string $interfaceName): static
    {
        $this->properties['interfaceName'] = $interfaceName;

        return $this;
    }

    /**
     * @deprecated 6.3 No longer in use.
     */
    public function setCategoryName(string $categoryName): static
    {
        $this->properties['categoryName'] = $categoryName;

        return $this;
    }

    #[\Override]
    protected function getRequiredProperties(): array
    {
        return ['packageID', 'definitionName'];
    }
}
