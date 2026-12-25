<?php

declare(strict_types=1);

// The Events module in the admin (M16.1).
return [
    'sources' => ['when' => 'When (the next time)', 'place' => 'Where', 'info' => 'Details of the event', 'program' => 'Program'],
    'lists' => ['upcoming' => 'Upcoming events', 'past' => 'Past events', 'all' => 'All events', 'next' => 'The next event'],
    'card' => ['title' => 'Events', 'note' => 'events in the next 30 days', 'now' => 'On now'],
    'columns' => [
        'title' => 'Title',
        'date' => 'Day',
        'start' => 'Starts',
        'end' => 'Ends',
        'text' => 'Description',
        'place' => 'Venue',
        'online' => 'Online link',
        'speakers' => 'Speakers',
        'track' => 'Track',
        'badge' => 'Badge',
        'color' => 'Color',
        'note' => 'Note',
    ],
    'errors' => [
        'no_title' => 'There is no “Title” column in the first row of the file.',
        'cell' => 'Row :row: the value of the “:column” column is not right: :value',
        'row_title' => 'Row :row has no title.',
        'empty' => 'There is no row to read in the file.',
        'too_many' => 'A program can have at most :max items.',
    ],
];
