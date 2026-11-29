<?php

namespace wcf\data\package\installation\queue;

use wcf\data\DatabaseObjectBuilder;

/**
 * Builder for creating, updating and deleting package installation queue entries.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 *
 * @extends DatabaseObjectBuilder<PackageInstallationQueue>
 */
final class PackageInstallationQueueBuilder extends DatabaseObjectBuilder
{
    /**
     * Sets the process number of a root entry, use `setParentQueue()` for
     * child entries.
     */
    public function setProcessNo(int $processNo): static
    {
        $this->properties['parentQueueID'] = 0;
        $this->properties['processNo'] = $processNo;

        return $this;
    }

    /**
     * Attaches the entry to the given parent entry and its process.
     */
    public function setParentQueue(PackageInstallationQueue $parentQueue): static
    {
        $this->properties['parentQueueID'] = $parentQueue->queueID;
        $this->properties['processNo'] = $parentQueue->processNo;

        return $this;
    }

    public function setUserID(int $userID): static
    {
        $this->properties['userID'] = $userID;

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

    public function setPackageID(?int $packageID): static
    {
        $this->properties['packageID'] = $packageID;

        return $this;
    }

    /**
     * @param string $archive location of the package archive
     */
    public function setArchive(string $archive): static
    {
        $this->properties['archive'] = $archive;

        return $this;
    }

    /**
     * @param 'install'|'update'|'uninstall' $action
     */
    public function setAction(string $action): static
    {
        $this->properties['action'] = $action;

        return $this;
    }

    public function setIsApplication(bool $isApplication): static
    {
        $this->properties['isApplication'] = $isApplication ? 1 : 0;

        return $this;
    }

    #[\Override]
    protected function getRequiredProperties(): array
    {
        return ['processNo', 'userID'];
    }
}
