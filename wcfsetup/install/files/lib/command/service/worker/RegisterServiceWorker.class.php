<?php

namespace wcf\command\service\worker;

use wcf\data\service\worker\ServiceWorker;
use wcf\data\service\worker\ServiceWorkerBuilder;
use wcf\data\service\worker\ServiceWorkerList;
use wcf\data\user\User;
use wcf\system\WCF;

/**
 * Registers the service worker of a browser for a user. An existing registration
 * of the same browser is updated or, if it belongs to a different user, replaced.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class RegisterServiceWorker
{
    /**
     * @param 'aesgcm'|'aes128gcm' $contentEncoding
     */
    public function __construct(
        private readonly User $user,
        private readonly string $endpoint,
        private readonly string $publicKey,
        #[\SensitiveParameter]
        private readonly string $authToken,
        private readonly string $contentEncoding,
    ) {}

    public function __invoke(): ServiceWorker
    {
        WCF::getDB()->beginTransaction();
        $committed = false;
        try {
            $this->lockUser();

            $existingServiceWorker = null;
            foreach ($this->getServiceWorkers() as $serviceWorker) {
                if ($existingServiceWorker === null && $serviceWorker->userID === $this->user->userID) {
                    $existingServiceWorker = $serviceWorker;
                } else {
                    // Deleting the row of another user instead of reassigning it also
                    // discards the pending notifications of that user.
                    new DeleteServiceWorker($serviceWorker)();
                }
            }

            $serviceWorker = $this->save($existingServiceWorker);

            WCF::getDB()->commitTransaction();
            $committed = true;
        } finally {
            if (!$committed) {
                WCF::getDB()->rollBackTransaction();
            }
        }

        return $serviceWorker;
    }

    /**
     * Serializes the registrations of a user, because multiple tabs can register
     * the same subscription at once.
     */
    private function lockUser(): void
    {
        $sql = "SELECT  userID
                FROM    wcf1_user
                WHERE   userID = ?
                FOR UPDATE";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([$this->user->userID]);
        $statement->fetchSingleColumn();
    }

    /**
     * @return list<ServiceWorker>
     */
    private function getServiceWorkers(): array
    {
        $serviceWorkerList = new ServiceWorkerList();
        $serviceWorkerList->getConditionBuilder()->add('endpoint = ?', [$this->endpoint]);
        $serviceWorkerList->sqlOrderBy = 'workerID';
        $serviceWorkerList->readObjects();

        // Endpoints are case-sensitive, but the collation of the column is not.
        return \array_values(\array_filter(
            $serviceWorkerList->getObjects(),
            fn(ServiceWorker $serviceWorker) => $serviceWorker->endpoint === $this->endpoint,
        ));
    }

    private function save(?ServiceWorker $existingServiceWorker): ServiceWorker
    {
        if ($existingServiceWorker !== null) {
            return ServiceWorkerBuilder::forUpdate($existingServiceWorker)
                ->setKeys($this->publicKey, $this->authToken)
                ->setContentEncoding($this->contentEncoding)
                ->update();
        }

        return ServiceWorkerBuilder::forCreate()
            ->setUserID($this->user->userID)
            ->setEndpoint($this->endpoint)
            ->setKeys($this->publicKey, $this->authToken)
            ->setContentEncoding($this->contentEncoding)
            ->create();
    }
}
