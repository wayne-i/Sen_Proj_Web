# Aling Mameng Resort

A PHP and MySQL resort booking and administration starter website.

## Requirements

- XAMPP with Apache and MySQL/MariaDB
- PHP 8.0 or later, with PDO MySQL and Fileinfo enabled
- A modern browser
- Internet access for Bootstrap, Font Awesome, Google Fonts, and Chart.js CDNs

## Installation

1. Copy the project folder into `C:\xampp\htdocs\`. With the current folder name, the site URL is `http://localhost/WEB_PROJECT/`.
2. Start Apache and MySQL from the XAMPP Control Panel.
3. Open phpMyAdmin at `http://localhost/phpmyadmin` and import `database/database.sql`.
   - Back up an existing database before importing.
   - The script adds the booking tables without dropping the existing management tables.
   - Existing users, rooms, and employees are copied to the booking site's tables where possible. Existing `bookings` and `payments` records are left untouched and are not automatically transferred.
   - Unused legacy tables are no longer created for fresh installs. Importing the script does not drop existing tables or rows.
   - The previous room schema has no guest-capacity field, so copied rooms start with a capacity of 1. Update room capacities under Room Management.
   - If the booking room table is empty, the script adds two seaside rooms for up to 3 guests each at ₱4,000 per night and a downstairs videoke facility. The ₱10,000 whole-property offer is inquiry-only and is not an online booking option.
4. Configure the database in `api/config.php`, or set these environment variables for PHP:
   - `HOTEL_DB_HOST` (default: `localhost`)
   - `HOTEL_DB_NAME` (default: `aling_mameng_hotel`)
   - `HOTEL_DB_USER` (default: `root`)
   - `HOTEL_DB_PASSWORD` (default: empty)
5. In Admin → Room Management, choose one of the four supplied room images when adding a room. The selected image path is saved with the room and shown in client listings; these images may be illustrative rather than exact photos of each room.
6. Open `http://localhost/WEB_PROJECT/setup.php` to create the first administrator. Choose the email and a password of at least 8 characters; a longer, unique password is safer.
   - Setup is disabled once an administrator exists.
   - If an administrator account was copied from an existing database, sign in with that account instead.
   - There is no default admin password.
7. Sign in at `http://localhost/WEB_PROJECT/login.php`.

For an existing database, import the updated `database/database.sql` to add the room image path and payment archive columns. The four selectable room pictures are stored in `images/rooms/options/`.

If you rename the project folder, replace `WEB_PROJECT` in the URLs with its folder name.

## Website

- Guest homepage: `/`
- Login and registration: `/login.php`, `/register.php`
- Booking and payment: `/book.php`, `/my-bookings.php`, `/payment.php`
- Administration: `/admin/dashboard.php`

### Admin features

- Dashboard statistics
- Edit rooms, facilities, guests, reservations, and payments
- Archive rooms, facilities, and guests instead of removing their records
- Review and restore archived records in the Admin Archive; permanent deletion requires removing dependent reservation or payment history first
- Edit reservation details, update status, and cancel pending or confirmed reservations without erasing history
- View all room schedules, live room statuses, overlapping schedules, and blocked booking attempts
- Edit payment details and update payment status
- Monthly revenue and booking reports

### Guest features

- Guest registration and login (new accounts must log in after registration)
- Available rooms and facilities
- Two-room whole-property rental information (inquiry-only)
- Reservation requests and booking history
- Live date-specific room availability; pending, confirmed, and checked-in reservations block overlapping dates
- Edit pending reservations before payment is submitted and cancel pending reservations unless payment is marked paid, from My Bookings or the Book a Room panel
- Manual payment submission and status tracking

## Payment workflow

1. A guest selects **Pay Rent** from My Bookings.
2. The guest chooses GCash, bank transfer, or cash at the resort.
3. Electronic payments can include a transaction reference and proof image.
4. The payment is marked **Pending** for administrator review.
5. An administrator verifies the payment and updates its status under **Admin → Payments**.
6. The guest sees the updated status in My Bookings.

This project records payments manually; it does not charge GCash, bank accounts, or cards. Guests should use only official payment instructions supplied by the resort.

## Database notes

The booking website uses `booking_users`, `booking_rooms`, `resort_bookings`, `booking_payments`, `booking_conflict_attempts`, `facilities`, and `resort_employees`. The separate `resort_bookings` and `booking_payments` tables avoid conflicts with tables from the previous management schema. `users`, `employees`, `room_types`, and `rooms` remain in the setup script as sources for migrating existing accounts, employees, and rooms.

Existing source bookings are preserved in their original table but are not automatically migrated. Other existing legacy tables are left untouched when the script is imported, but the current website does not use or migrate their records. The previous schema may not have matching room records or compatible keys.

## Before public deployment

This is a functional starter project, not a production-certified booking platform. Before exposing it publicly:

- Configure HTTPS, strong database credentials, backups, and server security.
- Add CSRF protection to the booking and administration forms.
- Add password reset and email/SMS notifications.
- Add audit logging for administrative changes.
- Protect uploaded payment proofs and configure PHP upload limits appropriately.
- Strengthen booking concurrency handling to prevent simultaneous overlapping reservations.
- Replace the external Unsplash hero image with resort-owned imagery if desired.
