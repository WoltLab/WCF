<?php

namespace wcf\command\bbcode;

use wcf\data\bbcode\BBCode;
use wcf\data\bbcode\BBCodeBuilder;
use wcf\event\bbcode\BBCodeUpdated;
use wcf\system\cache\builder\BBCodeCacheBuilder;
use wcf\system\event\EventHandler;

/**
 * Updates a bbcode.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class UpdateBBCode
{
    public function __construct(
        private readonly BBCodeBuilder $builder,
    ) {}

    public function __invoke(): BBCode
    {
        $bbcode = $this->builder->update();

        BBCodeCacheBuilder::getInstance()->reset();

        EventHandler::getInstance()->fire(new BBCodeUpdated(
            $bbcode,
            $this->builder
        ));

        return $bbcode;
    }
}
