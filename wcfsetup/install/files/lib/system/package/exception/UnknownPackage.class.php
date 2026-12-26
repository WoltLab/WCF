<?php

namespace wcf\system\package\exception;

use wcf\system\exception\SystemException;

/**
 * Triggered when a package, or the requested version of it, is not available
 * on any package server.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class UnknownPackage extends SystemException
{
    public function __construct(string $package, ?string $version = null)
    {
        $message = "Cannot find the package '{$package}'";
        if ($version !== null) {
            $message .= " in version '{$version}'";
        }

        parent::__construct($message);
    }
}
