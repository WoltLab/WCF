<?php

namespace wcf\command\smiley;

use wcf\data\smiley\Smiley;
use wcf\data\smiley\SmileyBuilder;
use wcf\event\smiley\SmileyCreated;
use wcf\system\cache\builder\SmileyCacheBuilder;
use wcf\system\event\EventHandler;

/**
 * Creates a smiley.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class CreateSmiley
{
    public function __construct(
        private readonly SmileyBuilder $builder,
    ) {}

    public function __invoke(): Smiley
    {
        $smiley = $this->builder->create();

        SmileyCacheBuilder::getInstance()->reset();

        EventHandler::getInstance()->fire(new SmileyCreated(
            $smiley,
            $this->builder
        ));

        return $smiley;
    }
}
