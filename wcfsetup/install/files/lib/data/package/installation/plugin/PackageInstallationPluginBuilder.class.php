<?php

namespace wcf\data\package\installation\plugin;

use wcf\data\DatabaseObjectBuilder;
use wcf\system\package\plugin\IPackageInstallationPlugin;

/**
 * Builder for creating and updating package installation plugins.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 *
 * @extends DatabaseObjectBuilder<PackageInstallationPlugin>
 */
final class PackageInstallationPluginBuilder extends DatabaseObjectBuilder
{
    /**
     * Sets the unique name, which is also the primary key. Unlike `setID()`
     * this can be used to rename an existing package installation plugin.
     */
    public function setPluginName(string $pluginName): static
    {
        $this->properties['pluginName'] = $pluginName;

        return $this;
    }

    public function setPackageID(int $packageID): static
    {
        $this->properties['packageID'] = $packageID;

        return $this;
    }

    /**
     * @param class-string<IPackageInstallationPlugin> $className
     */
    public function setClassName(string $className): static
    {
        $this->properties['className'] = $className;

        return $this;
    }

    /**
     * Sets the priority, `1` for package installation plugins of the Core that
     * are executed first and `0` for any other.
     */
    public function setPriority(int $priority): static
    {
        $this->properties['priority'] = $priority;

        return $this;
    }

    #[\Override]
    protected function getRequiredProperties(): array
    {
        return ['pluginName', 'packageID', 'className'];
    }

    #[\Override]
    protected function afterUpdate(): void
    {
        // The object has been fetched using its previous name.
        if (isset($this->properties['pluginName'])) {
            $this->object = new PackageInstallationPlugin($this->properties['pluginName']);
        }
    }
}
