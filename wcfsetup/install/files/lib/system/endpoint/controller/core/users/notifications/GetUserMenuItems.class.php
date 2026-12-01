<?php

namespace wcf\system\endpoint\controller\core\users\notifications;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use wcf\action\NotificationConfirmAction;
use wcf\data\user\UserProfile;
use wcf\system\endpoint\GetRequest;
use wcf\system\endpoint\IController;
use wcf\system\exception\PermissionDeniedException;
use wcf\system\request\LinkHandler;
use wcf\system\style\FontAwesomeIcon;
use wcf\system\user\notification\event\IUserNotificationEvent;
use wcf\system\user\notification\UserNotificationHandler;
use wcf\system\WCF;

/**
 * Retrieves the latest notifications of the active user for the user menu.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
#[GetRequest('/core/users/notifications/user-menu-items')]
final class GetUserMenuItems implements IController
{
    #[\Override]
    public function __invoke(ServerRequestInterface $request, array $variables): ResponseInterface
    {
        if (WCF::getUser()->isGuest()) {
            throw new PermissionDeniedException();
        }

        $data = UserNotificationHandler::getInstance()->getMixedNotifications();

        $items = [];
        foreach ($data['notifications'] as $notificationData) {
            $items[] = $this->getItem(
                $notificationData['notificationID'],
                $notificationData['event'],
                $notificationData['authors'],
                $notificationData['time']
            );
        }

        return new JsonResponse([
            'items' => $items,
            'totalCount' => $data['notificationCount'],
        ]);
    }

    /**
     * @return array{
     *  content: string,
     *  image: string,
     *  isUnread: bool,
     *  link: string,
     *  objectId: int,
     *  time: int,
     *  usernames: string[],
     * }
     */
    private function getItem(int $notificationID, IUserNotificationEvent $event, int $authors, int $time): array
    {
        if ($authors === 1) {
            $image = $event->getAuthor()->getAvatar()->getImageTag(48);
        } else {
            $image = FontAwesomeIcon::fromValues('users')->toHtml(48);
        }

        if ($event->isConfirmed()) {
            $link = $event->getLink();
        } else {
            $link = LinkHandler::getInstance()->getControllerLink(
                NotificationConfirmAction::class,
                ['id' => $notificationID]
            );
        }

        return [
            'content' => $event->getMessage(),
            'image' => $image,
            'isUnread' => !$event->isConfirmed(),
            'link' => $link,
            'objectId' => $notificationID,
            'time' => $time,
            'usernames' => \array_values(\array_map(
                static fn(UserProfile $userProfile) => $userProfile->getFormattedUsername(),
                $event->getAuthors()
            )),
        ];
    }
}
