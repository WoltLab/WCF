/**
 * Shows an error message provided by the server that is meant for the user.
 *
 * @author Alexander Ebert
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 */

import { dialogFactory } from "WoltLabSuite/Core/Component/Dialog";
import { getPhrase } from "WoltLabSuite/Core/Language";

export function showErrorMessage(message: string): void {
  const content = document.createElement("p");
  content.textContent = message;

  dialogFactory().fromElement(content).asAlert().show(getPhrase("wcf.global.error.title"));
}
