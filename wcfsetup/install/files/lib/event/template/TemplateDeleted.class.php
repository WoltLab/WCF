<?php

namespace wcf\event\template;

use wcf\data\template\Template;
use wcf\event\IPsr14Event;

/**
 * Indicates that a template has been deleted.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class TemplateDeleted implements IPsr14Event
{
    public function __construct(
        public readonly Template $template,
    ) {}
}
