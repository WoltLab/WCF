<?php

namespace wcf\system\user\notification\event;

use wcf\data\language\Language;
use wcf\data\moderation\queue\ModerationQueue;
use wcf\data\moderation\queue\ViewableModerationQueue;
use wcf\data\object\type\ObjectTypeCache;
use wcf\data\user\notification\UserNotification;
use wcf\data\user\User;
use wcf\data\user\UserProfile;
use wcf\system\comment\CommentHandler;
use wcf\system\email\Email;
use wcf\system\moderation\queue\IModerationQueueHandler;
use wcf\system\moderation\queue\ModerationQueueManager;
use wcf\system\user\notification\object\CommentUserNotificationObject;
use wcf\system\user\notification\object\IUserNotificationObject;
use wcf\system\WCF;

/**
 * User notification event for moderation queue comments.
 *
 * @author  Matthias Schmidt, Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @method  CommentUserNotificationObject   getUserNotificationObject()
 */
class ModerationQueueCommentUserNotificationEvent extends AbstractCommentUserNotificationEvent implements
    IRecipientAwareUserNotificationEvent,
    ITestableUserNotificationEvent
{
    use TTestableCommentUserNotificationEvent;
    use TTestableModerationQueueUserNotificationEvent;

    /**
     * language item prefix for the notification texts
     * @var ?string
     */
    protected $languageItemPrefix;

    /**
     * language item for the type name
     */
    protected ?string $typeName = null;

    /**
     * moderation queue object the notifications (indirectly) belong to
     * @var ?ViewableModerationQueue
     */
    protected $moderationQueue;

    private User $recipient;

    #[\Override]
    public function checkAccess()
    {
        $recipient = $this->getRecipient();
        if (!(new UserProfile($recipient))->hasPermission('mod.general.canUseModeration')) {
            return false;
        }

        $moderationQueue = $this->getModerationQueue();
        if ($moderationQueue->queueID === 0 || $moderationQueue->isOrphaned()) {
            return false;
        }

        return $moderationQueue->canEdit($recipient);
    }

    #[\Override]
    public function getEmailMessage(string $notificationType = 'instant'): array
    {
        return [
            'message-id' => 'com.woltlab.wcf.moderation.queue.notification/' . $this->getUserNotificationObject()->commentID,
            'template' => 'email_notification_moderationQueueComment',
            'application' => 'wcf',
            'references' => [
                '<com.woltlab.wcf.moderation.queue/' . $this->getQueueID() . '@' . Email::getHost() . '>',
            ],
            'variables' => [
                'moderationQueue' => $this->getModerationQueue(),
                'languageItemPrefix' => $this->getLanguageItemPrefix(),
            ],
        ];
    }

    #[\Override]
    public function getEventHash()
    {
        return \sha1($this->eventID . '-' . $this->getQueueID());
    }

    #[\Override]
    public function getLink(): string
    {
        return $this->getModerationQueue()->getLink() . '#comments';
    }

    #[\Override]
    public function getMessage()
    {
        $authors = $this->getAuthors();
        if (\count($authors) > 1) {
            if (isset($authors[0])) {
                unset($authors[0]);
            }
            $count = \count($authors);

            return $this->getLanguage()->getDynamicVariable(
                $this->getLanguageItemPrefix() . '.comment.message.stacked',
                [
                    'author' => $this->author,
                    'authors' => \array_values($authors),
                    'count' => $count,
                    'others' => $count - 1,
                    'moderationQueue' => $this->getModerationQueue(),
                ]
            );
        }

        return $this->getLanguage()->getDynamicVariable($this->getLanguageItemPrefix() . '.comment.message', [
            'author' => $this->author,
            'commentID' => $this->getUserNotificationObject()->commentID,
            'moderationQueue' => $this->getModerationQueue(),
        ]);
    }

    #[\Override]
    protected function prepare() {}

    #[\Override]
    public function setObject(
        UserNotification $notification,
        IUserNotificationObject $object,
        UserProfile $author,
        array $additionalData = []
    ) {
        parent::setObject($notification, $object, $author, $additionalData);

        $this->moderationQueue = null;
        $this->languageItemPrefix = null;
        $this->typeName = null;
    }

    #[\Override]
    public function setLanguage(Language $language)
    {
        parent::setLanguage($language);

        $this->typeName = null;
    }

    #[\Override]
    public function setRecipient(User $user): void
    {
        $this->recipient = $user;
    }

    private function getRecipient(): User
    {
        return $this->recipient ?? WCF::getUser();
    }

    private function getQueueID(): int
    {
        return $this->getUserNotificationObject()->objectID;
    }

    /**
     * Returns the moderation queue the comment belongs to. The affected object
     * is resolved independently of the active user, access is validated by
     * `checkAccess()` against the recipient instead.
     */
    public function getModerationQueue(): ViewableModerationQueue
    {
        if ($this->moderationQueue === null) {
            $this->moderationQueue = new ViewableModerationQueue(new ModerationQueue($this->getQueueID()));
            if ($this->moderationQueue->queueID !== 0) {
                ModerationQueueManager::getInstance()->populate(
                    $this->moderationQueue->objectTypeID,
                    [$this->moderationQueue]
                );
            }
        }

        return $this->moderationQueue;
    }

    private function getModerationQueueHandler(): ?IModerationQueueHandler
    {
        $moderationQueue = $this->getModerationQueue();
        if ($moderationQueue->queueID === 0) {
            return null;
        }

        $processor = ObjectTypeCache::getInstance()
            ->getObjectType($moderationQueue->objectTypeID)
            ->getProcessor();
        \assert($processor instanceof IModerationQueueHandler);

        return $processor;
    }

    /**
     * Returns the language item prefix for the notification texts.
     */
    public function getLanguageItemPrefix(): string
    {
        if ($this->languageItemPrefix === null) {
            $this->languageItemPrefix = $this->getModerationQueueHandler()
                ?->getCommentNotificationLanguageItemPrefix() ?? '';
        }

        return $this->languageItemPrefix;
    }

    #[\Override]
    public static function canBeTriggeredByGuests()
    {
        return false;
    }

    /**
     * @return array{objectID: int, objectTypeID: ?int}
     */
    protected static function getTestCommentObjectData(UserProfile $recipient, UserProfile $author)
    {
        return [
            'objectID' => self::getTestUserModerationQueueEntry($author, $recipient)->queueID,
            'objectTypeID' => CommentHandler::getInstance()->getObjectTypeID('com.woltlab.wcf.moderation.queue'),
        ];
    }

    #[\Override]
    protected function getTypeName(): string
    {
        if ($this->typeName === null) {
            $languageItem = $this->getModerationQueueHandler()?->getCommentNotificationTypeNameLanguageItem();
            $this->typeName = $languageItem === null ? '' : $this->getLanguage()->get($languageItem);
        }

        return $this->typeName;
    }

    #[\Override]
    protected function getObjectTitle(): string
    {
        return $this->getModerationQueue()->getTitle();
    }
}
