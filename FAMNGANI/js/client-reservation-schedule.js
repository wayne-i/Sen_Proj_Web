(function () {
  var tableBody = document.getElementById('other-reservations-body');
  var errorNotice = document.getElementById('other-reservations-error');

  if (!tableBody || !errorNotice) {
    return;
  }

  var isLoading = false;

  function formatDisplayDate(value) {
    return new Intl.DateTimeFormat('en-US', {
      month: 'long',
      day: 'numeric',
      year: 'numeric',
      timeZone: 'UTC'
    }).format(new Date(value + 'T00:00:00Z'));
  }

  function addCell(row, value) {
    var cell = document.createElement('td');
    cell.textContent = value;
    row.appendChild(cell);
    return cell;
  }

  function renderReservations(reservations) {
    tableBody.replaceChildren();
    tableBody.dataset.loaded = 'true';

    if (!reservations.length) {
      var emptyRow = document.createElement('tr');
      var emptyCell = addCell(emptyRow, 'No other reservations are currently listed.');
      emptyCell.colSpan = 4;
      emptyCell.className = 'text-center text-secondary py-4';
      tableBody.appendChild(emptyRow);
      return;
    }

    reservations.forEach(function (reservation) {
      var row = document.createElement('tr');
      addCell(row, reservation.room_name);
      addCell(row, formatDisplayDate(reservation.check_in));
      addCell(row, formatDisplayDate(reservation.check_out));

      var status = reservation.status.toUpperCase().replace(/_/g, ' ');
      var statusCell = document.createElement('td');
      var badge = document.createElement('span');
      var badgeColor = {
        PENDING: 'warning',
        CONFIRMED: 'success',
        CHECKED_IN: 'danger'
      }[reservation.status.toUpperCase()] || 'secondary';
      badge.className = 'badge text-bg-' + badgeColor;
      badge.textContent = status;
      statusCell.appendChild(badge);
      row.appendChild(statusCell);
      tableBody.appendChild(row);
    });
  }

  function refreshSchedule() {
    if (isLoading) {
      return;
    }
    isLoading = true;

    fetch('api/client-reservation-schedule.php', { cache: 'no-store' })
      .then(function (response) {
        return response.json().then(function (data) {
          if (!response.ok) {
            throw new Error(data.error || 'Reservation schedules could not be loaded.');
          }
          return data;
        });
      })
      .then(function (data) {
        renderReservations(data.reservations);
        errorNotice.classList.add('d-none');
      })
      .catch(function (error) {
        errorNotice.textContent = error.message || 'Reservation schedules could not be refreshed.';
        errorNotice.classList.remove('d-none');
        if (tableBody.dataset.loaded !== 'true') {
          tableBody.replaceChildren();
          var row = document.createElement('tr');
          var cell = addCell(row, 'Reservation schedules could not be loaded. Please try again.');
          cell.colSpan = 4;
          cell.className = 'text-center text-danger py-4';
          tableBody.appendChild(row);
        }
      })
      .finally(function () {
        isLoading = false;
      });
  }

  refreshSchedule();
  window.setInterval(refreshSchedule, 20000);
})();
