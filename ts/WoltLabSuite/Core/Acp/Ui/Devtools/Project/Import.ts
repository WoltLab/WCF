/**
 * Provides a dialog to import all packages within a directory as projects.
 *
 * @author Alexander Ebert
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 */

import { dialogFactory } from "WoltLabSuite/Core/Component/Dialog";
import { showSuccessSnackbar } from "WoltLabSuite/Core/Component/Snackbar";
import { promiseMutex } from "WoltLabSuite/Core/Helper/PromiseMutex";

type Response = {
  message: string;
};

async function showDialog(endpoint: string): Promise<void> {
  const { ok, result } = await dialogFactory().usingFormBuilder().fromEndpoint<Response>(endpoint);
  if (!ok) {
    return;
  }

  showSuccessSnackbar(result.message).addEventListener("snackbar:close", () => {
    window.location.reload();
  });
}

export function setup(): void {
  const button = document.querySelector<HTMLButtonElement>(".jsDevtoolsProjectImport")!;
  button.addEventListener(
    "click",
    promiseMutex(() => showDialog(button.dataset.endpoint!)),
  );
}
