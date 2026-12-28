<?php

namespace wcf\system\worker;

use wcf\acp\page\UserListPage;
use wcf\command\user\SendMailToUsers;
use wcf\data\user\User;
use wcf\system\database\util\PreparedStatementConditionBuilder;
use wcf\system\email\Mailbox;
use wcf\system\exception\SystemException;
use wcf\system\request\LinkHandler;
use wcf\system\WCF;

/**
 * Worker implementation for sending mails.
 *
 * @author  Alexander Ebert
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */
class MailWorker extends AbstractWorker
{
    /**
     * condition builder object
     * @var ?PreparedStatementConditionBuilder
     */
    protected $conditions;

    /**
     * @inheritDoc
     */
    protected $limit = 50;

    /**
     * mail data
     * @var array{action: string, enableHTML: 1|0, from: string, fromName?: string, groupIDs: int[], 'message-id': string, subject: string, text: string, userIDs: int[]}|null
     */
    protected $mailData;

    #[\Override]
    public function validate()
    {
        WCF::getSession()->checkPermissions(['admin.user.canMailUser']);

        if (!isset($this->parameters['mailID'])) {
            throw new SystemException("mailID missing");
        }

        $userMailData = WCF::getSession()->getVar('userMailData');
        if (!isset($userMailData[$this->parameters['mailID']])) {
            throw new SystemException("mailID '" . $this->parameters['mailID'] . "' is invalid");
        }

        $this->mailData = $userMailData[$this->parameters['mailID']];
        if (!isset($this->mailData['message-id'])) {
            $this->mailData['message-id'] = \sprintf(
                'com.woltlab.wcf.mailWorker/%d/%s',
                \TIME_NOW,
                \bin2hex(\random_bytes(8))
            );
            $userMailData[$this->parameters['mailID']] = $this->mailData;
            WCF::getSession()->register('userMailData', $userMailData);
        }
    }

    #[\Override]
    public function countObjects()
    {
        $this->conditions = new PreparedStatementConditionBuilder();
        if ($this->mailData['action'] === '') {
            $this->conditions->add("user.userID IN (?)", [$this->mailData['userIDs']]);
        } else {
            $this->conditions->add("user.emailConfirmed IS NULL");
            $this->conditions->add("user.banned = ?", [0]);

            if ($this->mailData['action'] === 'group') {
                $this->conditions->add(
                    "user.userID IN (
                        SELECT  userID
                        FROM    wcf1_user_to_group
                        WHERE   groupID IN (?)
                    )",
                    [$this->mailData['groupIDs']]
                );
            }
        }

        $sql = "SELECT  COUNT(*)
                FROM    wcf1_user user
                " . $this->conditions;
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute($this->conditions->getParameters());

        $this->count = $statement->fetchSingleColumn();
    }

    #[\Override]
    public function getProgress()
    {
        $progress = parent::getProgress();

        if ($progress === 100) {
            // clear session
            $userMailData = WCF::getSession()->getVar('userMailData');
            unset($userMailData[$this->parameters['mailID']]);
            WCF::getSession()->register('userMailData', $userMailData);
        }

        return $progress;
    }

    #[\Override]
    public function execute()
    {
        $sql = "SELECT      user_option.*, user.*
                FROM        wcf1_user user
                LEFT JOIN   wcf1_user_option_value user_option
                ON          user_option.userID = user.userID
                " . $this->conditions . "
                ORDER BY    user.userID";
        $statement = WCF::getDB()->prepare($sql, $this->limit, $this->limit * $this->loopCount);
        $statement->execute($this->conditions->getParameters());

        $fromName = $this->mailData['fromName'] ?? '';

        new SendMailToUsers(
            $statement->fetchObjects(User::class),
            new Mailbox($this->mailData['from'], $fromName !== '' ? $fromName : null),
            $this->mailData['subject'],
            $this->mailData['text'],
            $this->mailData['enableHTML'] !== 0,
            $this->mailData['message-id'],
        )();
    }

    #[\Override]
    public function getProceedURL()
    {
        return LinkHandler::getInstance()->getControllerLink(UserListPage::class);
    }
}
