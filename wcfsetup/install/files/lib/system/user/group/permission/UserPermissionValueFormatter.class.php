<?php

namespace wcf\system\user\group\permission;

use wcf\data\user\group\option\UserGroupOption;
use wcf\data\user\group\UserGroup;
use wcf\system\style\FontAwesomeIcon;
use wcf\system\WCF;
use wcf\util\ArrayUtil;
use wcf\util\FileUtil;
use wcf\util\StringUtil;

/**
 * Formats the value of a user group option for a read-only display.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class UserPermissionValueFormatter
{
    /**
     * Returns the HTML representation of the given value.
     */
    public function format(UserGroupOption $option, mixed $value, bool $isNever = false): string
    {
        return match ($option->optionType) {
            'boolean' => $this->formatBoolean($value, $isNever),
            'integer', 'inverseInteger' => $this->formatInteger($value),
            'infiniteInteger', 'infiniteInverseInteger' => (int)$value === -1
                ? WCF::getLanguage()->get('wcf.acp.user.permission.value.unlimited')
                : $this->formatInteger($value),
            'fileSize', 'uploadLimit' => StringUtil::encodeHTML(FileUtil::formatFilesize((int)$value)),
            'lineBreakSeparatedText', 'text', 'textarea' => $this->formatList(
                \explode("\n", StringUtil::unifyNewlines((string)$value))
            ),
            'userGroups' => $this->formatList($this->getGroupNames((string)$value)),
            'BBCodeSelect' => $this->formatList(\explode(',', (string)$value)),
            default => $this->formatString($value),
        };
    }

    private function formatBoolean(mixed $value, bool $isNever): string
    {
        // Matches the colors and icons of the boolean user group option type.
        [$color, $iconName, $languageItem] = match (true) {
            $isNever || (int)$value === -1 => ['yellow', 'ban', 'wcf.acp.option.type.boolean.never'],
            (int)$value === 1 => ['green', 'check', 'wcf.acp.option.type.boolean.yes'],
            default => ['red', 'xmark', 'wcf.acp.option.type.boolean.no'],
        };

        return \sprintf(
            '<span class="badge %s userPermission__boolean">%s <span>%s</span></span>',
            $color,
            FontAwesomeIcon::fromValues($iconName)->toHtml(),
            WCF::getLanguage()->get($languageItem)
        );
    }

    private function formatInteger(mixed $value): string
    {
        if ($this->isEmpty($value)) {
            return $this->formatEmpty();
        }

        return StringUtil::formatInteger((int)$value);
    }

    /**
     * @param list<string> $items
     */
    private function formatList(array $items): string
    {
        $items = ArrayUtil::trim($items);
        if ($items === []) {
            return $this->formatEmpty();
        }

        return \sprintf(
            '<ul class="userPermission__list">%s</ul>',
            \implode('', \array_map(
                static fn(string $item) => '<li>' . StringUtil::encodeHTML($item) . '</li>',
                $items
            ))
        );
    }

    private function formatString(mixed $value): string
    {
        if ($this->isEmpty($value)) {
            return $this->formatEmpty();
        }

        return StringUtil::encodeHTML((string)$value);
    }

    private function isEmpty(mixed $value): bool
    {
        return $value === false || $value === null || $value === '';
    }

    private function formatEmpty(): string
    {
        return \sprintf(
            '<span class="userPermission__empty">%s</span>',
            WCF::getLanguage()->get('wcf.acp.user.permission.value.empty')
        );
    }

    /**
     * @return list<string>
     */
    private function getGroupNames(string $value): array
    {
        $groups = UserGroup::getGroupsByIDs(ArrayUtil::toIntegerArray(\explode(',', $value)));

        return \array_values(\array_map(static fn(UserGroup $group) => $group->getName(), $groups));
    }
}
