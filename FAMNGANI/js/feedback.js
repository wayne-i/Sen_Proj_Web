(function () {
  function initializeFeedbackPopups() {
    var topOffset = 16;

    document.querySelectorAll('.system-popup-feedback').forEach(function (popup) {
      popup.style.top = topOffset + 'px';
      topOffset += popup.offsetHeight + 12;

      window.setTimeout(function () {
        if (!popup.isConnected) {
          return;
        }

        if (window.bootstrap && window.bootstrap.Alert) {
          window.bootstrap.Alert.getOrCreateInstance(popup).close();
        } else {
          popup.remove();
        }
      }, 7000);
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializeFeedbackPopups, { once: true });
  } else {
    initializeFeedbackPopups();
  }
})();
