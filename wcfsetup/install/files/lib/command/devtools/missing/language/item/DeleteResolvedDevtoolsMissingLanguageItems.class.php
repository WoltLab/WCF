<?php

namespace wcf\command\devtools\missing\language\item;

use wcf\data\devtools\missing\language\item\DevtoolsMissingLanguageItemBuilder;

/**
 * Deletes the missing language item log entries whose language item exists by now.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class DeleteResolvedDevtoolsMissingLanguageItems
{
    public function __invoke(): void
    {
        DevtoolsMissingLanguageItemBuilder::clearResolved();
    }
}
