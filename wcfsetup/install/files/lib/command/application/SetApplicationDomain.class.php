<?php

namespace wcf\command\application;

use wcf\data\application\ApplicationBuilder;
use wcf\data\application\ApplicationList;
use wcf\system\style\StyleHandler;
use wcf\system\WCF;

/**
 * Sets the domain and the cookie domain of all installed apps.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class SetApplicationDomain
{
    public function __construct(
        public readonly string $domainName,
        public readonly string $cookieDomain,
    ) {}

    public function __invoke(): void
    {
        $applicationList = new ApplicationList();
        $applicationList->readObjects();

        WCF::getDB()->beginTransaction();
        foreach ($applicationList as $application) {
            ApplicationBuilder::forUpdate($application)
                ->setDomainName($this->domainName)
                ->setCookieDomain($this->cookieDomain)
                ->update();
        }
        WCF::getDB()->commitTransaction();

        // This also resets the application cache.
        new SynchronizeCookieDomain()();

        StyleHandler::resetStylesheets();
    }
}
