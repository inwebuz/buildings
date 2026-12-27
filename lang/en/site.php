<?php

return [
    'nav' => ['projects' => 'Projects', 'apartments' => 'Apartments', 'steps' => 'How to buy', 'contacts' => 'Contacts', 'menu' => 'Menu', 'skip' => 'Skip to content', 'language' => 'Site language'],
    'hero' => [
        'title' => 'Choose your apartment inside the building',
        'text' => 'The model shows every apartment: floor, area, price and whether it is available now.',
        'choose' => 'Choose an apartment',
        'request' => 'Leave a request',
        'lights' => 'The lights are on in available apartments',
        'count' => '{0} No apartments are available right now.|{1} Right now there is one.|[2,*] Right now there are :count.',
        'hover' => 'Point at a window to see its area and price.',
        'empty' => 'Our projects will appear here soon.',
        'model' => '3D model: :name',
    ],
    'projects' => ['title' => 'Our projects', 'open' => 'Open the project', 'facade' => 'Every cell is an apartment. Filled ones are available.'],
    'facts' => ['free' => 'Available apartments', 'price' => 'Price from', 'blocks' => 'Blocks', 'floors' => 'Floors', 'completion' => 'Completion', 'quarter' => 'Q:q :year', 'address' => 'Address', 'map' => 'Show on the map'],
    'rooms' => [
        'title' => 'How many rooms do you need?', 'item' => ':rooms-room', 'area' => ':min–:max m²', 'area_one' => ':min m²', 'from' => 'from :price', 'on_request' => 'price on request',
        'count' => ':count available',
    ],
    'layouts' => ['item' => ':rooms-room', 'title' => 'Apartment sizes', 'text' => 'Overall size in metres. All are drawn to the same scale, so you can compare them by eye.', 'count' => ':count available', 'show' => 'Show in the building'],
    'steps' => [
        'title' => 'How to buy an apartment',
        'items' => [
            ['Choose an apartment', 'On the model, on the floor plan or in the list. Prices and availability come from the sales system.'],
            ['Leave a request', 'A manager will call back, answer your questions and arrange a meeting.'],
            ['Reserve it', 'The apartment is held for you for :days. Others see it as taken.'],
            ['Sign the contract', 'The manager prepares the documents. The reservation stays while they are being drawn up.'],
        ],
        'days' => ':count day|:count days',
    ],
    'form' => [
        'title' => 'Let us find it together', 'text' => 'Leave your phone number. A manager will call back and answer your questions.', 'unit_title' => 'Unit request', 'unit_text' => 'A manager will call back and tell you about this unit.',
        'name' => 'Name', 'phone' => 'Phone', 'message' => 'Question or wish', 'optional' => 'optional',
        'submit' => 'Send the request', 'sending' => 'Sending…', 'sent' => 'Your request has been sent. We will call you back.',
        'name_error' => 'Enter your name', 'phone_error' => 'Enter the full phone number, for example +998 90 123 45 67', 'failed' => 'The request was not sent. Check your connection and try again.', 'many' => 'Too many attempts. Wait a minute and send it again.', 'close' => 'Close',
    ],
    'search' => [
        'title' => 'Search by parameters', 'text' => 'Only available units are listed. Prices come from the sales system.', 'project' => 'Project',
        'price_to' => 'Price up to', 'currency' => 'Currency', 'unit' => ['UZS' => 'million UZS', 'USD' => '$'],
        'sort' => 'Show first', 'sorts' => ['price' => 'cheapest', '-price' => 'most expensive', 'area' => 'smallest', '-area' => 'largest'],
        'more' => 'Area and floor', 'from' => 'from', 'to' => 'to', 'submit' => 'Show', 'reset' => 'Reset filters', 'results' => 'Units found',
        'count' => '{0} Nothing found|{1} :count unit found|[2,*] :count units found',
        'empty' => 'Try a higher price or remove some of the filters. Or leave a request, and a manager will suggest options.',
        'pages' => 'Pages', 'page' => ':page of :total', 'prev' => 'Back', 'next' => 'Next',
    ],
    'unit' => [
        'place' => 'Block :block, floor :floor', 'floor' => ':floor of :total', 'living' => 'Living area', 'per_meter' => ':price per m²', 'path' => 'Sections',
        'taken' => 'This unit cannot be bought right now. Similar available ones are below.', 'similar' => 'Similar available units', 'this' => 'this unit', 'more' => 'Unit page',
        'drawing' => 'Outline of the unit: :width by :depth m', 'drawing_note' => 'Outline and overall size in metres', 'drawing_rooms' => 'Rooms, areas in m² and overall size in metres',
        'on_floor' => 'Plan of floor :floor', 'on_floor_text' => 'This unit is yellow, available ones are green. Click an available one to open it.',
    ],
    'views' => ['title' => 'How the building could look', 'text' => 'A computer visualisation made from the floor plans. The facade finish and the yard are examples.', 'day' => 'From the street', 'air' => 'From above', 'evening' => 'In the evening'],
    'photos' => ['title' => 'How it could look', 'text' => 'A computer visualisation of this layout. The finish, the furniture and the view from the window are examples.', 'alt' => ':room, visualisation'],
    'model' => ['title' => 'The apartment in 3D', 'text' => 'Turn the model and tap a room. Walls are cut at 1.5 m, furniture is shown as an example.', 'loading' => 'Loading the model…', 'top' => 'From above'],
    'contacts' => ['text' => 'Ask about an apartment, a price or a meeting.', 'office' => 'Sales office'],
    'zoom_in' => 'Zoom in', 'zoom_out' => 'Zoom out',
];
