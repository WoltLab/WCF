<?php

namespace wcf\system\endpoint\controller\core\users\notifications;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use wcf\data\user\notification\UserNotification;
use wcf\http\Helper;
use wcf\system\endpoint\IController;
use wcf\system\endpoint\PostRequest;
use wcf\system\exception\PermissionDeniedException;
use wcf\system\user\notification\UserNotificationHandler;
use wcf\system\WCF;

/**
 * Marks a notification of the active user as read.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
#[PostRequest('/core/users/notifications/{id:\d+}/mark-as-read')]
final class MarkNotificationAsRead implements IController
{
    #[\Override]
    public function __invoke(ServerRequestInterface $request, array $variables): ResponseInterface
    {
        if (WCF::getUser()->isGuest()) {
            throw new PermissionDeniedException();
        }

        $notification = Helper::fetchObjectFromRequestParameter($variables['id'], UserNotification::class);
        if ($notification->userID !== WCF::getUser()->userID) {
            throw new PermissionDeniedException();
        }

        UserNotificationHandler::getInstance()->markAsConfirmedByIDs([$notification->notificationID]);

        return new JsonResponse([
            'totalCount' => UserNotificationHandler::getInstance()->getNotificationCount(true),
        ]);
    }
}
