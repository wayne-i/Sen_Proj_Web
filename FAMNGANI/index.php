<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/room_images.php';

$pageTitle = 'Welcome';

$rooms = $pdo->query("
    SELECT id, room_name, room_type, capacity, description, price_per_night, image_path
    FROM booking_rooms
    WHERE status = 'available'
    ORDER BY price_per_night ASC
")->fetchAll();

$facilities = $pdo->query("
    SELECT facility_name, description, opening_hours
    FROM facilities
    WHERE status = 'available'
    ORDER BY facility_name ASC
")->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document</title>
</head>
<body>
    <section class="hero">
    <div class="container hero-content">
        <span class="eyebrow">YOUR PEACEFUL ESCAPE</span>
        <h1>Find your moment<br>of <span>calm.</span></h1>
        <p>Welcome to Aling Mameng Resort — a relaxing destination for family trips, friendly getaways, and memorable stays.</p>
        <a href="#rooms" class="btn btn-dark btn-lg px-4">Explore Rooms <i class="fa-solid fa-arrow-right ms-2"></i></a>
    </div>
</section>

<section class="container section-space" id="rooms">
    <div class="section-heading">
        <div>
            <span class="eyebrow">STAY WITH US</span>
            <h2>Rooms &amp; Accommodations</h2>
        </div>
        <p>Comfortable spaces for every kind of getaway.</p>
    </div>

    <div class="row g-4">
        <?php if ($rooms): ?>
            <?php foreach ($rooms as $room): ?>
                <div class="col-md-6 col-lg-4">
                    <article class="room-card h-100">
                        <?php $roomImage = room_image_path($room); ?>
                        <?php $isIllustration = empty($room['image_path']) || str_starts_with($room['image_path'], 'images/rooms/generated/') || str_starts_with($room['image_path'], 'images/rooms/options/'); ?>
                        <?php if ($roomImage !== null): ?>
                            <img
                                class="room-image"
                                src="<?= e($roomImage) ?>"
                                alt="<?= $isIllustration ? 'Illustrative image' : 'Room photo' ?> for <?= e($room['room_name']) ?>"
                                loading="lazy"
                            >
                            <?php if ($isIllustration): ?>
                                <p class="small text-secondary px-3 pt-2 mb-0">
                                    Illustrative image; actual room may differ.
                                </p>
                            <?php endif; ?>
                        <?php else: ?>
                            <div class="room-image">
                                <i class="fa-solid fa-bed" aria-hidden="true"></i>
                                <small>Room photo coming soon</small>
                            </div>
                        <?php endif; ?>
                        <div class="p-3">
                            <div class="small text-secondary"><?= e($room['room_type']) ?> · Up to <?= (int) $room['capacity'] ?> guests</div>
                            <h3 class="h5 mt-2"><?= e($room['room_name']) ?></h3>
                            <?php if ($room['description'] !== null && $room['description'] !== ''): ?>
                                <p class="small text-secondary"><?= e($room['description']) ?></p>
                            <?php endif; ?>
                            <div class="d-flex justify-content-between align-items-center">
                                <strong><?= money($room['price_per_night']) ?><small class="text-secondary fw-normal"> / night</small></strong>
                                <a href="book.php?room=<?= (int) $room['id'] ?>" class="btn btn-outline-dark btn-sm">Book Now</a>
                            </div>
                        </div>
                    </article>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="col-12">
                <div class="alert alert-light text-center">No rooms are currently available. Please check again later.</div>
            </div>
        <?php endif; ?>
    </div>
</section>

<section class="soft-section section-space" id="facilities">
    <div class="container">
        <div class="section-heading">
            <div>
                <span class="eyebrow">ENJOY YOUR STAY</span>
                <h2>Resort Facilities</h2>
            </div>
            <p>Everything you need for a refreshing break.</p>
        </div>

        <div class="row g-3">
            <?php if ($facilities): ?>
                <?php foreach ($facilities as $facility): ?>
                    <div class="col-md-6 col-lg-3">
                        <article class="facility-card">
                            <i class="fa-solid fa-sun" aria-hidden="true"></i>
                            <h3><?= e($facility['facility_name']) ?></h3>
                            <p><?= e($facility['description']) ?></p>
                            <small><?= e($facility['opening_hours']) ?></small>
                        </article>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="col-12">
                    <div class="alert alert-light text-center">No facilities are currently available.</div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<section class="container section-space" id="contact">
    <div class="contact-panel">
        <div>
            <span class="eyebrow">PLAN YOUR GETAWAY</span>
            <h2>Make time for a better stay.</h2>
            <p class="mb-0 text-secondary">Create an account to reserve your preferred accommodation.</p>
        </div>
        <a href="register.php" class="btn btn-dark px-4">Get Started</a>
    </div>
</section>

</body>
</html>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
