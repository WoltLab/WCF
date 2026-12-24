<?php

namespace wcf\data\package\update\server;

use wcf\data\DatabaseObjectBuilder;

/**
 * Builder for creating, updating and deleting package update servers.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 *
 * @extends DatabaseObjectBuilder<PackageUpdateServer>
 */
final class PackageUpdateServerBuilder extends DatabaseObjectBuilder
{
    public function setServerURL(string $serverURL): static
    {
        $this->properties['serverURL'] = $serverURL;

        return $this;
    }

    /**
     * Sets the credentials used to log in on the server, pass empty strings
     * to remove them.
     */
    public function setLogin(
        string $username,
        #[\SensitiveParameter]
        string $password
    ): static {
        $this->properties['loginUsername'] = $username;
        $this->properties['loginPassword'] = $password;

        return $this;
    }

    public function setIsDisabled(bool $isDisabled): static
    {
        $this->properties['isDisabled'] = $isDisabled ? 1 : 0;

        return $this;
    }

    /**
     * Marks the server as online after its package list has been fetched.
     *
     * @param string $apiVersion latest API version supported by both sides
     * @param mixed[] $metaData
     */
    public function setOnline(int $lastUpdateTime, string $apiVersion, array $metaData): static
    {
        $this->properties['lastUpdateTime'] = $lastUpdateTime;
        $this->properties['status'] = 'online';
        $this->properties['errorMessage'] = '';
        $this->properties['apiVersion'] = $apiVersion;
        $this->properties['metaData'] = \serialize($metaData);

        return $this;
    }

    /**
     * Marks the server as offline after its package list could not be fetched.
     */
    public function setOffline(string $errorMessage): static
    {
        $this->properties['status'] = 'offline';
        $this->properties['errorMessage'] = $errorMessage;

        return $this;
    }

    #[\Override]
    protected function getRequiredProperties(): array
    {
        return ['serverURL'];
    }
}
