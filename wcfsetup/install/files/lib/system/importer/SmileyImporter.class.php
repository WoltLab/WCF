<?php

namespace wcf\system\importer;

use wcf\data\smiley\Smiley;
use wcf\data\smiley\SmileyBuilder;
use wcf\system\l10n\L10nStorage;
use wcf\system\WCF;
use wcf\util\StringUtil;

/**
 * Imports smilies.
 *
 * @author  Tim Duesterhus, Marcel Werk
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */
class SmileyImporter extends AbstractImporter
{
    /**
     * @inheritDoc
     */
    protected $className = Smiley::class;

    /**
     * known smiley codes
     * @var string[]
     */
    public $knownCodes = [];

    /**
     * Reads out known smiley codes.
     */
    public function __construct()
    {
        $sql = "SELECT  smileyID, smileyCode, aliases
                FROM    wcf1_smiley";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute();

        while ($row = $statement->fetchArray()) {
            $known = [];
            if (!empty($row['aliases'])) {
                $known = \explode("\n", $row['aliases']);
            }
            $known[] = $row['smileyCode'];

            foreach ($known as $smileyCode) {
                $this->knownCodes[\mb_strtolower($smileyCode)] = $row['smileyID'];
            }
        }
    }

    #[\Override]
    public function import(mixed $oldID, array $data, array $additionalData = [])
    {
        // copy smiley
        $data['smileyPath'] = 'images/smilies/' . \basename($additionalData['fileLocation']);
        if (!@\copy($additionalData['fileLocation'], \WCF_DIR . $data['smileyPath'])) {
            return 0;
        }

        // check smileycode
        if (isset($this->knownCodes[\mb_strtolower($data['smileyCode'])])) {
            return $this->knownCodes[\mb_strtolower($data['smileyCode'])];
        }

        // check aliases
        $aliases = [];
        if (!empty($data['aliases'])) {
            $aliases = \explode("\n", StringUtil::unifyNewlines($data['aliases']));
            foreach ($aliases as $key => $alias) {
                if (isset($this->knownCodes[\mb_strtolower($alias)])) {
                    unset($aliases[$key]);
                }
            }
        }

        // get category id
        if (!empty($data['categoryID'])) {
            $data['categoryID'] = ImportHandler::getInstance()
                ->getNewID('com.woltlab.wcf.smiley.category', $data['categoryID']);
        }

        // save smiley
        $title = Smiley::getL10nDefinition()->truncateValue('smileyTitle', (string)($data['smileyTitle'] ?? ''));
        $builder = SmileyBuilder::forCreate()
            ->setPackageID(1)
            ->setSmileyTitle([L10nStorage::MONOLINGUAL => $title])
            ->setSmileyCode($data['smileyCode'])
            ->setAliases(\array_values($aliases))
            ->setSmileyPath($data['smileyPath']);

        $handledColumns = [
            'smileyID',
            'packageID',
            'smileyTitle',
            'smileyCode',
            'aliases',
            'smileyPath',
            'l10nIdentifier',
        ];
        foreach ($data as $key => $value) {
            if (\in_array($key, $handledColumns, true)) {
                continue;
            }
            if ($value !== null && !\is_string($value) && !\is_int($value) && !\is_float($value)) {
                continue;
            }

            $builder->setCustomProperty($key, $value);
        }

        $smiley = $builder->create();

        // add smileyCode + aliases to knownCodes
        $this->knownCodes[\mb_strtolower($data['smileyCode'])] = $smiley->smileyID;
        foreach ($aliases as $alias) {
            $this->knownCodes[\mb_strtolower($alias)] = $smiley->smileyID;
        }

        return $smiley->smileyID;
    }
}
