/**
 * Handles the JavaScript part of the devtools project pip entry list.
 *
 * @author  Matthias Schmidt, Alexander Ebert
 * @copyright  2001-2026 WoltLab GmbH
 * @license  GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */

import { deletePipEntry } from "WoltLabSuite/Core/Api/Devtools/Projects/DeletePipEntry";
import { confirmationFactory } from "WoltLabSuite/Core/Component/Confirmation";
import { showDefaultSuccessSnackbar } from "WoltLabSuite/Core/Component/Snackbar";
import { promiseMutex } from "WoltLabSuite/Core/Helper/PromiseMutex";
import { getPhrase } from "WoltLabSuite/Core/Language";

type Options = {
  projectId: number;
  pluginName: string;
  entryType: string | null;
  supportsDeleteInstruction: boolean;
};

type Confirmation = {
  result: boolean;
  addDeleteInstruction: boolean;
};

async function confirmDelete(supportsDeleteInstruction: boolean): Promise<Confirmation> {
  const confirmation = confirmationFactory()
    .custom(getPhrase("wcf.acp.devtools.project.pip.entry.delete.confirmMessage"))
    .asDangerous()
    .withPrimaryLabel(getPhrase("wcf.dialog.button.primary.delete"));

  if (!supportsDeleteInstruction) {
    return {
      result: await confirmation.withoutMessage(),
      addDeleteInstruction: false,
    };
  }

  const { result, dialog } = await confirmation.withFormElements((dialog) => {
    dialog.content.innerHTML = `
      <dl>
        <dt></dt>
        <dd>
          <label>
            <input type="checkbox" name="addDeleteInstruction" checked>
            ${getPhrase("wcf.acp.devtools.project.pip.entry.delete.addDeleteInstruction")}
          </label>
          <small>${getPhrase("wcf.acp.devtools.project.pip.entry.delete.addDeleteInstruction.description")}</small>
        </dd>
      </dl>
    `;
  });

  return {
    result,
    addDeleteInstruction: dialog.content.querySelector<HTMLInputElement>('input[name="addDeleteInstruction"]')!.checked,
  };
}

async function deleteEntry(table: HTMLTableElement, row: HTMLTableRowElement, options: Options): Promise<void> {
  const { result, addDeleteInstruction } = await confirmDelete(options.supportsDeleteInstruction);
  if (!result) {
    return;
  }

  await deletePipEntry(
    options.projectId,
    options.pluginName,
    options.entryType,
    row.dataset.identifier!,
    addDeleteInstruction,
  );

  row.remove();

  showDefaultSuccessSnackbar();

  // The notice for an empty list is rendered by the server.
  if (table.tBodies[0].rows.length === 0) {
    window.location.reload();
  }
}

export function setup(tableId: string, options: Options): void {
  const table = document.getElementById(tableId) as HTMLTableElement;

  table.querySelectorAll<HTMLButtonElement>(".jsDeleteButton").forEach((button) => {
    button.addEventListener(
      "click",
      promiseMutex(() => deleteEntry(table, button.closest("tr")!, options)),
    );
  });
}
