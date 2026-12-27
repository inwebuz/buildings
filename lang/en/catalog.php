<?php

return [
    'status' => ['free' => 'Available', 'reserved' => 'Reserved', 'processing' => 'In progress', 'sold' => 'Sold', 'unavailable' => 'Not for sale'],
    'type' => ['apartment' => 'Apartment', 'office' => 'Office', 'shop' => 'Shop', 'parking' => 'Parking', 'storage' => 'Storage'],
    'room' => ['living' => 'Living room', 'bedroom' => 'Bedroom', 'kids' => 'Children’s room', 'kitchen' => 'Kitchen', 'kitchen_living' => 'Kitchen and living room', 'bath' => 'Bathroom', 'toilet' => 'Toilet', 'hall' => 'Hall', 'storage' => 'Walk-in closet', 'loggia' => 'Loggia', 'other' => 'Room'],
    'currency' => ['UZS' => 'UZS', 'USD' => 'USD'],
    'role' => ['admin' => 'Administrator', 'sales_head' => 'Head of sales', 'manager' => 'Manager', 'accountant' => 'Accountant', 'editor' => 'Content editor'],
    'ui' => [
        'projects' => 'Projects', 'choose' => 'Choose a unit', 'all_blocks' => 'All blocks', 'block' => 'Block', 'floor' => 'Floor',
        'rooms' => 'Rooms', 'any' => 'Any', 'only_free' => 'Available only', 'area' => 'Area', 'price' => 'Price', 'price_on_request' => 'Price on request',
        'entrance' => 'Entrance', 'back' => 'Back', 'free_count' => 'Available', 'number' => 'No.', 'type' => 'Type', 'sqm' => 'm²', 'status' => 'Status',
        'hint_building' => 'Turn the building and click a floor', 'hint_floor' => 'Click a unit on the model or the plan',
        'no_webgl' => '3D is not supported on this device. Choose a unit on the plan.', 'load_error' => 'Could not load the data. Please refresh the page.',
        'nothing' => 'No units match these filters', 'plan' => 'Floor plan', 'completion' => 'Completion',
    ],
];
