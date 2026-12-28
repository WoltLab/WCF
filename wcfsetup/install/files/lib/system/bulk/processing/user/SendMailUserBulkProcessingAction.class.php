<?php

namespace wcf\system\bulk\processing\user;

use wcf\command\user\SendMailToUsers;
use wcf\data\DatabaseObjectList;
use wcf\data\user\UserList;
use wcf\system\bulk\processing\IFormBuilderBulkProcessingAction;
use wcf\system\email\Mailbox;
use wcf\system\form\builder\field\BooleanFormField;
use wcf\system\form\builder\field\MultilineTextFormField;
use wcf\system\form\builder\field\TextFormField;
use wcf\system\form\builder\IFormDocument;

/**
 * Bulk processing action implementation for sending mails to users.
 *
 * @author  Matthias Schmidt, Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @implements IFormBuilderBulkProcessingAction<UserList>
 */
class SendMailUserBulkProcessingAction extends AbstractUserBulkProcessingAction implements
    IFormBuilderBulkProcessingAction
{
    /**
     * is 1 if HTML for the email is enabled
     * @var int
     */
    public $enableHTML = 0;

    /**
     * email subject
     * @var string
     */
    public $subject = '';

    /**
     * email text
     * @var string
     */
    public $text = '';

    private string $messageID = '';

    #[\Override]
    public function executeAction(DatabaseObjectList $objectList)
    {
        new SendMailToUsers(
            $objectList,
            new Mailbox(\MAIL_FROM_ADDRESS, \MAIL_FROM_NAME !== '' ? \MAIL_FROM_NAME : null),
            $this->subject,
            $this->text,
            $this->enableHTML !== 0,
            $this->messageID,
        )();
    }

    #[\Override]
    public function getFormNodes(): array
    {
        return [
            TextFormField::create('subject')
                ->label('wcf.acp.user.sendMail.subject')
                ->required(),
            MultilineTextFormField::create('text')
                ->label('wcf.acp.user.sendMail.text')
                ->description('wcf.acp.user.sendMail.description')
                ->required(),
            BooleanFormField::create('enableHTML')
                ->label('wcf.acp.user.sendMail.enableHTML'),
        ];
    }

    #[\Override]
    public function readFormData(IFormDocument $form): void
    {
        $this->subject = $form->getFormField('subject')->getSaveValue();
        $this->text = $form->getFormField('text')->getSaveValue();
        $this->enableHTML = $form->getFormField('enableHTML')->getSaveValue();
    }

    #[\Override]
    public function getWorkerLimit(): int
    {
        // Emails are sent synchronously.
        return 50;
    }

    #[\Override]
    public function canRunInWorker(): bool
    {
        return true;
    }

    #[\Override]
    public function getAdditionalParameters(): array
    {
        return [
            'enableHTML' => $this->enableHTML,
            // All batches of the worker belong to the same email.
            'messageID' => \sprintf(
                'com.woltlab.wcf.mailWorker/%d/%s',
                \TIME_NOW,
                \bin2hex(\random_bytes(8))
            ),
            'subject' => $this->subject,
            'text' => $this->text,
        ];
    }

    #[\Override]
    public function loadAdditionalParameters(array $data): void
    {
        $this->enableHTML = $data['enableHTML'];
        $this->messageID = $data['messageID'];
        $this->subject = $data['subject'];
        $this->text = $data['text'];
    }
}
