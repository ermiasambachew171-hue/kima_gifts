<?php

return [
    /*
    | Enable embedded-preview cookies only for an explicit local Arena preview.
    | Production requests never enable these settings through this flag.
    */
    'arena' => env('ARENA_PREVIEW', false),
];
