<?php

namespace wcf\form;

use Laminas\Diactoros\Response\EmptyResponse;
use wcf\data\user\notification\event\UserNotificationEvent;
use wcf\data\user\User;
use wcf\system\exception\IllegalLinkException;
use wcf\system\form\builder\container\FormContainer;
use wcf\system\form\builder\field\RadioButtonFormField;
use wcf\system\form\builder\NoticeFormNode;
use wcf\system\request\LinkHandler;
use wcf\system\WCF;
use wcf\util\HeaderUtil;
use wcf\util\StringUtil;

/**
 * Represents the notification unsubscribe form.
 *
 * @author  Tim Duesterhus
 * @copyright   2001-2020 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since   5.3
 *
 * @extends AbstractFormBuilderForm<null>
 */
class NotificationUnsubscribeForm extends AbstractFormBuilderForm
{
    public User $user;

    /**
     * user provided verification token
     */
    public string $token = '';

    public bool $isOneClick = false;

    /**
     * notification event the link was created for, `null` if it covers all events
     */
    public ?UserNotificationEvent $event = null;

    #[\Override]
    public function readParameters()
    {
        parent::readParameters();

        if (isset($_REQUEST['userID'])) {
            $this->user = new User((int)$_REQUEST['userID']);
            if ($this->user->isGuest()) {
                throw new IllegalLinkException();
            }
        } else {
            throw new IllegalLinkException();
        }

        if (isset($_REQUEST['token'])) {
            $this->token = StringUtil::trim($_REQUEST['token']);
        } else {
            throw new IllegalLinkException();
        }

        // The form field has the same name, only the event of the link is relevant here.
        $eventID = (int)($_GET['eventID'] ?? 0);
        if ($eventID !== 0) {
            $this->event = new UserNotificationEvent($eventID);
            if ($this->event->isNil()) {
                throw new IllegalLinkException();
            }
        }

        // The token is generated lazily when the first notification email is sent,
        // an empty value must never authenticate a request.
        if ($this->user->notificationMailToken === '') {
            throw new IllegalLinkException();
        }

        if (!\hash_equals($this->user->notificationMailToken, $this->token)) {
            throw new IllegalLinkException();
        }

        // The request is authenticated by the mail token. One-Click requests are sent
        // by the recipient's MUA and are unable to provide a security token.
        $_REQUEST['t'] = WCF::getSession()->getSecurityToken();

        $this->isOneClick = (isset($_POST['List-Unsubscribe']) && $_POST['List-Unsubscribe'] === 'One-Click');
    }

    #[\Override]
    protected function createForm()
    {
        parent::createForm();

        $choices = [];
        if ($this->event !== null) {
            $choices[$this->event->eventID] = \sprintf(
                'wcf.user.notification.%s.%s',
                $this->event->getObjectType()->objectType,
                $this->event->eventName
            );
        }
        $choices[0] = 'wcf.user.notification.mail.unsubscribe.event.all';

        $this->form->markRequiredFields(false);
        $this->form->appendChildren([
            NoticeFormNode::create('description')
                ->languageItem('wcf.user.notification.mail.unsubscribe.description'),
            FormContainer::create('data')
                ->appendChildren([
                    // One-Click requests do not contain this field and rely on the preset value.
                    RadioButtonFormField::create('eventID')
                        ->label('wcf.user.notification.mail.unsubscribe.event')
                        ->required()
                        ->phraseChoices($choices)
                        ->value($this->event->eventID ?? 0),
                ]),
        ]);
    }

    #[\Override]
    protected function finalizeForm()
    {
        parent::finalizeForm();

        $this->form->getButton('submitButton')->label('wcf.user.notification.mail.unsubscribe.confirm');
    }

    #[\Override]
    protected function setFormAction()
    {
        $parameters = [
            'userID' => $this->user->userID,
            'token' => $this->token,
        ];
        if ($this->event !== null) {
            $parameters['eventID'] = $this->event->eventID;
        }

        $this->form->action(LinkHandler::getInstance()->getControllerLink(static::class, $parameters));
    }

    #[\Override]
    public function save()
    {
        AbstractForm::save();

        $eventID = (int)$this->form->getFormField('eventID')->getValue();
        if ($eventID !== 0) {
            $sql = "UPDATE  wcf1_user_notification_event_to_user
                    SET     mailNotificationType = ?
                    WHERE   userID = ?
                        AND eventID = ?";
            $statement = WCF::getDB()->prepare($sql);
            $statement->execute([
                'none',
                $this->user->userID,
                $eventID,
            ]);
        } else {
            $sql = "UPDATE  wcf1_user_notification_event_to_user
                    SET     mailNotificationType = ?
                    WHERE   userID = ?";
            $statement = WCF::getDB()->prepare($sql);
            $statement->execute([
                'none',
                $this->user->userID,
            ]);
        }

        $this->saved();

        if ($this->isOneClick) {
            // One-Click unsubscriptions are sent by the recipient's MUA upon clicking a button.
            // No additional information except the URI are available and specifically no user interaction can happen.
            // Just send a lightweight 204 No Content response, instead of kilobytes of HTML to save on resources.
            $this->setPsr7Response(new EmptyResponse());
        } else {
            // redirect to url
            HeaderUtil::delayedRedirect(
                LinkHandler::getInstance()->getLink(),
                WCF::getLanguage()->get('wcf.user.notification.mail.disabled')
            );

            exit;
        }
    }
}
