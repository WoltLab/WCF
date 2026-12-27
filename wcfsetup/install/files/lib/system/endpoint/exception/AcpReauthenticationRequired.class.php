<?php

namespace wcf\system\endpoint\exception;

use wcf\system\exception\PermissionDeniedException;
use wcf\system\WCF;

/**
 * Indicates that the user has access to the ACP, but must authenticate themselves
 * once again.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class AcpReauthenticationRequired extends PermissionDeniedException
{
    public function __construct()
    {
        parent::__construct(
            WCF::getLanguage()->getDynamicVariable('wcf.user.reauthentication.explanation')
        );
    }
}
