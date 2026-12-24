/**
 * Handles the actions of the missing language item log.
 *
 * @author  Matthias Schmidt, Alexander Ebert
 * @copyright 2001-2026 WoltLab GmbH
 * @license  GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 5.4
 */

import { clearMissingLanguageItems } from "WoltLabSuite/Core/Api/Devtools/MissingLanguageItems/ClearMissingLanguageItems";
import { deleteResolvedMissingLanguageItems } from "WoltLabSuite/Core/Api/Devtools/MissingLanguageItems/DeleteResolvedMissingLanguageItems";
import { renderStackTrace } from "WoltLabSuite/Core/Api/Devtools/MissingLanguageItems/RenderStackTrace";
import { confirmationFactory } from "WoltLabSuite/Core/Component/Confirmation";
import { dialogFactory } from "WoltLabSuite/Core/Component/Dialog";
import { showDefaultSuccessSnackbar } from "WoltLabSuite/Core/Component/Snackbar";
import { promiseMutex } from "WoltLabSuite/Core/Helper/PromiseMutex";
import { wheneverFirstSeen } from "WoltLabSuite/Core/Helper/Selector";
import { getPhrase } from "WoltLabSuite/Core/Language";

async function showStackTrace(button: HTMLElement): Promise<void> {
  const itemId = parseInt(button.closest("tr")!.dataset.objectId!);
  const { template } = await renderStackTrace(itemId);

  const dialog = dialogFactory().fromHtml(template).withoutControls();
  dialog.show(getPhrase("wcf.acp.devtools.missingLanguageItem.stackTrace"));
}

async function deleteEntries(confirmMessage: string, callback: () => Promise<void>): Promise<void> {
  const result = await confirmationFactory().custom(confirmMessage).withoutMessage();
  if (!result) {
    return;
  }

  await callback();

  showDefaultSuccessSnackbar().addEventListener("snackbar:close", () => {
    window.location.reload();
  });
}

export function setup(): void {
  wheneverFirstSeen(".jsStackTraceButton", (button) => {
    button.addEventListener(
      "click",
      promiseMutex(() => showStackTrace(button)),
    );
  });

  document.querySelector(".jsClearMissingLanguageItems")?.addEventListener(
    "click",
    promiseMutex(() =>
      deleteEntries(
        getPhrase("wcf.acp.devtools.missingLanguageItem.clearLog.confirmMessage"),
        clearMissingLanguageItems,
      ),
    ),
  );

  document.querySelector(".jsDeleteResolvedMissingLanguageItems")?.addEventListener(
    "click",
    promiseMutex(() =>
      deleteEntries(
        getPhrase("wcf.acp.devtools.missingLanguageItem.clearExistingLog.confirmMessage"),
        deleteResolvedMissingLanguageItems,
      ),
    ),
  );
}
