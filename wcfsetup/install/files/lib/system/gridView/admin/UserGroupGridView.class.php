<?php

namespace wcf\system\gridView\admin;

use wcf\acp\form\UserGroupEditForm;
use wcf\acp\page\UserListPage;
use wcf\data\DatabaseObject;
use wcf\data\user\group\I18nUserGroupList;
use wcf\data\user\group\UserGroup;
use wcf\event\gridView\admin\UserGroupGridViewInitialized;
use wcf\system\endpoint\RequiresAcpAuthentication;
use wcf\system\gridView\AbstractGridView;
use wcf\system\gridView\GridViewColumn;
use wcf\system\gridView\GridViewRowLink;
use wcf\system\gridView\renderer\ILinkColumnRenderer;
use wcf\system\gridView\renderer\NumberColumnRenderer;
use wcf\system\gridView\renderer\ObjectIdColumnRenderer;
use wcf\system\gridView\renderer\PhraseColumnRenderer;
use wcf\system\interaction\admin\UserGroupInteractions;
use wcf\system\interaction\Divider;
use wcf\system\interaction\EditInteraction;
use wcf\system\request\LinkHandler;
use wcf\system\view\filter\I18nTextFilter;
use wcf\system\view\filter\IntegerFilter;
use wcf\system\WCF;
use wcf\util\StringUtil;

/**
 * Grid view for the list of user groups.
 *
 * @author      Olaf Braun
 * @copyright   2001-2025 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.2
 *
 * @extends AbstractGridView<UserGroup, I18nUserGroupList>
 */
#[RequiresAcpAuthentication]
final class UserGroupGridView extends AbstractGridView
{
    public function __construct()
    {
        $this->addColumns([
            GridViewColumn::for("groupID")
                ->label("wcf.global.objectID")
                ->renderer(new ObjectIdColumnRenderer())
                ->sortable(),
            GridViewColumn::for("groupName")
                ->label("wcf.global.name")
                ->titleColumn()
                ->filter(I18nTextFilter::class)
                ->renderer(
                    new class extends PhraseColumnRenderer {
                        #[\Override]
                        public function render(mixed $value, DatabaseObject $row): string
                        {
                            $renderedValue = parent::render($value, $row);

                            \assert($row instanceof UserGroup);

                            if ($row->isOwner()) {
                                $title = WCF::getLanguage()->get("wcf.acp.group.type.owner");
                                $renderedValue .= <<<HTML
                                    <span title="{$title}">
                                        <fa-icon name="shield-halved"></fa-icon>
                                    </span>
                                HTML;
                            }

                            return $renderedValue;
                        }
                    }
                )
                ->sortable(sortByDatabaseColumn: "groupNameI18n"),
            GridViewColumn::for("members")
                ->label("wcf.acp.group.members")
                ->renderer(
                    new class extends NumberColumnRenderer implements ILinkColumnRenderer {
                        #[\Override]
                        public function render(mixed $value, DatabaseObject $row): string
                        {
                            \assert($row instanceof UserGroup);

                            // The user list can only filter by accessible groups other than
                            // the "Everyone" and the "Guests" group.
                            if ($row->groupType === 1 || $row->groupType === 2 || !$row->isAccessible()) {
                                return parent::render($value, $row);
                            }

                            return \sprintf(
                                '<a class="jsTooltip" title="%s" href="%s">%s</a>',
                                WCF::getLanguage()->get("wcf.acp.group.showMembers"),
                                StringUtil::encodeHTML(LinkHandler::getInstance()->getControllerLink(
                                    UserListPage::class,
                                    ["filters" => ["groupID" => $row->groupID]]
                                )),
                                parent::render($value, $row)
                            );
                        }
                    }
                )
                ->filter(new IntegerFilter('members', 'wcf.acp.group.members', $this->subSelectMembers()))
                ->sortable(sortByDatabaseColumn: $this->subSelectMembers(), defaultSortOrder: 'DESC'),
            GridViewColumn::for("priority")
                ->label("wcf.acp.group.priority")
                ->filter(IntegerFilter::class)
                ->renderer(new NumberColumnRenderer())
                ->sortable(),
        ]);

        $provider = new UserGroupInteractions();
        $provider->prependInteractions([
            new EditInteraction(UserGroupEditForm::class, static fn(UserGroup $group) => $group->isEditable()),
            new Divider(),
        ]);
        $this->setInteractionProvider($provider);

        $this->addRowLink(new GridViewRowLink(
            UserGroupEditForm::class,
            isAvailableCallback: static fn(UserGroup $group) => $group->isEditable()
        ));
        $this->setDefaultSortField("groupName");
    }

    private function subSelectMembers(): string
    {
        return "(
            SELECT  COUNT(*)
            FROM    wcf1_user_to_group
            WHERE   groupID = user_group.groupID
        )";
    }

    #[\Override]
    protected function createObjectList(): I18nUserGroupList
    {
        $list = new I18nUserGroupList();

        if ($list->sqlSelects !== '') {
            $list->sqlSelects .= ", ";
        }
        $list->sqlSelects .= $this->subSelectMembers() . " AS members";

        return $list;
    }

    #[\Override]
    protected function getInitializedEvent(): UserGroupGridViewInitialized
    {
        return new UserGroupGridViewInitialized($this);
    }

    #[\Override]
    public function isAccessible(): bool
    {
        return WCF::getSession()->hasPermission('admin.user.canEditGroup')
            || WCF::getSession()->hasPermission('admin.user.canDeleteGroup');
    }
}
