<?php

namespace wcf\system\nonce;

use wcf\system\WCF;

/**
 * Records the random nonces of signed single-use tokens to reject their reuse.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class UsedNonce
{
    /**
     * Records the nonce as used until `$expires`, returns false if it was used before.
     *
     * The nonce must consist of 16 random bytes.
     */
    public static function markAsUsed(string $nonce, int $expires): bool
    {
        $sql = "INSERT IGNORE INTO  wcf1_used_nonce
                                    (nonce, expires)
                VALUES              (?, ?)";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([
            $nonce,
            $expires,
        ]);

        return $statement->getAffectedRows() === 1;
    }

    /**
     * Deletes the records of nonces whose token has expired.
     */
    public static function prune(): void
    {
        $sql = "DELETE FROM wcf1_used_nonce
                WHERE       expires < ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([\TIME_NOW]);
    }
}
