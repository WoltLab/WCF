<?php

namespace wcf\command\user;

use wcf\data\user\User;
use wcf\system\background\BackgroundQueueHandler;
use wcf\system\email\Email;
use wcf\system\email\Mailbox;
use wcf\system\email\mime\MimePartFacade;
use wcf\system\email\mime\RecipientAwareTextMimePart;
use wcf\system\email\UserMailbox;

/**
 * Sends an email written by an administrator to the given users. Users who do
 * not accept emails sent by administrators are skipped.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class SendMailToUsers
{
    /**
     * @param iterable<User> $users
     * @param string $messageID identifies the email, must be the same if it is sent in multiple batches
     */
    public function __construct(
        private readonly iterable $users,
        private readonly Mailbox $sender,
        private readonly string $subject,
        private readonly string $text,
        private readonly bool $enableHTML,
        private readonly string $messageID,
    ) {}

    public function __invoke(): void
    {
        $blueprint = $this->getEmail();

        foreach ($this->users as $user) {
            if ($user->adminCanMail === 0) {
                continue;
            }

            $email = clone $blueprint;
            $email->addRecipient(new UserMailbox($user));
            foreach ($email->getJobs() as $job) {
                BackgroundQueueHandler::getInstance()->performJob($job);
            }
        }
    }

    private function getEmail(): Email
    {
        $email = new Email();
        $email->setMessageID($this->messageID);
        $email->setSubject($this->subject);
        $email->setSender($this->sender);
        $email->setReplyTo($this->sender);

        $variables = [
            'text' => $this->text,
            'enableHTML' => $this->enableHTML,
        ];
        $html = new RecipientAwareTextMimePart('text/html', 'email_mailWorker', 'wcf', $variables);
        if ($this->enableHTML) {
            $email->setBody($html);
        } else {
            $email->setBody(new MimePartFacade([
                $html,
                new RecipientAwareTextMimePart('text/plain', 'email_mailWorker', 'wcf', $variables),
            ]));
        }

        return $email;
    }
}
