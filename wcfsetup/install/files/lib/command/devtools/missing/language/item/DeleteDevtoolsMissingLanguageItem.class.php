<?php

namespace wcf\command\devtools\missing\language\item;

use wcf\data\devtools\missing\language\item\DevtoolsMissingLanguageItem;
use wcf\data\devtools\missing\language\item\DevtoolsMissingLanguageItemBuilder;

/**
 * Deletes a missing language item log entry.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class DeleteDevtoolsMissingLanguageItem
{
    public function __construct(
        private readonly DevtoolsMissingLanguageItem $logEntry,
    ) {}

    public function __invoke(): void
    {
        DevtoolsMissingLanguageItemBuilder::delete($this->logEntry);
    }
}
