<?php

namespace wcf\system\bulk\processing;

use wcf\data\DatabaseObjectList;
use wcf\system\form\builder\IFormChildNode;
use wcf\system\form\builder\IFormDocument;

/**
 * Bulk processing action whose additional parameters are entered through nodes
 * of a form builder form instead of `getHTML()`, `readFormParameters()` and
 * `validate()`.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 *
 * @template TDatabaseObjectList of DatabaseObjectList
 * @extends IBulkProcessingAction<TDatabaseObjectList>
 */
interface IFormBuilderBulkProcessingAction extends IBulkProcessingAction
{
    /**
     * Returns the form nodes to enter the additional parameters. The nodes are
     * only available while the action is selected, their ids must be unique
     * among all actions of the same form.
     *
     * @return list<IFormChildNode>
     */
    public function getFormNodes(): array;

    /**
     * Reads the additional parameters from the successfully validated form.
     */
    public function readFormData(IFormDocument $form): void;
}
