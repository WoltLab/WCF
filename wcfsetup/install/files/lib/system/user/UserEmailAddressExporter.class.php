<?php

namespace wcf\system\user;

use Laminas\Diactoros\Stream;
use Psr\Http\Message\StreamInterface;
use wcf\data\user\User;
use wcf\system\form\builder\field\dependency\ValueFormFieldDependency;
use wcf\system\form\builder\field\RadioButtonFormField;
use wcf\system\form\builder\field\TextFormField;
use wcf\system\form\builder\IFormChildNode;
use wcf\util\StringUtil;

/**
 * Exports the usernames and email addresses of users as CSV or XML.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class UserEmailAddressExporter
{
    /**
     * @param 'csv'|'xml' $fileType
     */
    public function __construct(
        private readonly string $fileType,
        private readonly string $separator,
        private readonly string $textSeparator,
    ) {}

    public function getFilename(): string
    {
        return 'export.' . $this->fileType;
    }

    public function getMimeType(): string
    {
        return 'text/' . $this->fileType;
    }

    /**
     * @param iterable<User> $users
     */
    public function export(iterable $users): StreamInterface
    {
        // Exports can be large, `php://temp` moves the contents to the disk.
        $stream = new Stream('php://temp', 'wb+');

        if ($this->fileType === 'xml') {
            $this->writeXml($stream, $users);
        } else {
            $this->writeCsv($stream, $users);
        }

        $stream->rewind();

        return $stream;
    }

    /**
     * @param iterable<User> $users
     */
    private function writeCsv(StreamInterface $stream, iterable $users): void
    {
        foreach ($users as $user) {
            $stream->write(
                $this->escapeCsv($user->username) . $this->separator . $this->escapeCsv($user->email) . "\n"
            );
        }
    }

    private function escapeCsv(string $value): string
    {
        return $this->textSeparator
            . \str_replace($this->textSeparator, $this->textSeparator . $this->textSeparator, $value)
            . $this->textSeparator;
    }

    /**
     * @param iterable<User> $users
     */
    private function writeXml(StreamInterface $stream, iterable $users): void
    {
        $stream->write(<<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <users>

            XML);
        foreach ($users as $user) {
            $stream->write(\sprintf(
                "<user><username><![CDATA[%s]]></username><email><![CDATA[%s]]></email></user>\n",
                StringUtil::escapeCDATA($user->username),
                StringUtil::escapeCDATA($user->email)
            ));
        }
        $stream->write('</users>');
    }

    /**
     * Returns the form fields to enter the file type and the separators.
     *
     * @return list<IFormChildNode>
     */
    public static function getFormFields(): array
    {
        return [
            RadioButtonFormField::create('fileType')
                ->label('wcf.acp.user.exportEmailAddress.fileType')
                ->addClass('floated')
                ->phraseChoices([
                    'csv' => 'wcf.acp.user.exportEmailAddress.fileType.csv',
                    'xml' => 'wcf.acp.user.exportEmailAddress.fileType.xml',
                ])
                ->value('csv')
                ->required(),
            TextFormField::create('separator')
                ->label('wcf.acp.user.exportEmailAddress.separator')
                ->value(',')
                ->addDependency(
                    ValueFormFieldDependency::create('fileType')
                        ->fieldId('fileType')
                        ->values(['csv'])
                ),
            TextFormField::create('textSeparator')
                ->label('wcf.acp.user.exportEmailAddress.textSeparator')
                ->value('"')
                ->addDependency(
                    ValueFormFieldDependency::create('fileType')
                        ->fieldId('fileType')
                        ->values(['csv'])
                ),
        ];
    }
}
