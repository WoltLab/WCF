<?php

namespace wcf\system\user\group\permission;

use wcf\data\user\group\option\UserGroupOption;

/**
 * Represents the effective value of a user group option for a single user
 * including the user groups the value originates from.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class UserPermission
{
    /**
     * @param list<int> $sourceGroupIDs
     */
    public function __construct(
        public readonly UserGroupOption $option,
        public readonly mixed $value,
        public readonly bool $isNever,
        public readonly array $sourceGroupIDs,
        public readonly bool $isOwnerLocked,
    ) {}
}
