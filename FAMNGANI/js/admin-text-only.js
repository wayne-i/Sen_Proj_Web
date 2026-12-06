(function () {
  var textFields = document.querySelectorAll('[data-text-only]');
  var validationMessage = 'Numbers are not allowed in text fields.';

  function validateTextField(field) {
    field.setCustomValidity(/[0-9]/.test(field.value) ? validationMessage : '');
  }

  textFields.forEach(function (field) {
    validateTextField(field);
    field.addEventListener('input', function () {
      validateTextField(field);
    });

    if (field.form) {
      field.form.addEventListener('submit', function (event) {
        validateTextField(field);
        if (!field.checkValidity()) {
          event.preventDefault();
          field.reportValidity();
        }
      });
    }
  });
})();
