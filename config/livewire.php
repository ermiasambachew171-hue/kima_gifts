<?php

return [
    /*
     * Temporary uploads can contain private delivery proof before Filament moves
     * them to their final disk. Never inherit a public default filesystem disk.
     * The global ceiling matches the largest media field; each Filament field
     * still applies its own smaller limit and MIME rules during validation.
     */
    'temporary_file_upload' => [
        'disk' => env('LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK', 'local'),
        'rules' => ['required', 'file', 'max:81920', 'mimes:jpg,jpeg,png,webp,mp4,mov'],
        'directory' => 'livewire-tmp',
        'middleware' => null,
        'preview_mimes' => ['png', 'jpg', 'jpeg', 'webp', 'mp4', 'mov'],
        'max_upload_time' => 5,
        'cleanup' => true,
    ],
];
