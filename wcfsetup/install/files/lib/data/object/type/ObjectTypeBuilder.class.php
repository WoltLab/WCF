<?php

namespace wcf\data\object\type;

use wcf\data\DatabaseObjectBuilder;

/**
 * Builder for creating and updating object types.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 *
 * @extends DatabaseObjectBuilder<ObjectType>
 */
final class ObjectTypeBuilder extends DatabaseObjectBuilder
{
    public function setDefinitionID(int $definitionID): static
    {
        $this->properties['definitionID'] = $definitionID;

        return $this;
    }

    public function setPackageID(int $packageID): static
    {
        $this->properties['packageID'] = $packageID;

        return $this;
    }

    public function setObjectType(string $objectType): static
    {
        $this->properties['objectType'] = $objectType;

        return $this;
    }

    /**
     * @param string $className class name of the processor, may be empty
     */
    public function setClassName(string $className): static
    {
        $this->properties['className'] = $className;

        return $this;
    }

    /**
     * Replaces the entire additional data.
     *
     * @param array<string, mixed> $additionalData
     */
    public function setAdditionalData(array $additionalData): static
    {
        $this->properties['additionalData'] = \serialize($additionalData);

        return $this;
    }

    #[\Override]
    protected function getRequiredProperties(): array
    {
        return ['definitionID', 'packageID', 'objectType'];
    }
}
