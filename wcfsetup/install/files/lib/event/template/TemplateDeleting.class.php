<?php

namespace wcf\event\template;

use wcf\data\template\Template;
use wcf\event\IPsr14Event;

/**
 * Indicates that a template is about to be deleted.
 * Fired before any data is removed, allowing the cleanup of linked data.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class TemplateDeleting implements IPsr14Event
{
    public function __construct(
        public readonly Template $template,
    ) {}
}
