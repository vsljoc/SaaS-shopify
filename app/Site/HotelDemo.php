<?php

declare(strict_types=1);

namespace App\Site;

use App\Models\HotelLocation;
use App\Models\HotelRoomType;
use Illuminate\Database\Eloquent\Collection;

/** Sample inventory for the authenticated template preview only. */
final class HotelDemo
{
    public static function data(): array
    {
        $places = [
            ['Jaipur', 'jaipur', 'Jaipur', 'Courtyards and quiet mornings in the Pink City.', [
                ['Heritage Suite', 'King bed, breakfast and a courtyard view.', 2, 12, 890000],
                ['City Room', 'A calm space for a city break.', 2, 8, 480000],
            ]],
            ['Goa', 'goa', 'Goa', 'Sea air and easy days on the coast.', [
                ['Ocean View Room', 'Private balcony and a bright sea view.', 2, 18, 640000],
            ]],
            ['Udaipur', 'udaipur', 'Udaipur', 'Lake light and an unhurried escape.', [
                ['Lake Suite', 'A spacious suite overlooking the water.', 3, 7, 990000],
            ]],
        ];
        $locations = new Collection();
        $results = [];
        $roomId = 1;
        foreach ($places as $index => [$name, $slug, $city, $description, $roomData]) {
            $location = new HotelLocation(compact('name', 'slug', 'city', 'description'));
            $location->id = $index + 1;
            $rooms = new Collection();
            foreach ($roomData as [$roomName, $roomDescription, $capacity, $units, $rate]) {
                $room = new HotelRoomType([
                    'name' => $roomName, 'description' => $roomDescription,
                    'capacity' => $capacity, 'units' => $units, 'nightly_rate_minor' => $rate,
                ]);
                $room->id = $roomId++;
                $room->setRelation('location', $location);
                $rooms->add($room);
                $results[] = ['location' => $location, 'room' => $room, 'total' => $rate, 'nights' => 0];
            }
            $location->setRelation('rooms', $rooms);
            $locations->add($location);
        }

        return compact('locations', 'results');
    }
}
