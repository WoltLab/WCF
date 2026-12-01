<?php

namespace wcf\system\endpoint\controller\core\users\notifications;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use wcf\command\user\notification\MarkAllUserNotificationsAsConfirmed;
use wcf\system\endpoint\IController;
use wcf\system\endpoint\PostRequest;
use wcf\system\exception\PermissionDeniedException;
use wcf\system\WCF;

/**
 * Marks all notifications of the active user as read.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
#[PostRequest('/core/users/notifications/mark-all-as-read')]
final class MarkAllNotificationsAsRead implements IController
{
    #[\Override]
    public function __invoke(ServerRequestInterface $request, array $variables): ResponseInterface
    {
        if (WCF::getUser()->isGuest()) {
            throw new PermissionDeniedException();
        }

        new MarkAllUserNotificationsAsConfirmed(WCF::getUser())();

        return new JsonResponse([]);
    }
}
