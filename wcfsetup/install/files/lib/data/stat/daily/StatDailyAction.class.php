<?php

namespace wcf\data\stat\daily;

use wcf\data\AbstractDatabaseObjectAction;
use wcf\data\object\type\ObjectTypeCache;
use wcf\system\database\util\PreparedStatementConditionBuilder;
use wcf\system\exception\UserInputException;
use wcf\system\stat\IStatDailyHandler;
use wcf\system\WCF;

/**
 * Executes statistic-related actions.
 *
 * @author  Marcel Werk
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @deprecated 6.3 Use `StatDailyBuilder` instead.
 *
 * @extends AbstractDatabaseObjectAction<StatDaily, StatDailyEditor>
 */
class StatDailyAction extends AbstractDatabaseObjectAction
{
    /**
     * @inheritDoc
     */
    protected $className = StatDailyEditor::class;

    /**
     * Validates the getData action.
     *
     * @return void
     * @deprecated 6.3 use the `GET /core/stats` endpoint instead.
     */
    public function validateGetData()
    {
        WCF::getSession()->checkPermissions(['admin.management.canViewLog']);

        // validate start date
        if (
            empty($this->parameters['startDate']) || !\preg_match(
                '/^\d{4}\-\d{2}\-\d{2}$/',
                $this->parameters['startDate']
            )
        ) {
            throw new UserInputException('startDate');
        }

        // validate end date
        if (
            empty($this->parameters['endDate']) || !\preg_match(
                '/^\d{4}\-\d{2}\-\d{2}$/',
                $this->parameters['endDate']
            )
        ) {
            throw new UserInputException('endDate');
        }

        // validate object types
        if (empty($this->parameters['objectTypeIDs']) || !\is_array($this->parameters['objectTypeIDs'])) {
            throw new UserInputException('objectTypeIDs');
        }
        foreach ($this->parameters['objectTypeIDs'] as $objectTypeID) {
            $objectType = ObjectTypeCache::getInstance()->getObjectType($objectTypeID);
            if ($objectType === null) {
                throw new UserInputException('objectTypeIDs');
            }
        }

        // validate date grouping parameter
        if (empty($this->parameters['dateGrouping'])) {
            throw new UserInputException('objectTypeIDs');
        }
    }

    /**
     * Returns the stat data.
     *
     * @return array<int, array{
     *  label: string,
     *  data: list<array{0: int, 1: mixed}>
     * }>
     * @deprecated 6.3 use the `GET /core/stats` endpoint instead.
     */
    public function getData()
    {
        $data = [];
        $conditionBuilder = new PreparedStatementConditionBuilder();
        $conditionBuilder->add('objectTypeID IN (?)', [$this->parameters['objectTypeIDs']]);
        if ($this->parameters['endDate'] < $this->parameters['startDate']) {
            $conditionBuilder->add('date BETWEEN ? AND ?', [$this->parameters['endDate'], $this->parameters['startDate']]);
        } else {
            $conditionBuilder->add('date BETWEEN ? AND ?', [$this->parameters['startDate'], $this->parameters['endDate']]);
        }

        $limit = 0;
        if ($this->parameters['dateGrouping'] === 'yearly') {
            $sql = "SELECT      MIN(date) AS date, SUM(counter) AS counter, MAX(total) AS total, objectTypeID
                    FROM        wcf1_stat_daily
                    " . $conditionBuilder . "
                    GROUP BY    EXTRACT(YEAR FROM date), objectTypeID
                    ORDER BY    date";
        } elseif ($this->parameters['dateGrouping'] === 'monthly') {
            $sql = "SELECT      MIN(date) AS date, SUM(counter) AS counter, MAX(total) AS total, objectTypeID
                    FROM        wcf1_stat_daily
                    " . $conditionBuilder . "
                    GROUP BY    EXTRACT(YEAR_MONTH FROM date), objectTypeID
                    ORDER BY    date";
        } elseif ($this->parameters['dateGrouping'] === 'weekly') {
            $sql = "SELECT      MIN(date) AS date, SUM(counter) AS counter, MAX(total) AS total, objectTypeID
                    FROM        wcf1_stat_daily
                    " . $conditionBuilder . "
                    GROUP BY    EXTRACT(YEAR FROM date), EXTRACT(WEEK FROM date), objectTypeID
                    ORDER BY    date";
            $limit = 260;
        } else {
            $sql = "SELECT      *
                    FROM        wcf1_stat_daily
                    " . $conditionBuilder . "
                    ORDER BY    date";
            $limit = 365;
        }

        $statement = WCF::getDB()->prepare($sql, $limit);
        $statement->execute($conditionBuilder->getParameters());
        while ($row = $statement->fetchArray()) {
            $value = $row['counter'];
            if (!empty($this->parameters['value']) && $this->parameters['value'] === 'total') {
                $value = $row['total'];
            }

            $objectType = ObjectTypeCache::getInstance()->getObjectType($row['objectTypeID']);

            if (!isset($data[$row['objectTypeID']])) {
                $data[$row['objectTypeID']] = [
                    'label' => WCF::getLanguage()->get('wcf.acp.stat.' . $objectType->objectType),
                    'data' => [],
                ];
            }

            $processor = $objectType->getProcessor();
            \assert($processor instanceof IStatDailyHandler);

            $timestamp = \strtotime($row['date'] . ' UTC');
            \assert($timestamp !== false);

            $data[$row['objectTypeID']]['data'][] = [
                $timestamp,
                $processor->getFormattedCounter($value),
            ];
        }

        return $data;
    }
}
