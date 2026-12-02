<?php

namespace wcf\system\user\notification\event;

use wcf\data\language\Language;
use wcf\data\moderation\queue\ModerationQueue;
use wcf\data\moderation\queue\ViewableModerationQueue;
use wcf\data\object\type\ObjectTypeCache;
use wcf\data\user\notification\UserNotification;
use wcf\data\user\User;
use wcf\data\user\UserProfile;
use wcf\system\cache\runtime\CommentRuntimeCache;
use wcf\system\cache\runtime\UserProfileRuntimeCache;
use wcf\system\comment\CommentHandler;
use wcf\system\email\Email;
use wcf\system\moderation\queue\IModerationQueueHandler;
use wcf\system\moderation\queue\ModerationQueueManager;
use wcf\system\user\notification\object\CommentResponseUserNotificationObject;
use wcf\system\user\notification\object\IUserNotificationObject;
use wcf\system\WCF;

/**
 * User notification event for moderation queue comments.
 *
 * @author  Matthias Schmidt, Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @method  CommentResponseUserNotificationObject   getUserNotificationObject()
 */
class ModerationQueueCommentResponseUserNotificationEvent extends AbstractCommentResponseUserNotificationEvent implements
    IRecipientAwareUserNotificationEvent,
    ITestableUserNotificationEvent
{
    use TTestableCommentResponseUserNotificationEvent;
    use TTestableModerationQueueUserNotificationEvent;

    /**
     * language item prefix for the notification texts
     * @var ?string
     */
    protected $languageItemPrefix;

    /**
     * moderation queue object the notifications (indirectly) belong to
     * @var ?ViewableModerationQueue
     */
    protected $moderationQueue;

    /**
     * language item for the type name
     */
    protected ?string $typeName = null;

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
        $comment = CommentRuntimeCache::getInstance()->getObject($this->getUserNotificationObject()->commentID);
        if ($comment->userID !== null) {
            $commentAuthor = UserProfileRuntimeCache::getInstance()->getObject($comment->userID);
        } else {
            $commentAuthor = UserProfile::getGuestUserProfile($comment->username);
        }

        $messageID = '<com.woltlab.wcf.moderation.queue.notification/' . $comment->commentID . '@' . Email::getHost() . '>';

        return [
            'template' => 'email_notification_moderationQueueCommentResponse',
            'application' => 'wcf',
            'in-reply-to' => [$messageID],
            'references' => [
                '<com.woltlab.wcf.moderation.queue/' . $this->getQueueID() . '@' . Email::getHost() . '>',
                $messageID,
            ],
            'variables' => [
                'moderationQueue' => $this->getModerationQueue(),
                'commentAuthor' => $commentAuthor,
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
        return $this->getModerationQueue()->getLink() . '#comment' . $this->getUserNotificationObject()->commentID;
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
                $this->getLanguageItemPrefix() . '.commentResponse.message.stacked',
                [
                    'authors' => \array_values($authors),
                    'commentID' => $this->getUserNotificationObject()->commentID,
                    'count' => $count,
                    'others' => $count - 1,
                    'moderationQueue' => $this->getModerationQueue(),
                ]
            );
        }

        $comment = CommentRuntimeCache::getInstance()->getObject($this->getUserNotificationObject()->commentID);
        if ($comment->userID !== null) {
            $commentAuthor = UserProfileRuntimeCache::getInstance()->getObject($comment->userID);
        } else {
            $commentAuthor = UserProfile::getGuestUserProfile($comment->username);
        }

        return $this->getLanguage()->getDynamicVariable($this->getLanguageItemPrefix() . '.commentResponse.message', [
            'author' => $this->author,
            'commentAuthor' => $commentAuthor,
            'commentID' => $this->getUserNotificationObject()->commentID,
            'responseID' => $this->getUserNotificationObject()->responseID,
            'moderationQueue' => $this->getModerationQueue(),
        ]);
    }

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
        $comment = CommentRuntimeCache::getInstance()->getObject($this->getUserNotificationObject()->commentID);

        return $comment->objectID ?? 0;
    }

    /**
     * Returns the moderation queue the responded to comment belongs to. The
     * affected object is resolved independently of the active user, access is
     * validated by `checkAccess()` against the recipient instead.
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
    protected function prepare()
    {
        CommentRuntimeCache::getInstance()->cacheObjectID($this->getUserNotificationObject()->commentID);
        UserProfileRuntimeCache::getInstance()->cacheObjectID($this->additionalData['userID']);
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
