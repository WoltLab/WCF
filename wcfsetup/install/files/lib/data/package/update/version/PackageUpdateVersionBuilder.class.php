<?php

namespace wcf\data\package\update\version;

use wcf\data\DatabaseObjectBuilder;
use wcf\data\package\update\PackageUpdate;

/**
 * Builder for creating, updating and deleting package update versions.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 *
 * @extends DatabaseObjectBuilder<PackageUpdateVersion>
 */
final class PackageUpdateVersionBuilder extends DatabaseObjectBuilder
{
    public function setPackageUpdate(PackageUpdate $packageUpdate): static
    {
        $this->properties['packageUpdateID'] = $packageUpdate->packageUpdateID;

        return $this;
    }

    public function setPackageVersion(string $packageVersion): static
    {
        $this->properties['packageVersion'] = $packageVersion;

        return $this;
    }

    public function setPackageDate(int $packageDate): static
    {
        $this->properties['packageDate'] = $packageDate;

        return $this;
    }

    /**
     * @param string $filename location of the package archive, empty if the server does not provide one
     */
    public function setFilename(string $filename): static
    {
        $this->properties['filename'] = $filename;

        return $this;
    }

    /**
     * Sets the name of the license and the link to its text, pass empty
     * strings if they are unknown.
     */
    public function setLicense(string $license, string $licenseURL): static
    {
        $this->properties['license'] = $license;
        $this->properties['licenseURL'] = $licenseURL;

        return $this;
    }

    public function setIsAccessible(bool $isAccessible): static
    {
        $this->properties['isAccessible'] = $isAccessible ? 1 : 0;

        return $this;
    }

    public function setIsJqueryFree(bool $isJqueryFree): static
    {
        $this->properties['isJqueryFree'] = $isJqueryFree ? 1 : 0;

        return $this;
    }

    #[\Override]
    protected function getRequiredProperties(): array
    {
        return ['packageUpdateID', 'packageVersion'];
    }
}
