<?php

namespace wcf\data\package\update;

use wcf\data\DatabaseObjectBuilder;
use wcf\data\package\update\server\PackageUpdateServer;

/**
 * Builder for creating, updating and deleting package updates.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 *
 * @extends DatabaseObjectBuilder<PackageUpdate>
 */
final class PackageUpdateBuilder extends DatabaseObjectBuilder
{
    public function setPackageUpdateServer(PackageUpdateServer $packageUpdateServer): static
    {
        $this->properties['packageUpdateServerID'] = $packageUpdateServer->packageUpdateServerID;

        return $this;
    }

    /**
     * @param string $package identifier of the package
     */
    public function setPackage(string $package): static
    {
        $this->properties['package'] = $package;

        return $this;
    }

    public function setPackageName(string $packageName): static
    {
        $this->properties['packageName'] = $packageName;

        return $this;
    }

    public function setPackageDescription(string $packageDescription): static
    {
        $this->properties['packageDescription'] = $packageDescription;

        return $this;
    }

    /**
     * Sets the name of the author and the link to their website, pass empty
     * strings if they are unknown.
     */
    public function setAuthor(string $author, string $authorURL): static
    {
        $this->properties['author'] = $author;
        $this->properties['authorURL'] = $authorURL;

        return $this;
    }

    public function setIsApplication(bool $isApplication): static
    {
        $this->properties['isApplication'] = $isApplication ? 1 : 0;

        return $this;
    }

    /**
     * @param int $pluginStoreFileID ID of the file in the Plugin-Store, `0` if the package is not listed there
     */
    public function setPluginStoreFileID(int $pluginStoreFileID): static
    {
        $this->properties['pluginStoreFileID'] = $pluginStoreFileID;

        return $this;
    }

    #[\Override]
    protected function getRequiredProperties(): array
    {
        return ['packageUpdateServerID', 'package'];
    }
}
