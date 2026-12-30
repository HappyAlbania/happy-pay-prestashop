/**
 * Waits for the payment on the return page.
 *
 * @copyright Happy Pay
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0
 */
(function () {
  'use strict';

  var CHECK_EVERY_MS = 2000;
  var GIVE_UP_AFTER_MS = 30000;

  var page = document.getElementById('happypay-return');
  if (!page) {
    return;
  }
  var giveUpAt = Date.now() + GIVE_UP_AFTER_MS;

  function show(state) {
    document.querySelectorAll('[data-happypay-show]').forEach(function (element) {
      element.hidden = element.dataset.happypayShow !== state;
    });
  }

  function wait() {
    if (Date.now() < giveUpAt) {
      setTimeout(check, CHECK_EVERY_MS);
    } else {
      show('unconfirmed');
    }
  }

  function check() {
    fetch(page.dataset.pollUrl, { credentials: 'same-origin', cache: 'no-store' })
      .then(function (response) { return response.json(); })
      .then(function (payment) {
        if (payment.is_settled) {
          window.location.replace(page.dataset.pageUrl);
        } else {
          wait();
        }
      })
      .catch(wait);
  }

  check();
})();
