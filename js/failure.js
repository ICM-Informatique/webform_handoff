/**
 * @file
 * Shows the print button of the Webform Handoff failure screen.
 */

((Drupal, once) => {
  /**
   * Prints the page when the print button is clicked.
   *
   * @type {Drupal~behavior}
   */
  Drupal.behaviors.webformHandoffFailure = {
    attach(context) {
      once('webform-handoff-print', '.js-webform-handoff-print', context).forEach(
        (button) => {
          button.hidden = false;
          button.addEventListener('click', () => {
            window.print();
          });
        },
      );
    },
  };
})(Drupal, once);
