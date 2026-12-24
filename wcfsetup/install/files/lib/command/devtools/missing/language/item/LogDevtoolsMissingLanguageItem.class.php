<?php

namespace wcf\command\devtools\missing\language\item;

use wcf\data\language\Language;
use wcf\system\WCF;
use wcf\util\StringUtil;

/**
 * Logs a missing language item together with the current stack trace.
 *
 * An existing entry for the same language is updated.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class LogDevtoolsMissingLanguageItem
{
    public function __construct(
        private readonly Language $language,
        private readonly string $languageItem,
    ) {}

    public function __invoke(): void
    {
        $stackTrace = \json_encode($this->getStackTrace(), \JSON_THROW_ON_ERROR);

        // Pages can request the same missing language item many times and in
        // parallel, a single query avoids a race condition and extra queries.
        $sql = "INSERT INTO             wcf1_devtools_missing_language_item
                                        (languageID, languageItem, lastTime, stackTrace)
                VALUES                  (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE lastTime = VALUES(lastTime),
                                        stackTrace = VALUES(stackTrace)";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([
            $this->language->languageID,
            \mb_substr($this->languageItem, 0, 191),
            \TIME_NOW,
            $stackTrace,
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function getStackTrace(): array
    {
        $stackTrace = [];
        foreach (\wcf\functions\exception\sanitizeStacktrace(new \Exception(), true) as $item) {
            $item['args'] = \implode(', ', \array_map($this->formatArgument(...), $item['args']));

            $stackTrace[] = $item;
        }

        return $stackTrace;
    }

    /**
     * Returns the argument as HTML, the template
     * `shared_devtoolsMissingLanguageItemStackTrace` outputs it as is.
     */
    private function formatArgument(mixed $argument): string
    {
        return match (\gettype($argument)) {
            'integer', 'double' => (string)$argument,
            'NULL' => 'null',
            'string' => "'" . StringUtil::encodeHTML(\addcslashes(StringUtil::truncate($argument), "\\'\n\r\t")) . "'",
            'boolean' => $argument ? 'true' : 'false',
            'array' => $this->formatArray($argument),
            'object' => $argument instanceof \UnitEnum ? $argument::class . '::' . $argument->name : $argument::class,
            'resource' => 'resource(' . \get_resource_type($argument) . ')',
            'resource (closed)' => 'resource (closed)',
        };
    }

    /**
     * @param array<array-key, mixed> $array
     */
    private function formatArray(array $array): string
    {
        $keys = \array_keys($array);
        if (\count($keys) > 5) {
            return "[ " . \count($keys) . " items ]";
        }

        return '[ ' . \implode(', ', \array_map(
            static fn(int|string $key) => StringUtil::encodeHTML((string)$key) . ' => ',
            $keys
        )) . ']';
    }
}
