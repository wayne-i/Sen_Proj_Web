<?php
declare(strict_types=1);

function room_image_options(): array
{
    return [
        'images/rooms/options/seaside-ocean-view.png' => 'Bright Seaside Ocean View',
        'images/rooms/options/bright-coastal-room.png' => 'Bright Coastal Guest Room',
        'images/rooms/options/coastal-sunset-suite.jpg' => 'Coastal Sunset Suite',
        'images/rooms/options/tropical-coastal-retreat.jpg' => 'Tropical Coastal Retreat',
    ];
}

function room_image_path(array $room): ?string
{
    if (!empty($room['image_path'])) {
        return (string) $room['image_path'];
    }

    $referenceImages = [
        'Seaside Room 1' => 'images/rooms/seaside-room-1.jpg',
        'Seaside Room 2' => 'images/rooms/seaside-room-2.jpg',
    ];

    return $referenceImages[$room['room_name']] ?? null;
}

function delete_room_image(?string $imagePath): void
{
    $storagePaths = [
        'images/rooms/generated/' => 'generated',
        'images/rooms/uploads/' => 'uploads',
    ];

    foreach ($storagePaths as $pathPrefix => $directoryName) {
        if (!str_starts_with((string) $imagePath, $pathPrefix)) {
            continue;
        }

        $storageDirectory = realpath(dirname(__DIR__) . '/images/rooms/' . $directoryName);
        $imageFile = realpath(dirname(__DIR__) . '/' . $imagePath);

        if (
            $storageDirectory !== false &&
            $imageFile !== false &&
            str_starts_with($imageFile, $storageDirectory . DIRECTORY_SEPARATOR) &&
            is_file($imageFile)
        ) {
            unlink($imageFile);
        }

        return;
    }
}
