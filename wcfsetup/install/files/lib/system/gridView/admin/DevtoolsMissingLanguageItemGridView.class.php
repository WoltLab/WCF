<?php

namespace wcf\system\gridView\admin;

use wcf\data\DatabaseObject;
use wcf\data\devtools\missing\language\item\DevtoolsMissingLanguageItem;
use wcf\data\devtools\missing\language\item\DevtoolsMissingLanguageItemList;
use wcf\system\endpoint\RequiresAcpAuthentication;
use wcf\system\gridView\AbstractGridView;
use wcf\system\gridView\GridViewColumn;
use wcf\system\gridView\renderer\DefaultColumnRenderer;
use wcf\system\gridView\renderer\ObjectIdColumnRenderer;
use wcf\system\gridView\renderer\TimeColumnRenderer;
use wcf\system\interaction\AbstractInteraction;
use wcf\system\interaction\admin\DevtoolsMissingLanguageItemInteractions;
use wcf\system\interaction\IInteraction;
use wcf\system\language\LanguageFactory;
use wcf\system\style\FontAwesomeIcon;
use wcf\system\view\filter\SelectFilter;
use wcf\system\view\filter\TextFilter;
use wcf\system\view\filter\TimeFilter;
use wcf\system\WCF;
use wcf\util\StringUtil;

/**
 * Grid view for the missing language item log.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 *
 * @extends AbstractGridView<DevtoolsMissingLanguageItem, DevtoolsMissingLanguageItemList>
 */
#[RequiresAcpAuthentication]
final class DevtoolsMissingLanguageItemGridView extends AbstractGridView
{
    public function __construct()
    {
        $this->addColumns([
            GridViewColumn::for('itemID')
                ->label('wcf.global.objectID')
                ->renderer(new ObjectIdColumnRenderer())
                ->sortable(),
            GridViewColumn::for('languageItem')
                ->label('wcf.acp.devtools.missingLanguageItem.languageItem')
                ->titleColumn()
                ->filter(TextFilter::class)
                ->sortable(),
            GridViewColumn::for('languageID')
                ->label('wcf.acp.devtools.missingLanguageItem.languageID')
                ->filter(new SelectFilter(
                    LanguageFactory::getInstance()->getLanguages(),
                    'languageID',
                    'wcf.acp.devtools.missingLanguageItem.languageID'
                ))
                ->renderer(
                    new class extends DefaultColumnRenderer {
                        #[\Override]
                        public function render(mixed $value, DatabaseObject $row): string
                        {
                            \assert($row instanceof DevtoolsMissingLanguageItem);

                            return StringUtil::encodeHTML((string)$row->getLanguage());
                        }
                    }
                )
                ->sortable(),
            GridViewColumn::for('lastTime')
                ->label('wcf.acp.devtools.missingLanguageItem.lastTime')
                ->filter(TimeFilter::class)
                ->renderer(new TimeColumnRenderer())
                ->sortable(defaultSortOrder: 'DESC'),
        ]);

        $this->addQuickInteraction($this->getShowStackTraceInteraction());
        $this->setInteractionProvider(new DevtoolsMissingLanguageItemInteractions());
        $this->setDefaultSortField('lastTime');
        $this->setDefaultSortOrder('DESC');
    }

    #[\Override]
    public function isAccessible(): bool
    {
        return \ENABLE_DEVELOPER_TOOLS !== 0
            && WCF::getSession()->hasPermission('admin.configuration.package.canInstallPackage');
    }

    #[\Override]
    protected function createObjectList(): DevtoolsMissingLanguageItemList
    {
        return new DevtoolsMissingLanguageItemList();
    }

    private function getShowStackTraceInteraction(): IInteraction
    {
        return new class('showStackTrace') extends AbstractInteraction {
            #[\Override]
            public function render(DatabaseObject $object): string
            {
                $label = StringUtil::encodeHTML(
                    WCF::getLanguage()->get('wcf.acp.devtools.missingLanguageItem.showStackTrace')
                );
                $icon = FontAwesomeIcon::fromValues('align-justify')->toHtml();

                return <<<HTML
                    <button type="button" class="jsStackTraceButton jsTooltip" title="{$label}">
                        {$icon}
                    </button>
                    HTML;
            }
        };
    }
}
