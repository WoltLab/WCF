<?php

namespace wcf\command\bbcode;

use wcf\data\bbcode\BBCode;
use wcf\data\bbcode\BBCodeBuilder;
use wcf\data\user\group\UserGroup;
use wcf\data\user\group\UserGroupEditor;
use wcf\event\bbcode\BBCodeCreated;
use wcf\system\cache\builder\BBCodeCacheBuilder;
use wcf\system\database\util\PreparedStatementConditionBuilder;
use wcf\system\event\EventHandler;
use wcf\system\WCF;

/**
 * Creates a bbcode.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class CreateBBCode
{
    public function __construct(
        private readonly BBCodeBuilder $builder,
    ) {}

    public function __invoke(): BBCode
    {
        $bbcode = $this->builder->create();

        $this->disallowForEveryone($bbcode);

        BBCodeCacheBuilder::getInstance()->reset();

        EventHandler::getInstance()->fire(new BBCodeCreated(
            $bbcode,
            $this->builder
        ));

        return $bbcode;
    }

    /**
     * Adds the bbcode to the disallowed bbcodes of the group "Everyone".
     *
     * A bbcode is only disallowed if all groups of a user disallow it. It thus
     * remains available to all users, but can be restricted by disallowing it
     * for a single other group.
     */
    private function disallowForEveryone(BBCode $bbcode): void
    {
        $sql = "SELECT  optionID
                FROM    wcf1_user_group_option
                WHERE   optionType = ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute(['BBCodeSelect']);
        $optionIDs = $statement->fetchAll(\PDO::FETCH_COLUMN);

        if ($optionIDs === []) {
            return;
        }

        $conditionBuilder = new PreparedStatementConditionBuilder();
        $conditionBuilder->add("optionID IN (?)", [$optionIDs]);
        $conditionBuilder->add("groupID IN (?)", [UserGroup::getGroupIDsByType([UserGroup::EVERYONE])]);
        $conditionBuilder->add("optionValue <> ?", ['all']);

        $sql = "SELECT  *
                FROM    wcf1_user_group_option_value
                " . $conditionBuilder;
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute($conditionBuilder->getParameters());
        $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);

        $sql = "UPDATE  wcf1_user_group_option_value
                SET     optionValue = ?
                WHERE   optionID = ?
                    AND groupID = ?";
        $updateStatement = WCF::getDB()->prepare($sql);

        WCF::getDB()->beginTransaction();
        $committed = false;
        try {
            foreach ($rows as $row) {
                $updateStatement->execute([
                    $row['optionValue'] !== ''
                        ? $row['optionValue'] . ',' . $bbcode->bbcodeTag
                        : $bbcode->bbcodeTag,
                    $row['optionID'],
                    $row['groupID'],
                ]);
            }
            WCF::getDB()->commitTransaction();
            $committed = true;
        } finally {
            if (!$committed) {
                WCF::getDB()->rollBackTransaction();
            }
        }

        UserGroupEditor::resetCache();
    }
}
