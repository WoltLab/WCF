/**
 * Selects the content of one or more users in a dialog and removes it with
 * the `UserContentRemoveWorker`, optionally deleting the users afterwards.
 *
 * @author Marcel Werk
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 */

import AcpUiWorker from "WoltLabSuite/Core/Acp/Ui/Worker";
import { deleteObject } from "WoltLabSuite/Core/Api/DeleteObject";
import { dialogFactory } from "WoltLabSuite/Core/Component/Dialog";
import { showDefaultSuccessSnackbar, showProgressSnackbar } from "WoltLabSuite/Core/Component/Snackbar";
import { getPhrase } from "WoltLabSuite/Core/Language";

type Result = {
  userIDs: number[];
  contentProviders: string[];
  deleteUsers: boolean;
};

async function removeContent(endpoint: string): Promise<Result | undefined> {
  const { ok, result } = await dialogFactory().usingFormBuilder().fromEndpoint<Result>(endpoint);
  if (!ok) {
    return undefined;
  }

  return new Promise((resolve) => {
    new AcpUiWorker({
      dialogId: "removeContentWorker",
      dialogTitle: getPhrase("wcf.acp.content.removeContent"),
      className: "wcf\\system\\worker\\UserContentRemoveWorker",
      implicitContinue: true,
      parameters: {
        userIDs: result.userIDs,
        contentProvider: result.contentProviders,
      },
      callbackAbort: () => resolve(undefined),
      callbackSuccess: () => resolve(result),
    });
  });
}

async function deleteUser(userId: number): Promise<void> {
  (await deleteObject(`${window.WSC_RPC_API_URL}core/users/${userId}`)).unwrap();
}

export function setup(identifier: string, container: HTMLElement): void {
  container.addEventListener("interaction:execute", (event: CustomEvent<Record<string, string>>) => {
    if (event.detail.interaction !== identifier) {
      return;
    }

    const element = event.target as HTMLElement;
    void removeContent(event.detail.endpoint).then(async (result) => {
      if (result === undefined) {
        return;
      }

      if (result.deleteUsers) {
        await deleteUser(result.userIDs[0]);

        element.dispatchEvent(
          new CustomEvent("interaction:remove", {
            bubbles: true,
            detail: event.detail,
          }),
        );
      } else {
        // The activity points and the number of likes received may have changed.
        element.dispatchEvent(
          new CustomEvent("interaction:invalidate", {
            bubbles: true,
            detail: event.detail,
          }),
        );
      }

      showDefaultSuccessSnackbar();
    });
  });
}

export function setupBulk(identifier: string, container: HTMLElement): void {
  container.addEventListener("bulk-interaction", (event: CustomEvent<Record<string, string>>) => {
    if (event.detail.bulkInteraction !== identifier) {
      return;
    }

    const objectIds = JSON.parse(event.detail.objectIds) as number[];
    void removeContent(event.detail.endpoint).then(async (result) => {
      if (result === undefined) {
        return;
      }

      if (result.deleteUsers) {
        const snackbar = showProgressSnackbar(getPhrase("wcf.global.button.delete"), objectIds.length);

        for (let i = 0; i < objectIds.length; i++) {
          await deleteUser(objectIds[i]);

          snackbar.setIteration(i + 1);

          container.querySelector(`[data-object-id="${objectIds[i]}"]`)?.dispatchEvent(
            new CustomEvent("interaction:remove", {
              bubbles: true,
            }),
          );
        }

        snackbar.markAsDone();
      } else {
        for (const objectId of objectIds) {
          container.querySelector(`[data-object-id="${objectId}"]`)?.dispatchEvent(
            new CustomEvent("interaction:invalidate", {
              bubbles: true,
            }),
          );
        }

        showDefaultSuccessSnackbar();
      }

      container.dispatchEvent(new CustomEvent("interaction:reset-selection"));
      container.dispatchEvent(new CustomEvent("interaction:bulk-completed"));
    });
  });
}
