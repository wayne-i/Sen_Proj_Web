(function () {
  function formatDisplayDate(value) {
    return new Intl.DateTimeFormat('en-US', {
      month: 'long',
      day: 'numeric',
      year: 'numeric',
      timeZone: 'UTC'
    }).format(new Date(value + 'T00:00:00Z'));
  }

  function formatDisplayDateTime(value) {
    return new Intl.DateTimeFormat('en-US', {
      month: 'long',
      day: 'numeric',
      year: 'numeric',
      hour: 'numeric',
      minute: '2-digit',
      timeZone: 'UTC'
    }).format(new Date(value.replace(' ', 'T') + 'Z'));
  }

  var roomBody = document.getElementById('admin-room-status-body');
  var bookingBody = document.getElementById('admin-booking-schedule-body');
  var attemptBody = document.getElementById('admin-booking-attempts-body');
  var updateLabel = document.getElementById('booking-dashboard-updated');
  var errorNotice = document.getElementById('booking-dashboard-error');
  var canEdit = document.body.dataset.canEditReservations === 'true';

  if (!roomBody || !bookingBody || !attemptBody) {
    return;
  }

  function addCell(row, value) {
    var cell = document.createElement('td');
    cell.textContent = value == null ? '' : String(value);
    row.appendChild(cell);
    return cell;
  }

  function addEmptyRow(body, message, columnCount) {
    var row = document.createElement('tr');
    var cell = addCell(row, message);
    cell.colSpan = columnCount;
    cell.className = 'text-center text-secondary';
    body.appendChild(row);
  }

  function addStatusCell(row, status) {
    var cell = document.createElement('td');
    var badge = document.createElement('span');
    var color = {
      AVAILABLE: 'success',
      RESERVED: 'warning',
      OCCUPIED: 'danger',
      MAINTENANCE: 'secondary',
      UNAVAILABLE: 'dark'
    }[status] || 'light';
    badge.className = 'badge text-bg-' + color;
    badge.textContent = status;
    cell.appendChild(badge);
    row.appendChild(cell);
  }

  function renderRooms(rooms) {
    roomBody.replaceChildren();
    if (!rooms.length) {
      addEmptyRow(roomBody, 'No rooms found.', 2);
      return;
    }
    rooms.forEach(function (room) {
      var row = document.createElement('tr');
      addCell(row, room.room_name);
      addStatusCell(row, room.availability_status);
      roomBody.appendChild(row);
    });
  }

  function renderBookings(bookings) {
    bookingBody.replaceChildren();
    if (!bookings.length) {
      addEmptyRow(bookingBody, 'No bookings yet.', canEdit ? 8 : 7);
      return;
    }
    bookings.forEach(function (booking) {
      var row = document.createElement('tr');
      addCell(row, booking.booking_code);
      addCell(row, booking.room_name);
      addCell(row, booking.guest_name);
      addCell(row, formatDisplayDate(booking.check_in));
      addCell(row, formatDisplayDate(booking.check_out));
      addStatusCell(row, booking.status.toUpperCase().replace(/_/g, ' '));

      var overlapCell = document.createElement('td');
      if (booking.overlapping_bookings.length) {
        overlapCell.textContent = 'Overlaps: ' + booking.overlapping_bookings.join(', ');
        overlapCell.className = 'text-danger fw-semibold';
      } else {
        overlapCell.textContent = 'None';
      }
      row.appendChild(overlapCell);

      if (canEdit) {
        var actionCell = document.createElement('td');
        var link = document.createElement('a');
        link.className = 'btn btn-sm btn-outline-primary';
        link.href = 'reservations.php?edit=' + encodeURIComponent(booking.id) + '#edit-reservation-' + encodeURIComponent(booking.id);
        link.textContent = 'Edit';
        actionCell.appendChild(link);
        row.appendChild(actionCell);
      }

      bookingBody.appendChild(row);
    });
  }

  function renderAttempts(attempts) {
    attemptBody.replaceChildren();
    if (!attempts.length) {
      addEmptyRow(attemptBody, 'No blocked booking attempts.', 4);
      return;
    }
    attempts.forEach(function (attempt) {
      var row = document.createElement('tr');
      addCell(row, attempt.guest_name);
      addCell(row, attempt.room_name);
      addCell(row, formatDisplayDate(attempt.requested_check_in) + ' to ' + formatDisplayDate(attempt.requested_check_out));
      addCell(row, formatDisplayDateTime(attempt.attempted_at));
      attemptBody.appendChild(row);
    });
  }

  function refreshDashboard() {
    fetch('../api/admin-booking-status.php', { cache: 'no-store' })
      .then(function (response) {
        return response.json().then(function (data) {
          if (!response.ok) {
            throw new Error(data.error || 'Booking dashboard data could not be loaded.');
          }
          return data;
        });
      })
      .then(function (data) {
        renderRooms(data.rooms);
        renderBookings(data.bookings);
        renderAttempts(data.conflict_attempts);
        errorNotice.classList.add('d-none');
        updateLabel.textContent = 'Updated ' + new Date().toLocaleTimeString();
      })
      .catch(function (error) {
        errorNotice.textContent = error.message || 'Booking dashboard data could not be refreshed.';
        errorNotice.classList.remove('d-none');
      });
  }

  refreshDashboard();
  window.setInterval(refreshDashboard, 15000);
})();
