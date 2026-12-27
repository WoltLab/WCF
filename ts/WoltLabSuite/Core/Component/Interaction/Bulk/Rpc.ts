/**
 * Handles bulk interactions that call an RPC endpoint.
 *
 * @author Marcel Werk
 * @copyright 2001-2025 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.2
 */

import { deleteObject } from "WoltLabSuite/Core/Api/DeleteObject";
import { postObject } from "WoltLabSuite/Core/Api/PostObject";
import { ConfirmationType, handleConfirmation, parseAffectedObjects } from "../Confirmation";
import { showProgressSnackbar } from "WoltLabSuite/Core/Component/Snackbar";

async function handleRpcInteraction(
  container: HTMLElement,
  objectIds: number[],
  endpoint: string,
  label: string,
  confirmationType: ConfirmationType,
  customConfirmationMessage: string = "",
  affectedObjects: string[] = [],
  isDangerous: boolean = false,
): Promise<void> {
  const confirmationResult = await handleConfirmation(
    "",
    confirmationType,
    customConfirmationMessage,
    affectedObjects,
    isDangerous,
  );
  if (!confirmationResult.result) {
    return;
  }

  const length = objectIds.length;
  const snackbar = showProgressSnackbar(label, length);

  try {
    for (let i = 0; i < length; i++) {
      const objectEndpoint = endpoint.replace(/%s/, objectIds[i].toString());
      const result =
        confirmationType === ConfirmationType.Delete
          ? await deleteObject(objectEndpoint)
          : await postObject(
              objectEndpoint,
              confirmationResult.reason ? { reason: confirmationResult.reason } : undefined,
            );

      // The requests for the remaining objects would be rejected for the same reason. The
      // selection is kept to allow the user to repeat the action.
      if (!result.ok && result.error.code === "acp_reauthentication_required") {
        result.unwrap();
      }

      snackbar.setIteration(i + 1);

      if (!result.ok) {
        continue;
      }

      const element = container.querySelector(`[data-object-id="${objectIds[i]}"]`);
      if (!element) {
        continue;
      }

      if (confirmationType === ConfirmationType.Delete) {
        element.dispatchEvent(
          new CustomEvent("interaction:remove", {
            bubbles: true,
          }),
        );
      } else {
        element.dispatchEvent(
          new CustomEvent("interaction:invalidate", {
            bubbles: true,
          }),
        );
      }
    }
  } catch (error) {
    snackbar.element.close();

    throw error;
  }

  snackbar.markAsDone();
  container.dispatchEvent(new CustomEvent("interaction:reset-selection"));
  container.dispatchEvent(new CustomEvent("interaction:bulk-completed"));
}

export function setup(identifier: string, container: HTMLElement): void {
  container.addEventListener("bulk-interaction", (event: CustomEvent) => {
    if (event.detail.bulkInteraction === identifier) {
      void handleRpcInteraction(
        container,
        JSON.parse(event.detail.objectIds),
        event.detail.endpoint,
        event.detail.label,
        event.detail.confirmationType,
        event.detail.confirmationMessage,
        parseAffectedObjects(event.detail.affectedObjects),
        event.detail.isDangerous !== undefined,
      );
    }
  });
}
