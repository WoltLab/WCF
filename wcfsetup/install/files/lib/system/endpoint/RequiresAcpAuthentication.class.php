<?php

namespace wcf\system\endpoint;

use wcf\system\endpoint\exception\AcpReauthenticationRequired;
use wcf\system\exception\PermissionDeniedException;
use wcf\system\WCF;

/**
 * Restricts an API endpoint to users who are currently authenticated for the ACP.
 * API requests are always processed as frontend requests, even if they originate
 * from the ACP, therefore checking the permissions alone does not enforce the
 * reauthentication.
 *
 * Grid views, list views and node tree views support the attribute too, it applies
 * when they are requested through the API.
 *
 * The attribute is not inherited by child classes.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class RequiresAcpAuthentication
{
    /**
     * Validates that the active user is authenticated for the ACP if the provided
     * class carries this attribute.
     *
     * @param object|class-string $class
     * @throws AcpReauthenticationRequired
     * @throws PermissionDeniedException
     */
    public static function enforce(object|string $class): void
    {
        if (new \ReflectionClass($class)->getAttributes(self::class) === []) {
            return;
        }

        if (
            WCF::getUser()->isGuest()
            || !WCF::getSession()->hasPermission('admin.general.canUseAcp')
        ) {
            throw new PermissionDeniedException();
        }

        if (WCF::getSession()->needsAcpReauthentication()) {
            throw new AcpReauthenticationRequired();
        }
    }
}
