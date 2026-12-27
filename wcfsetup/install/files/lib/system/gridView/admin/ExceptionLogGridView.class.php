<?php

namespace wcf\system\gridView\admin;

use wcf\data\DatabaseObject;
use wcf\data\DatabaseObjectList;
use wcf\event\gridView\admin\ExceptionLogGridViewInitialized;
use wcf\system\endpoint\RequiresAcpAuthentication;
use wcf\system\gridView\AbstractGridView;
use wcf\system\Regex;
use wcf\system\gridView\GridViewColumn;
use wcf\system\gridView\GridViewRowLink;
use wcf\system\gridView\renderer\TimeColumnRenderer;
use wcf\system\view\filter\SelectFilter;
use wcf\system\view\filter\TextFilter;
use wcf\system\WCF;
use wcf\util\DirectoryUtil;
use wcf\util\ExceptionLogUtil;

/**
 * Grid view for the exception log.
 *
 * @author      Marcel Werk
 * @copyright   2001-2024 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.2
 *
 * @extends AbstractGridView<DatabaseObject, DatabaseObjectList>
 */
#[RequiresAcpAuthentication]
final class ExceptionLogGridView extends AbstractGridView
{
    /**
     * @var array<string, string>
     */
    private array $availableLogFiles;

    public function __construct(bool $applyDefaultFilter = false)
    {
        $this->addColumns([
            GridViewColumn::for('message')
                ->label('wcf.acp.exceptionLog.exception.message')
                ->sortable()
                ->titleColumn(),
            GridViewColumn::for('exceptionID')
                ->label('wcf.acp.exceptionLog.search.exceptionID')
                ->filter(TextFilter::class)
                ->sortable(),
            GridViewColumn::for('date')
                ->label('wcf.acp.exceptionLog.exception.date')
                ->sortable(defaultSortOrder: 'DESC')
                ->renderer(new TimeColumnRenderer()),
        ]);

        $this->addAvailableFilters([
            new SelectFilter(
                $this->getAvailableLogFiles(),
                'logFile',
                'wcf.acp.exceptionLog.search.logFile',
                labelLanguageItems: false
            ),
        ]);
        $this->addRowLink(new GridViewRowLink(cssClass: 'jsExceptionLogEntry'));
        $this->setDefaultSortField('date');
        $this->setDefaultSortOrder('DESC');

        if ($applyDefaultFilter && $this->getDefaultLogFile() !== null) {
            $this->setActiveFilters([
                'logFile' => $this->getDefaultLogFile(),
            ]);
        }
    }

    #[\Override]
    public function isAccessible(): bool
    {
        return WCF::getSession()->hasPermission('admin.management.canViewLog');
    }

    /**
     * @return array<string, DatabaseObject>
     */
    protected function loadDataSource(): array
    {
        $exceptionID = $this->getActiveFilters()['exceptionID'] ?? '';
        if ($exceptionID !== '') {
            $contents = $logFile = '';
            foreach ($this->getAvailableLogFiles() as $logFile) {
                $contents = \file_get_contents(\WCF_DIR . $logFile);

                if (\str_contains($contents, '<<<<<<<<' . $exceptionID . '<<<<')) {
                    break;
                }

                $contents = '';
            }

            if ($contents === '') {
                return [];
            }

            $exceptions = ExceptionLogUtil::splitLog($contents);
            $parsedExceptions = [];

            foreach ($exceptions as $key => $val) {
                if ($key !== $exceptionID) {
                    continue;
                }

                $parsed = ExceptionLogUtil::parseException($val);

                $parsedExceptions[$key] = $this->createObject([
                    'exceptionID' => $key,
                    'message' => $parsed['message'],
                    'date' => $parsed['date'],
                    'logFile' => $logFile,
                ]);
            }

            return $parsedExceptions;
        }

        $logFile = $this->getActiveFilters()['logFile'] ?? '';
        if ($logFile !== '') {
            // `applyFilters()` is a no-op in this grid view, therefore the value of
            // this filter has not been validated by `SelectFilter::applyFilter()`.
            if (!isset($this->getAvailableLogFiles()[$logFile])) {
                return [];
            }

            $contents = \file_get_contents(\WCF_DIR . $logFile);
            $exceptions = ExceptionLogUtil::splitLog($contents);
            $parsedExceptions = [];

            foreach ($exceptions as $key => $val) {
                $parsed = ExceptionLogUtil::parseException($val);

                $parsedExceptions[$key] = $this->createObject([
                    'exceptionID' => $key,
                    'message' => $parsed['message'],
                    'date' => $parsed['date'],
                    'logFile' => $logFile,
                ]);
            }

            return $parsedExceptions;
        }

        return [];
    }

    /**
     * @param array{exceptionID: string, message: string, date: string, logFile: string} $data
     */
    private function createObject(array $data): DatabaseObject
    {
        return new class(null, $data) extends DatabaseObject {
            protected static $databaseTableIndexName = 'exceptionID';
        };
    }

    #[\Override]
    public function getRows(): array
    {
        if (!isset($this->objects)) {
            $this->getObjectList();
        }

        return $this->objects;
    }

    #[\Override]
    public function countRows(): int
    {
        if (!isset($this->objectCount)) {
            $this->getObjectList();
        }

        return $this->objectCount;
    }

    #[\Override]
    protected function initObjectList(): void
    {
        $this->objectList = $this->createObjectList();
        $this->fireInitializedEvent();

        $objects = $this->loadDataSource();
        $this->objectCount = \count($objects);
        $this->validate();

        \uasort($objects, function (DatabaseObject $a, DatabaseObject $b) {
            if ($this->getSortOrder() === 'ASC') {
                return \strcmp($a->__get($this->getSortField()), $b->__get($this->getSortField()));
            } else {
                return \strcmp($b->__get($this->getSortField()), $a->__get($this->getSortField()));
            }
        });
        $this->objects = \array_slice($objects, ($this->getPageNo() - 1) * $this->getRowsPerPage(), $this->getRowsPerPage());
    }

    #[\Override]
    protected function applyFilters(): void
    {
        // Overwrite the default filtering, as this is already applied when the data is loaded.
    }

    /**
     * @return array<string, string>
     */
    private function getAvailableLogFiles(): array
    {
        if (!isset($this->availableLogFiles)) {
            $this->availableLogFiles = [];
            $fileNameRegex = new Regex('(?:^|/)\d{4}-\d{2}-\d{2}\.txt$');
            $logFiles = DirectoryUtil::getInstance(\WCF_DIR . 'log/', false)->getFiles(\SORT_DESC, $fileNameRegex);
            foreach ($logFiles as $logFile) {
                $this->availableLogFiles['log/' . $logFile] = 'log/' . $logFile;
            }
        }

        return $this->availableLogFiles;
    }

    private function getDefaultLogFile(): ?string
    {
        return \array_key_first($this->getAvailableLogFiles());
    }

    #[\Override]
    protected function getInitializedEvent(): ExceptionLogGridViewInitialized
    {
        return new ExceptionLogGridViewInitialized($this);
    }

    /**
     * @return DatabaseObjectList<DatabaseObject>
     */
    #[\Override]
    protected function createObjectList(): DatabaseObjectList
    {
        return new class extends DatabaseObjectList {};
    }
}
