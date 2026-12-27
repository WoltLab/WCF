<?php

namespace wcf\system\gridView\admin;

use wcf\acp\form\UserEditForm;
use wcf\data\attachment\Attachment;
use wcf\data\attachment\AttachmentList;
use wcf\data\DatabaseObject;
use wcf\data\object\type\ObjectTypeCache;
use wcf\event\gridView\admin\AttachmentGridViewInitialized;
use wcf\system\endpoint\RequiresAcpAuthentication;
use wcf\system\file\processor\FileProcessor;
use wcf\system\gridView\AbstractGridView;
use wcf\system\gridView\GridViewColumn;
use wcf\system\gridView\GridViewRowLink;
use wcf\system\gridView\renderer\AbstractColumnRenderer;
use wcf\system\gridView\renderer\DefaultColumnRenderer;
use wcf\system\gridView\renderer\FilesizeColumnRenderer;
use wcf\system\gridView\renderer\ILinkColumnRenderer;
use wcf\system\gridView\renderer\NumberColumnRenderer;
use wcf\system\gridView\renderer\ObjectIdColumnRenderer;
use wcf\system\gridView\renderer\TimeColumnRenderer;
use wcf\system\gridView\renderer\TruncatedTextColumnRenderer;
use wcf\system\interaction\admin\AttachmentInteractions;
use wcf\system\interaction\bulk\admin\AttachmentBulkInteractions;
use wcf\system\request\LinkHandler;
use wcf\system\style\FontAwesomeIcon;
use wcf\system\view\filter\IntegerFilter;
use wcf\system\view\filter\ObjectIdFilter;
use wcf\system\view\filter\SelectFilter;
use wcf\system\view\filter\TextFilter;
use wcf\system\view\filter\TimeFilter;
use wcf\system\view\filter\UserFilter;
use wcf\system\WCF;
use wcf\util\StringUtil;

/**
 * Grid view for the list of attachments.
 *
 * @author      Olaf Braun
 * @copyright   2001-2025 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.2
 *
 * @extends AbstractGridView<Attachment, AttachmentList>
 */
#[RequiresAcpAuthentication]
final class AttachmentGridView extends AbstractGridView
{
    public function __construct()
    {
        $this->addColumns([
            GridViewColumn::for('fileID')
                ->label('wcf.global.objectID')
                ->renderer(new ObjectIdColumnRenderer())
                ->filter(ObjectIdFilter::class)
                ->sortable(),
            GridViewColumn::for('preview')
                ->label('wcf.attachment.preview')
                ->renderer(
                    new class extends AbstractColumnRenderer implements ILinkColumnRenderer {
                        #[\Override]
                        public function render(mixed $value, DatabaseObject $row): string
                        {
                            \assert($row instanceof Attachment);

                            $isImage = $row->isImage;
                            $link = StringUtil::encodeHTML($row->getLink());
                            $fancyBox = $isImage !== 0 ? ' data-type="image" data-fancybox="attachments" data-caption="' . StringUtil::encodeHTML($row->filename) . '"' : '';
                            if ($row->tinyThumbnailType !== '') {
                                $thumbnailLink = \sprintf(
                                    '<img src="%s" class="attachmentTinyThumbnail" alt="">',
                                    StringUtil::encodeHTML($row->getThumbnailLink('tiny'))
                                );
                            } else {
                                $thumbnailLink = FontAwesomeIcon::fromValues($row->getIconName())->toHtml(64);
                            }

                            return <<<HTML
                                <a href="{$link}"{$fancyBox}>
                                    {$thumbnailLink}
                                </a>
                                HTML;
                        }

                        #[\Override]
                        public function getClasses(): string
                        {
                            return 'gridView__column--image';
                        }
                    }
                ),
            GridViewColumn::for('filename')
                ->label('wcf.attachment.filename')
                ->titleColumn()
                ->filter(new TextFilter('filename', 'wcf.attachment.filename', 'file_table.filename'))
                ->unsafeDisableEncoding()
                ->renderer(new TruncatedTextColumnRenderer())
                ->sortable(sortByDatabaseColumn: 'file_table.filename'),
            GridViewColumn::for('container')
                ->label('wcf.acp.attachment.content')
                ->renderer(
                    new class extends DefaultColumnRenderer implements ILinkColumnRenderer {
                        #[\Override]
                        public function render(mixed $value, DatabaseObject $row): string
                        {
                            \assert($row instanceof Attachment);

                            $containerObject = $row->getContainerObject();
                            if ($containerObject === null) {
                                return '';
                            }

                            return \sprintf(
                                '<a href="%s">%s</a>',
                                StringUtil::encodeHTML($containerObject->getLink()),
                                StringUtil::encodeHTML($containerObject->getTitle())
                            );
                        }
                    }
                ),
            GridViewColumn::for('username')
                ->label('wcf.user.username')
                ->filter(new UserFilter('username', 'wcf.user.username', 'user_table.userID'))
                ->renderer(
                    new class extends AbstractColumnRenderer implements ILinkColumnRenderer {
                        #[\Override]
                        public function render(mixed $value, DatabaseObject $row): string
                        {
                            \assert($row instanceof Attachment);

                            if ($row->userID === null) {
                                return WCF::getLanguage()->get('wcf.user.guest');
                            }

                            if (WCF::getSession()->hasPermission('admin.user.canEditUser')) {
                                return \sprintf(
                                    '<a href="%s">%s</a>',
                                    StringUtil::encodeHTML(
                                        LinkHandler::getInstance()->getControllerLink(
                                            UserEditForm::class,
                                            [
                                                'id' => $row->userID,
                                            ]
                                        )
                                    ),
                                    StringUtil::encodeHTML($row->__get('username') ?? '')
                                );
                            } else {
                                return StringUtil::encodeHTML($row->__get('username') ?? '');
                            }
                        }
                    }
                )
                ->sortable(sortByDatabaseColumn: 'user_table.username'),
            GridViewColumn::for('uploadTime')
                ->label('wcf.attachment.uploadTime')
                ->renderer(new TimeColumnRenderer())
                ->filter(TimeFilter::class)
                ->sortable(defaultSortOrder: 'DESC'),
            GridViewColumn::for('downloads')
                ->label('wcf.attachment.downloads')
                ->filter(IntegerFilter::class)
                ->renderer(new NumberColumnRenderer())
                ->sortable(defaultSortOrder: 'DESC'),
            GridViewColumn::for('filesize')
                ->label('wcf.attachment.filesize')
                ->renderer(new FilesizeColumnRenderer())
                ->sortable(sortByDatabaseColumn: 'file_table.filesize', defaultSortOrder: 'DESC'),
            GridViewColumn::for('lastDownloadTime')
                ->label('wcf.attachment.lastDownloadTime')
                ->renderer(new TimeColumnRenderer())
                ->filter(TimeFilter::class)
                ->sortable(defaultSortOrder: 'DESC'),
        ]);

        $this->addAvailableFilters([
            new SelectFilter(
                $this->getAvailableFileTypes(),
                'fileType',
                'wcf.attachment.fileType',
                'file_table.mimeType',
                labelLanguageItems: false
            )
        ]);
        $interaction = new AttachmentInteractions();
        $this->setInteractionProvider($interaction);
        $this->setBulkInteractionProvider(new AttachmentBulkInteractions());
        $this->addRowLink(new GridViewRowLink(isLinkableObject: true));
        $this->setDefaultSortField('uploadTime');
        $this->setDefaultSortOrder('DESC');
    }

