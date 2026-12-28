<?php

namespace wcf\system\bulk\processing\user;

use wcf\acp\action\UserBulkProcessingExportAction;
use wcf\data\DatabaseObjectList;
use wcf\data\user\UserList;
use wcf\system\bulk\processing\IFormBuilderBulkProcessingAction;
use wcf\system\form\builder\IFormDocument;
use wcf\system\user\UserEmailAddressExporter;

/**
 * Bulk processing action implementation for exporting mail addresses of users.
 *
 * The file is not created by `executeAction()` but offered for download by
 * `UserBulkProcessingExportAction`.
 *
 * @author  Matthias Schmidt, Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @implements IFormBuilderBulkProcessingAction<UserList>
 * @see UserBulkProcessingExportAction
 */
class ExportMailAddressUserBulkProcessingAction extends AbstractUserBulkProcessingAction implements
    IFormBuilderBulkProcessingAction
{
    /**
     * type of the file the email addresses will be saved in (csv or xml)
     * @var 'csv'|'xml'
     */
    public $fileType = 'csv';

    /**
     * separates the exported email addresses
     * @var string
     */
    public $separator = ',';

    /**
     * encloses the exported email addresses
     * @var string
     */
    public $textSeparator = '"';

    #[\Override]
    public function executeAction(DatabaseObjectList $objectList)
    {
        throw new \LogicException('The export is offered for download.');
    }

    /**
     * @since 6.3
     */
    public function getExporter(): UserEmailAddressExporter
    {
        return new UserEmailAddressExporter($this->fileType, $this->separator, $this->textSeparator);
    }

    #[\Override]
    public function getFormNodes(): array
    {
        return UserEmailAddressExporter::getFormFields();
    }

    #[\Override]
    public function readFormData(IFormDocument $form): void
    {
        $this->fileType = $form->getFormField('fileType')->getSaveValue();
        $this->separator = (string)$form->getFormField('separator')->getSaveValue();
        $this->textSeparator = (string)$form->getFormField('textSeparator')->getSaveValue();
    }

    #[\Override]
    public function getObjectList()
    {
        $userList = parent::getObjectList();

        $userList->sqlOrderBy = 'user_table.email';

        return $userList;
    }

    #[\Override]
    public function getAdditionalParameters(): array
    {
        return [
            'fileType' => $this->fileType,
            'separator' => $this->separator,
            'textSeparator' => $this->textSeparator,
        ];
    }

    #[\Override]
    public function loadAdditionalParameters(array $data): void
    {
        $this->fileType = $data['fileType'];
        $this->separator = $data['separator'];
        $this->textSeparator = $data['textSeparator'];
    }
}
