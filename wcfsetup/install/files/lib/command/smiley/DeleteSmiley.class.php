<?php

namespace wcf\command\smiley;

use wcf\data\smiley\Smiley;
use wcf\data\smiley\SmileyBuilder;
use wcf\event\smiley\SmileyDeleted;
use wcf\event\smiley\SmileyDeleting;
use wcf\system\cache\builder\SmileyCacheBuilder;
use wcf\system\event\EventHandler;

/**
 * Deletes a smiley.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class DeleteSmiley
{
    public function __construct(
        private readonly Smiley $smiley,
    ) {}

    public function __invoke(): void
    {
        EventHandler::getInstance()->fire(new SmileyDeleting($this->smiley));

        SmileyBuilder::delete($this->smiley);

        SmileyCacheBuilder::getInstance()->reset();

        EventHandler::getInstance()->fire(new SmileyDeleted($this->smiley));
    }
}
