<?php

namespace wcf\system\view\filter;

use wcf\util\HtmlString;

/**
 * Represents a group of filters that is displayed as a separate section in the filter dialog of a view.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class ViewFilterGroup
{
    /**
     * @param HtmlString|string|null $label language item or html string, `null` for the group of ungrouped filters
     * @param list<IViewFilter> $filters
     */
    public function __construct(
        public readonly string $id,
        public readonly HtmlString|string|null $label,
        public readonly array $filters,
    ) {}
}
