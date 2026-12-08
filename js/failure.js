/**
 * @file
 * Actions of the Webform Handoff failure screen: print and save as PDF.
 */

((Drupal, once) => {
  /**
   * Shows the print button and saves the PDF receipt as a file.
   *
   * The PDF link works without JavaScript. With JavaScript, the receipt is
   * saved through a temporary object URL, which mobile browsers handle better
   * than a data URL.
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
      once(
        'webform-handoff-download',
        '.js-webform-handoff-download',
        context,
      ).forEach((link) => {
        link.addEventListener('click', (event) => {
          const href = link.getAttribute('href') || '';
          const base64 = href.substring(href.indexOf(',') + 1);
          let url;
          try {
            const binary = window.atob(base64);
            const bytes = new Uint8Array(binary.length);
            for (let i = 0; i < binary.length; i += 1) {
              bytes[i] = binary.charCodeAt(i);
            }
            url = URL.createObjectURL(
              new Blob([bytes], { type: 'application/pdf' }),
            );
          } catch (error) {
            // Let the browser follow the data URL.
            return;
          }
          event.preventDefault();
          const temporary = document.createElement('a');
          temporary.href = url;
          temporary.download = link.getAttribute('download') || 'receipt.pdf';
          document.body.appendChild(temporary);
          temporary.click();
          temporary.remove();
          window.setTimeout(() => URL.revokeObjectURL(url), 60000);
        });
      });
    },
  };
})(Drupal, once);