    /**
     * @return array<string, string>
     */
    private function getAvailableFileTypes(): array
    {
        $objectTypeIDs = $this->getAvailableObjectTypeIDs();
        if ($objectTypeIDs === []) {
            return [];
        }

        $objectType = FileProcessor::getInstance()->getObjectType('com.woltlab.wcf.attachment');
        \assert($objectType !== null);

        // Reading the files directly avoids scanning every attachment, at the
        // expense of including types only used by private or temporary
        // attachments. Grouping by the full index prefix instead of using
        // `DISTINCT` lets MySQL skip through the index.
        $sql = "SELECT    mimeType
                FROM      wcf1_file
                WHERE     objectTypeID = ?
                GROUP BY  objectTypeID, mimeType";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([$objectType->objectTypeID]);
        $fileTypes = $statement->fetchAll(\PDO::FETCH_COLUMN);

        \sort($fileTypes);

        return \array_combine($fileTypes, $fileTypes);
    }

    #[\Override]
    public function isAccessible(): bool
    {
        return WCF::getSession()->hasPermission('admin.attachment.canManageAttachment');
    }

    #[\Override]
    protected function createObjectList(): AttachmentList
    {
        $list = new AttachmentList();
        $list->sqlSelects = 'user_table.username';

        $join = "LEFT JOIN   wcf1_user user_table
                 ON          user_table.userID = attachment.userID
                 LEFT JOIN   wcf1_file file_table
                 ON          file_table.fileID = attachment.fileID";
        $list->sqlJoins = $join;
        $list->sqlConditionJoins = $join;

        $objectTypeIDs = $this->getAvailableObjectTypeIDs();
        if ($objectTypeIDs !== []) {
            $list->getConditionBuilder()->add('attachment.objectTypeID IN (?)', [$objectTypeIDs]);
        } else {
            $list->getConditionBuilder()->add('1=0');
        }
        $list->getConditionBuilder()->add('attachment.tmpHash = ?', ['']);

        return $list;
    }

    #[\Override]
    protected function applyFilters(): void
    {
        parent::applyFilters();

        // The joins only serve the filter conditions, a left join on the
        // primary key never changes the number of rows. MySQL does not
        // eliminate them on its own and looks up every single row instead.
        if ($this->getActiveFilters() === []) {
            $this->objectList->sqlConditionJoins = '';
        }
    }

    #[\Override]
    protected function getInitializedEvent(): AttachmentGridViewInitialized
    {
        return new AttachmentGridViewInitialized($this);
    }

    /**
     * @return list<int>
     */
    private function getAvailableObjectTypeIDs(): array
    {
        $objectTypeIDs = [];
        foreach (ObjectTypeCache::getInstance()->getObjectTypes('com.woltlab.wcf.attachment.objectType') as $objectType) {
            if ($objectType->private !== '1') {
                $objectTypeIDs[] = $objectType->objectTypeID;
            }
        }

        return $objectTypeIDs;
    }
}
