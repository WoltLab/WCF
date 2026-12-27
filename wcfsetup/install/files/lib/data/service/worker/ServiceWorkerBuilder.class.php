<?php

namespace wcf\data\service\worker;

use wcf\data\DatabaseObjectBuilder;
use wcf\system\WCF;

/**
 * Builder for creating, updating and deleting service workers.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 *
 * @extends DatabaseObjectBuilder<ServiceWorker>
 */
final class ServiceWorkerBuilder extends DatabaseObjectBuilder
{
    /**
     * Sets the id of the user whose notifications are sent to the service worker.
     */
    public function setUserID(int $userID): static
    {
        $this->properties['userID'] = $userID;

        return $this;
    }

    /**
     * Sets the URL of the push service that identifies the subscription.
     */
    public function setEndpoint(string $endpoint): static
    {
        $this->properties['endpoint'] = $endpoint;

        return $this;
    }

    /**
     * Sets the base64 encoded keys that are used to encrypt the notifications.
     */
    public function setKeys(string $publicKey, #[\SensitiveParameter] string $authToken): static
    {
        $this->properties['publicKey'] = $publicKey;
        $this->properties['authToken'] = $authToken;

        return $this;
    }

    /**
     * Sets the encoding of the encrypted notifications.
     *
     * @param 'aesgcm'|'aes128gcm' $contentEncoding
     */
    public function setContentEncoding(string $contentEncoding): static
    {
        $this->properties['contentEncoding'] = $contentEncoding;

        return $this;
    }

    #[\Override]
    protected function getRequiredProperties(): array
    {
        return ['userID', 'endpoint', 'publicKey', 'authToken', 'contentEncoding'];
    }

    /**
     * Deletes all service workers.
     */
    public static function clearAll(): void
    {
        $sql = "DELETE FROM " . ServiceWorker::getDatabaseTableName();
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute();
    }
}
