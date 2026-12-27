<?php

namespace wcf\system\endpoint\exception;

use wcf\system\exception\PermissionDeniedException;

/**
 * Indicates that the user has access to the ACP, but must authenticate themselves
 * once again.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class AcpReauthenticationRequired extends PermissionDeniedException {}
