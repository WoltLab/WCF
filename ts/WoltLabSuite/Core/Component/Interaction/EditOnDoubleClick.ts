/**
 * Executes the `edit` interaction of an interaction button on double click.
 *
 * @author Marcel Werk
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 */

import { wheneverFirstSeen } from "WoltLabSuite/Core/Helper/Selector";
import UiDropdownSimple from "WoltLabSuite/Core/Ui/Dropdown/Simple";

function getDropdownMenu(button: HTMLElement): HTMLElement | null {
  if (button.dataset.target) {
    const dropdown = UiDropdownSimple.getDropdownMenu(button.dataset.target);
    if (dropdown) {
      return dropdown;
    }
  }

  return button.closest(".dropdown")?.querySelector<HTMLElement>(".dropdownMenu") ?? null;
}

export function setup(): void {
  wheneverFirstSeen(".interactionButton", (button) => {
    button.addEventListener("dblclick", (event) => {
      const interaction = getDropdownMenu(button)
        ?.querySelector('[data-interaction-identifier="edit"]')
        ?.querySelector<HTMLElement>("a, button");
      if (!interaction) {
        return;
      }

      event.preventDefault();
      interaction.click();
    });
  });
}
