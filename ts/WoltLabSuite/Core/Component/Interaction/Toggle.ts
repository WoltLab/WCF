/**
 * Handles a toggle interaction.
 *
 * @author Marcel Werk
 * @copyright 2001-2025 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.2
 */

import { wheneverFirstSeen } from "WoltLabSuite/Core/Helper/Selector";
import { postObject } from "WoltLabSuite/Core/Api/PostObject";

async function handleToggle(checked: boolean, enableEndpoint: string, disableEndpoint: string): Promise<void> {
  (await postObject(checked ? enableEndpoint : disableEndpoint)).unwrap();
}

export function setup(identifier: string, container: HTMLElement): void {
  wheneverFirstSeen(
    `#${container.id} [data-interaction="${identifier}"]`,
    (toggleButton: WoltlabCoreToggleButtonElement) => {
      let savedState = toggleButton.hasAttribute("checked");
      let isReverting = false;

      toggleButton.addEventListener("change", (event: CustomEvent) => {
        // Changing the state through code fires this event too.
        if (isReverting) {
          return;
        }

        const checked = event.detail.checked as boolean;
        void handleToggle(checked, toggleButton.dataset.enableEndpoint!, toggleButton.dataset.disableEndpoint!).then(
          () => {
            savedState = checked;
          },
          (error: unknown) => {
            isReverting = true;
            toggleButton.checked = savedState;
            isReverting = false;

            throw error;
          },
        );
      });
    },
  );
}
