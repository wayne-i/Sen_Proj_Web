(function () {
  var form = document.getElementById('room-booking-form');

  function formatDisplayDate(value) {
    return new Intl.DateTimeFormat('en-US', {
      month: 'long',
      day: 'numeric',
      year: 'numeric',
      timeZone: 'UTC'
    }).format(new Date(value + 'T00:00:00Z'));
  }

  function bindEditForms() {
    document.querySelectorAll('[data-room-availability-form]').forEach(function (editForm) {
      var roomSelect = editForm.querySelector('select[name="room_id"]');
      var checkInInput = editForm.querySelector('[data-availability-check-in]');
      var checkOutInput = editForm.querySelector('[data-availability-check-out]');
      var feedback = editForm.querySelector('[data-availability-message]');
      var statusBadge = editForm.querySelector('[data-availability-status]');
      var conflictsList = editForm.querySelector('[data-availability-conflicts]');
      var submitButton = editForm.querySelector('[data-availability-submit]');
      var requestNumber = 0;
      var checking = false;

      function updateAvailability() {
        var currentRequest = ++requestNumber;
        conflictsList.replaceChildren();

        if (!roomSelect.value || !checkInInput.value || !checkOutInput.value) {
          checking = false;
          statusBadge.textContent = 'CHECK DATES';
          statusBadge.className = 'badge text-bg-secondary';
          feedback.className = 'alert alert-info py-2 mb-2';
          feedback.textContent = 'Choose dates to check room availability.';
          submitButton.disabled = false;
          return;
        }

        if (checkOutInput.value <= checkInInput.value) {
          checking = false;
          statusBadge.textContent = 'INVALID DATES';
          statusBadge.className = 'badge text-bg-danger';
          feedback.className = 'alert alert-danger py-2 mb-2';
          feedback.textContent = 'Check-out must be after check-in.';
          submitButton.disabled = true;
          return;
        }

        checking = true;
        submitButton.disabled = true;
        statusBadge.textContent = 'CHECKING';
        statusBadge.className = 'badge text-bg-secondary';
        feedback.className = 'alert alert-info py-2 mb-2';
        feedback.textContent = 'Checking room availability…';

        var query = new URLSearchParams({
          room_id: roomSelect.value,
          check_in: checkInInput.value,
          check_out: checkOutInput.value,
          exclude_booking_id: editForm.dataset.excludeBookingId
        });

        fetch('api/room-availability.php?' + query.toString(), { cache: 'no-store' })
          .then(function (response) {
            return response.json().then(function (data) {
              if (!response.ok) {
                throw new Error(data.error || 'Availability could not be checked.');
              }
              return data;
            });
          })
          .then(function (data) {
            if (currentRequest !== requestNumber) {
              return;
            }
            checking = false;
            statusBadge.textContent = data.status;
            statusBadge.className = 'badge ' + (data.available ? 'text-bg-success' : 'text-bg-danger');

            if (data.conflicts.length) {
              feedback.className = 'alert alert-danger py-2 mb-2';
              feedback.textContent = 'This room is already reserved for the selected dates. Please choose another available date or room.';
              data.conflicts.forEach(function (conflict) {
                var item = document.createElement('li');
                item.textContent = formatDisplayDate(conflict.check_in) + ' to ' + formatDisplayDate(conflict.check_out) + ' (' + conflict.status + ')';
                conflictsList.appendChild(item);
              });
            } else if (data.available) {
              feedback.className = 'alert alert-success py-2 mb-2';
              feedback.textContent = 'This room is available for the selected dates.';
            } else {
              feedback.className = 'alert alert-danger py-2 mb-2';
              feedback.textContent = 'This room is ' + data.status.toLowerCase() + ' and cannot be booked.';
            }
            submitButton.disabled = !data.available && data.conflicts.length === 0;
          })
          .catch(function (error) {
            if (currentRequest !== requestNumber) {
              return;
            }
            checking = false;
            statusBadge.textContent = 'UNKNOWN';
            statusBadge.className = 'badge text-bg-warning';
            feedback.className = 'alert alert-warning py-2 mb-2';
            feedback.textContent = error.message || 'Availability could not be checked. The server will validate before saving.';
            submitButton.disabled = false;
          });
      }

      roomSelect.addEventListener('change', updateAvailability);
      checkInInput.addEventListener('change', updateAvailability);
      checkOutInput.addEventListener('change', updateAvailability);
      editForm.addEventListener('submit', function (event) {
        if (checking) {
          event.preventDefault();
          feedback.textContent = 'Please wait for the availability check to finish.';
        }
      });

      updateAvailability();
      window.setInterval(updateAvailability, 20000);
    });
  }

  if (!form) {
    bindEditForms();
    return;
  }

  var roomSelect = document.getElementById('booking-room-id');
  var checkInInput = document.getElementById('booking-check-in');
  var checkOutInput = document.getElementById('booking-check-out');
  var feedback = document.getElementById('room-availability-feedback');
  var statusBadge = document.getElementById('room-availability-status');
  var conflictsList = document.getElementById('room-availability-conflicts');
  var submitButton = document.getElementById('booking-submit');
  var requestNumber = 0;
  var checking = false;

  function showMessage(message, type) {
    feedback.className = 'alert alert-' + type;
    feedback.textContent = message;
  }

  function updateRoomDetails() {
    var option = roomSelect.options[roomSelect.selectedIndex];
    if (!option) {
      return;
    }

    document.getElementById('booking-room-name').textContent = option.dataset.name;
    document.getElementById('booking-room-price').textContent = '₱' + Number(option.dataset.price).toFixed(2);
    document.getElementById('booking-room-capacity').textContent = option.dataset.capacity;

    var guestInput = document.getElementById('booking-guests');
    guestInput.max = option.dataset.capacity;
    if (Number(guestInput.value) > Number(option.dataset.capacity)) {
      guestInput.value = option.dataset.capacity;
    }
  }

  function checkAvailability() {
    var currentRequest = ++requestNumber;
    conflictsList.replaceChildren();

    if (!roomSelect.value || !checkInInput.value || !checkOutInput.value) {
      checking = false;
      statusBadge.textContent = 'CHECK DATES';
      statusBadge.className = 'badge text-bg-secondary';
      showMessage('Choose check-in and check-out dates to check room availability.', 'info');
      submitButton.disabled = false;
      return;
    }

    if (checkOutInput.value <= checkInInput.value) {
      checking = false;
      statusBadge.textContent = 'INVALID DATES';
      statusBadge.className = 'badge text-bg-danger';
      showMessage('Check-out must be after check-in.', 'danger');
      submitButton.disabled = true;
      return;
    }

    checking = true;
    submitButton.disabled = true;
    statusBadge.textContent = 'CHECKING';
    statusBadge.className = 'badge text-bg-secondary';
    showMessage('Checking room availability…', 'info');

    var query = new URLSearchParams({
      room_id: roomSelect.value,
      check_in: checkInInput.value,
      check_out: checkOutInput.value
    });

    fetch('api/room-availability.php?' + query.toString(), { cache: 'no-store' })
      .then(function (response) {
        return response.json().then(function (data) {
          if (!response.ok) {
            throw new Error(data.error || 'Availability could not be checked.');
          }
          return data;
        });
      })
      .then(function (data) {
        if (currentRequest !== requestNumber) {
          return;
        }

        checking = false;
        statusBadge.textContent = data.status;
        statusBadge.className = 'badge ' + (data.available ? 'text-bg-success' : 'text-bg-danger');

        if (data.conflicts.length > 0) {
          showMessage(
            'This room is already reserved for the selected dates. Please choose another available date or room.',
            'danger'
          );
          data.conflicts.forEach(function (conflict) {
            var item = document.createElement('li');
            item.textContent = formatDisplayDate(conflict.check_in) + ' to ' + formatDisplayDate(conflict.check_out) + ' (' + conflict.status + ')';
            conflictsList.appendChild(item);
          });
        } else if (data.available) {
          showMessage('This room is available for the selected dates.', 'success');
        } else {
          showMessage('This room is ' + data.status.toLowerCase() + ' and cannot be booked.', 'danger');
        }

        submitButton.disabled = !data.available && data.conflicts.length === 0;
      })
      .catch(function (error) {
        if (currentRequest !== requestNumber) {
          return;
        }
        checking = false;
        statusBadge.textContent = 'UNKNOWN';
        statusBadge.className = 'badge text-bg-warning';
        showMessage(error.message || 'Availability could not be checked. The server will validate before booking.', 'warning');
        submitButton.disabled = false;
      });
  }

  roomSelect.addEventListener('change', function () {
    updateRoomDetails();
    checkAvailability();
  });
  checkInInput.addEventListener('change', checkAvailability);
  checkOutInput.addEventListener('change', checkAvailability);

  form.addEventListener('submit', function (event) {
    if (checking) {
      event.preventDefault();
      showMessage('Please wait for the availability check to finish.', 'warning');
    }
  });

  updateRoomDetails();
  checkAvailability();
  window.setInterval(checkAvailability, 20000);
  bindEditForms();
})();
