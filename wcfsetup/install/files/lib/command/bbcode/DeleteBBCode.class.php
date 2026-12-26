<?php

namespace wcf\command\bbcode;

use wcf\data\bbcode\BBCode;
use wcf\data\bbcode\BBCodeBuilder;
use wcf\event\bbcode\BBCodeDeleted;
use wcf\event\bbcode\BBCodeDeleting;
use wcf\system\cache\builder\BBCodeCacheBuilder;
use wcf\system\event\EventHandler;

/**
 * Deletes a bbcode.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class DeleteBBCode
{
    public function __construct(
        private readonly BBCode $bbcode,
    ) {}

    public function __invoke(): void
    {
        EventHandler::getInstance()->fire(new BBCodeDeleting($this->bbcode));

        BBCodeBuilder::delete($this->bbcode);

        BBCodeCacheBuilder::getInstance()->reset();

        EventHandler::getInstance()->fire(new BBCodeDeleted($this->bbcode));
    }
}
